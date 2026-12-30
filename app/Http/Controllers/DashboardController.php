<?php

namespace App\Http\Controllers;

use App\Http\Traits\AuthorizesOrderCategory;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\RemoteOrder;
use App\Models\RetailSale;
use App\Models\Stock;
use App\Models\User;
use App\Models\WareHouse;
use App\Services\PendingRemoteOrders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Everything the dashboard shows in one request. Counts and the stock summary are aggregated here
 * rather than sending whole tables to the browser. Each section follows the same permission and
 * warehouse scoping as its own list endpoint, and is zero/empty when the user can't read it.
 */
class DashboardController extends Controller
{
    use AuthorizesOrderCategory;

    // Same as LOW_STOCK_THRESHOLD in resources/js/lib/stockStatus.js
    private const LOW_STOCK_THRESHOLD = 3;

    // Longest range the Sales Overview chart offers
    private const SALES_DAYS = 90;

    public function index(Request $request, PendingRemoteOrders $pendingOrders): JsonResponse
    {
        $user = $request->user()->loadMissing('roles.permissions:id,slug');
        $warehouseIds = $this->resolveUserWarehouseIds($user);
        $emptyStockSummary = ['in_stock' => 0, 'low' => 0, 'out' => 0, 'units' => 0];

        return response()->json([
            'counts' => [
                'products' => $user->hasPermission('read-products') ? Product::query()->count() : 0,
                'warehouses' => $user->hasPermission('read-warehouses') ? WareHouse::query()->count() : 0,
                'users' => $user->hasPermission('read-users') ? User::query()->count() : 0,
                'purchases' => $user->hasPermission('read-purchases') ? $this->purchaseCount($warehouseIds) : 0,
            ],
            'channel_orders' => $this->channelOrderCounts($request),
            'stock_summary' => $user->hasPermission('read-stocks') && $warehouseIds !== []
                ? $this->stockSummary($warehouseIds)
                : $emptyStockSummary,
            'retail_sales' => $user->hasPermission('read-sales') ? $this->recentRetailSales($warehouseIds) : [],
            'pending_orders' => $this->authorizeOrderAction($request, 'read', null) === null ? $pendingOrders->get() : [],
        ]);
    }

    /**
     * Warehouses the user is limited to, or null for a super-admin (no restriction).
     */
    private function resolveUserWarehouseIds(User $user): ?array
    {
        if ($user->hasRole('super-admin')) {
            return null;
        }

        $ids = is_array($user->warehouse_ids)
            ? array_values(array_unique(array_filter(array_map('intval', $user->warehouse_ids), fn (int $id) => $id > 0)))
            : [];

        // If user has no explicit warehouse_ids but has a default warehouse, include it
        if (empty($ids) && ! empty($user->warehouse_id)) {
            $ids = [(int) $user->warehouse_id];
        }

        return $ids;
    }

    private function purchaseCount(?array $warehouseIds): int
    {
        if ($warehouseIds === []) {
            return 0;
        }

        return Purchase::query()
            ->when($warehouseIds !== null, fn ($query) => $query->where(function ($q) use ($warehouseIds) {
                $q->whereIn('purchase_to', $warehouseIds)
                    ->orWhereIn('purchase_form', $warehouseIds);
            }))
            ->count();
    }

    /**
     * Approved / waiting-for-shipment orders per store, keyed by `order_from`.
     */
    private function channelOrderCounts(Request $request): array
    {
        $counts = [];

        foreach (array_keys(self::ORDER_FROM_CATEGORIES) as $orderFrom) {
            $counts[$orderFrom] = $this->authorizeOrderAction($request, 'read', $orderFrom) === null
                ? RemoteOrder::query()->whereIn('status', PendingRemoteOrders::STATUSES)->where('order_from', $orderFrom)->count()
                : 0;
        }

        return $counts;
    }

