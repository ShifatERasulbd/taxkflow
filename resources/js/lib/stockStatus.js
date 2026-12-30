// Product-level stock status, shared by the dashboard Stock Overview and the Stocks page cards/filter.
// "Low" is < 3, as elsewhere (DashboardController::LOW_STOCK_THRESHOLD must match).
export const LOW_STOCK_THRESHOLD = 3;

export const STOCK_STATUS_LABELS = {
    in: 'In Stock',
    low: 'Low Stock',
    out: 'Out of Stock',
};

export function stockStatusFor(quantity) {
    if (quantity <= 0) return 'out';
    if (quantity < LOW_STOCK_THRESHOLD) return 'low';
    return 'in';
}

// One entry per product: /api/stocks returns a row per product/warehouse/brand (plus
// zero-qty placeholder rows), so sum each product's stock across those rows first.
// Rows without a name belong to deleted products and are skipped.
export function productStockTotals(stocks = []) {
    const perProduct = {};
    stocks.forEach((x) => {
        if (!x.name) return;
        const q = Number(x.available_stock ?? x.stocks ?? 0) || 0;
        perProduct[x.product_id] = (perProduct[x.product_id] || 0) + q;
    });
    return perProduct;
}

// One entry per product name, i.e. per row of the Stock List, where each product_id above is a
// color/size variant: { [name]: { total, variants, lowVariants, status } }.
// A product is 'out' with no stock at all, 'low' when it has stock but any variant is under
// LOW_STOCK_THRESHOLD, and 'in' otherwise, so every product is in exactly one status.
export function productStockSummary(stocks = []) {
    const nameOf = {};
    stocks.forEach((x) => {
        if (x.name) nameOf[x.product_id] = x.name;
    });

    const products = {};
    Object.entries(productStockTotals(stocks)).forEach(([id, q]) => {
        const name = nameOf[id];
        if (!products[name]) products[name] = { total: 0, variants: 0, lowVariants: 0 };
        products[name].total += Math.max(q, 0);
        products[name].variants += 1;
        if (stockStatusFor(q) === 'low') products[name].lowVariants += 1;
    });

    Object.values(products).forEach((p) => {
        if (p.total <= 0) p.status = 'out';
        else if (p.lowVariants > 0) p.status = 'low';
        else p.status = 'in';
    });
    return products;
}