    /**
     * In/Low/Out product counts for the Stock Overview card: the figures productStockSummary()
     * (resources/js/lib/stockStatus.js) derives from /api/stocks, without building that endpoint's
     * row per product/warehouse/brand. A product is a product name; each product row is a variant.
     */
    private function stockSummary(?array $warehouseIds): array
    {
        $products = Product::query()->with('brands:id')->get(['id', 'name', 'brand_id']);
        $brandIdsOf = $products->mapWithKeys(fn (Product $product) => [$product->id => $this->productBrandIds($product)])->all();

        // As in StockController::index, a stock row only counts toward its product's own brands
        // (legacy products without brand links count every row).
        $quantities = [];
        Stock::query()
            ->when($warehouseIds !== null, fn ($query) => $query->whereIn('warehouse_id', $warehouseIds))
            ->toBase()
            ->get(['product_id', 'brand_id', 'stocks'])
            ->each(function ($stock) use ($brandIdsOf, &$quantities) {
                $brandIds = $brandIdsOf[$stock->product_id] ?? null;

                if ($brandIds === null || ($brandIds !== [] && ! in_array((int) $stock->brand_id, $brandIds, true))) {
                    return;
                }

                $quantities[$stock->product_id] = ($quantities[$stock->product_id] ?? 0) + (int) ($stock->stocks ?? 0);
            });

        // Variants without a stock row still count (as 0) when a visible warehouse carries their
        // brand - StockController::index lists them as placeholder rows.
        $visibleBrandIds = WareHouse::query()
            ->when($warehouseIds !== null, fn ($query) => $query->whereIn('id', $warehouseIds))
            ->with('brands:id')
            ->get(['id'])
            ->flatMap(fn (WareHouse $warehouse) => $warehouse->brands->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        foreach ($brandIdsOf as $productId => $brandIds) {
            if (! isset($quantities[$productId]) && array_intersect($brandIds, $visibleBrandIds) !== []) {
                $quantities[$productId] = 0;
            }
        }

        $nameOf = $products->pluck('name', 'id')->all();
        $byName = [];

        foreach ($quantities as $productId => $quantity) {
            $name = (string) ($nameOf[$productId] ?? '');
            if ($name === '') {
                continue;
            }

            $byName[$name]['total'] = ($byName[$name]['total'] ?? 0) + max($quantity, 0);
            $byName[$name]['has_low_variant'] = ($byName[$name]['has_low_variant'] ?? false)
                || ($quantity > 0 && $quantity < self::LOW_STOCK_THRESHOLD);
        }

        $summary = ['in_stock' => 0, 'low' => 0, 'out' => 0, 'units' => 0];

        foreach ($byName as $product) {
            $summary['units'] += $product['total'];
            $summary[match (true) {
                $product['total'] <= 0 => 'out',
                $product['has_low_variant'] => 'low',
                default => 'in_stock',
            }]++;
        }

        return $summary;
    }

    private function productBrandIds(Product $product): array
    {
        $brandIds = $product->brands
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($brandIds === [] && ! empty($product->brand_id)) {
            $brandIds = [(int) $product->brand_id];
        }

        return $brandIds;
    }

    /**
     * Just the fields the Sales Overview chart buckets by day. One extra day is included so the
     * oldest day isn't cut short when the browser's timezone differs from the server's.
     */
    private function recentRetailSales(?array $warehouseIds): Collection
    {
        return RetailSale::query()
            ->when($warehouseIds !== null, fn ($query) => $query->whereIn('warehouse_id', $warehouseIds))
            ->where('created_at', '>=', now()->subDays(self::SALES_DAYS + 1)->startOfDay())
            ->get(['status', 'total_amount', 'created_at'])
            ->map(fn (RetailSale $sale) => [
                'status' => $sale->status,
                'total_amount' => (float) $sale->total_amount,
                'created_at' => $sale->created_at?->format('Y-m-d H:i'),
            ]);
    }
}
