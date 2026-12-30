import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import './pageTour.css';

/*
 * One tour engine for every module.
 *  - LAYOUT_STEPS  : sidebar / top bar steps, shown first on every page.
 *  - PAGE_TOURS    : steps for a module, keyed by route path (matches the path and anything under it).
 *  - data-tour-*   : pages with no PAGE_TOURS entry can describe themselves in JSX, e.g.
 *                    <div data-tour-title="Filters" data-tour-text="Narrow the list." data-tour-side="bottom">
 *                    Steps follow the order elements appear on the page.
 */

const LAYOUT_STEPS = [
    {
        element: '[data-tour="sidebar-nav"]',
        popover: {
            title: 'Navigation',
            description: 'Your menu is grouped into sections. Click a section title to expand it. You only see what your role allows.',
            side: 'right',
            align: 'start',
        },
    },
    {
        element: '[data-sidebar="menu-button"][data-active="true"]',
        popover: {
            title: 'You Are Here',
            description: 'This highlights the module you currently have open.',
            side: 'right',
        },
    },
    {
        element: '[data-tour="sidebar-tour"]',
        popover: {
            title: 'Take a Tour',
            description: 'Click this on any page to get a guided tour of the module you are in.',
            side: 'right',
        },
    },
    {
        element: '[data-tour="sidebar-toggle"]',
        popover: {
            title: 'Collapse Sidebar',
            description: 'Shrink the sidebar to icons only for more room. Click again to expand.',
            side: 'right',
        },
    },
    {
        element: '[data-tour="sidebar-logout"]',
        popover: { title: 'Logout', description: 'Sign out when you are done.', side: 'right' },
    },
    {
        element: '[data-tour="topbar"]',
        popover: {
            title: 'Waiting Orders & Notifications',
            description: 'Orders waiting for shipment and your notifications are always one click away.',
            side: 'bottom',
        },
    },
];

const PAGE_TOURS = {
    '/dashboard': [
        { element: '[data-tour="welcome"]', popover: { title: 'Welcome', description: 'A live summary of your inventory and orders.', side: 'bottom' } },
        { element: '[data-tour="range"]', popover: { title: 'Date Range', description: 'Switch between the last 7, 30 or 90 days. This updates the Sales Overview chart.', side: 'left' } },
        { element: '[data-tour="summary-cards"]', popover: { title: 'Summary Cards', description: 'Totals for products, warehouses, users and purchases, plus order counts for 1971Co., Amazon, Viveren and Joor. Click any card to open that page.', side: 'bottom' } },
        { element: '[data-tour="sales-overview"]', popover: { title: 'Sales Overview', description: 'Daily retail sales for the selected range. Hover the line to see the sales count and revenue for a day.', side: 'top' } },
        { element: '[data-tour="stock-overview"]', popover: { title: 'Stock Overview', description: 'Products in stock, low or out of stock. Click a slice or a row to open the Stocks page filtered by that status.', side: 'left' } },
        { element: '[data-tour="recent-orders"]', popover: { title: 'Recent Orders', description: 'Approved or waiting-for-shipment orders. POS sends an order to Retail POS; Stock shows which warehouses hold its items.', side: 'top' } },
        { element: '[data-tour="integration-status"]', popover: { title: 'Integration Status', description: 'Whether your connected services are working. "Issue" means a connection needs attention.', side: 'left' } },
    ],
    '/countries': [
        { element: '[data-tour="country-search"]', popover: { title: 'Search Countries', description: 'Type a country name, code or currency code to filter the list instantly.', side: 'bottom' } },
        { element: '[data-tour="country-add"]', popover: { title: 'Add Country', description: 'Create a new country with its code and currency.', side: 'bottom' } },
        { element: '[data-tour="country-deleted"]', popover: { title: 'Deleted Countries', description: 'Super admins can switch to deleted countries here and restore any of them. Click again to return to the main list.', side: 'bottom' } },
        { element: '[data-tour="country-table"]', popover: { title: 'Countries List', description: 'Each row shows the flag, country name, code and currency.', side: 'top' } },
        { element: '[data-tour="country-status"]', popover: { title: 'Status', description: 'Active countries are in use. Inactive ones are kept but not offered for selection.', side: 'bottom' } },
        { element: '[data-tour="country-actions"]', popover: { title: 'Actions', description: 'Edit a country, or delete it (you will be asked to confirm). Only the actions your role allows are shown.', side: 'bottom' } },
        { element: '[data-tour="country-pagination"]', popover: { title: 'Pagination', description: 'The list shows 5 countries per page. Use the page numbers or arrows to move through the rest.', side: 'top' } },
    ],
    '/racks': [
        // Racks list
        { element: '[data-tour="rack-add"]', popover: { title: 'Add Rack', description: 'Create a new rack and give it a name or number, e.g. Rack 10. Super admins also choose its warehouse; for everyone else it goes into your own warehouse.', side: 'bottom' } },
        { element: '[data-tour="rack-search"]', popover: { title: 'Search Racks', description: 'Filter the list by rack name or by warehouse name.', side: 'bottom' } },
        { element: '[data-tour="rack-items"]', popover: { title: 'Rack List', description: 'Every rack you can see, with the warehouse it belongs to. Click a rack to open it in the editor. The open rack is highlighted in blue.', side: 'right' } },
        { element: '[data-tour="rack-menu"]', popover: { title: 'Rack Menu', description: 'Edit renames the rack (super admins can also move it to another warehouse). Delete removes the rack after you confirm.', side: 'right' } },
        // Editor: rack
        { element: '[data-tour="rack-empty"]', popover: { title: 'No Rack Selected', description: 'Pick a rack from the list, or add one, to see and edit its rows and columns here.', side: 'bottom' } },
        { element: '[data-tour="rack-title"]', popover: { title: 'Rack Name', description: 'The rack you are editing. Click the pencil to rename it here, then press Enter or click Save.', side: 'bottom' } },
        { element: '[data-tour="rack-save"]', popover: { title: 'Save', description: 'Becomes clickable once you type a new name, and saves the rename. Rows and columns never need saving: every add, edit or delete is saved straight away.', side: 'bottom' } },
        { element: '[data-tour="rack-add-row"]', popover: { title: 'Add Row', description: 'Adds the next row immediately, numbered after the highest one (e.g. Row 8 after Row 7). The Add Row button under the list does the same.', side: 'bottom' } },
        // Editor: rows
        { element: '[data-tour="rack-row"]', popover: { title: 'Row', description: 'Each row shows its number and how many columns it holds.', side: 'bottom' } },
        { element: '[data-tour="rack-row-toggle"]', popover: { title: 'Show or Hide Columns', description: 'Opens or closes the row to show its columns.', side: 'bottom' } },
        { element: '[data-tour="rack-row-edit"]', popover: { title: 'Edit Row', description: 'Change the row number. The row\'s location code updates to match.', side: 'bottom' } },
        { element: '[data-tour="rack-row-delete"]', popover: { title: 'Delete Row', description: 'Deletes the row together with all of its columns. You will be asked to confirm first.', side: 'bottom' } },
        // Editor: columns
        { element: '[data-tour="rack-columns"]', popover: { title: 'Columns', description: 'The columns in this row. Each column is a storage spot with its own location code: rack, row, then column.', side: 'top' } },
        { element: '[data-tour="rack-column"]', popover: { title: 'Edit a Column', description: 'Click a column to change its number or delete it.', side: 'bottom' } },
        { element: '[data-tour="rack-add-column"]', popover: { title: 'Add Column', description: 'Adds the next column to this row immediately, numbered after the highest one.', side: 'bottom' } },
        // Preview
        { element: '[data-tour="rack-preview"]', popover: { title: 'Rack Preview', description: 'A live picture of the whole rack: each line is a row, with its columns beside it. It updates as soon as you change rows or columns.', side: 'left' } },
        { element: '[data-tour="rack-view-toggle"]', popover: { title: 'Grid or List View', description: 'Grid shows short column labels (C1, C2…). List shows each column\'s full location code instead.', side: 'left' } },
        // Bottom bar
        { element: '[data-tour="rack-status"]', popover: { title: 'Summary', description: 'A quick count of the open rack\'s rows and columns.', side: 'top' } },
        { element: '[data-tour="rack-cancel"]', popover: { title: 'Cancel', description: 'Discards a rename you have not saved and reloads the rows and columns.', side: 'top' } },
        { element: '[data-tour="rack-save-changes"]', popover: { title: 'Save Changes', description: 'Same as Save at the top: saves a new rack name.', side: 'top' } },
    ],
    '/stocks': [
        // Overview
        { element: '[data-tour="stock-cards"]', popover: { title: 'Stock Summary', description: 'Total units, plus how many products are in stock, low on stock or out of stock. Click a card to filter the Stock List below by that status; click it again to clear the filter.', side: 'bottom' } },
        { element: '[data-tour="stock-by-warehouse"]', popover: { title: 'Stock by Warehouse', description: 'How your units are split between warehouses, as a share of the total.', side: 'bottom' } },
        { element: '[data-tour="stock-low-alert"]', popover: { title: 'Low Stock Alert', description: 'The products running lowest, with their remaining stock and the warehouses that hold them. View All filters the list to low stock.', side: 'left' } },
        // Stock list tools
        { element: '[data-tour="stock-export"]', popover: { title: 'Export', description: 'Downloads the products currently shown (after your filters) as a CSV file you can open in Excel.', side: 'bottom' } },
        { element: '[data-tour="stock-view-details"]', popover: { title: 'View Details', description: 'Expands every product to show its colours and sizes. Click again to collapse them all.', side: 'bottom' } },
        { element: '[data-tour="stock-search"]', popover: { title: 'Search Products', description: 'Find stock by product name, size or colour.', side: 'bottom' } },
        { element: '[data-tour="stock-filter-status"]', popover: { title: 'Stock Status Filter', description: 'Show all products, or only those in stock, low or out of stock. The number is how many products match.', side: 'bottom' } },
        { element: '[data-tour="stock-filter-warehouse"]', popover: { title: 'Warehouse Filter', description: 'Show only the stock held in one warehouse.', side: 'bottom' } },
        { element: '[data-tour="stock-filter-brand"]', popover: { title: 'Brand Filter', description: 'Show only the stock of one brand. All three filters work together with the search box.', side: 'bottom' } },
        // Table
        { element: '[data-tour="stock-table"]', popover: { title: 'Stock List', description: 'Stock is grouped three levels deep: product, then colour, then size. Click a product or colour row to open it.', side: 'top' } },
        { element: '[data-tour="stock-product-row"]', popover: { title: 'Product Row', description: 'The product with its number of colour groups, brand, total stock across all sizes, and selling price range. Click the row, or the eye icon, to open it.', side: 'bottom' } },
        { element: '[data-tour="stock-color-row"]', popover: { title: 'Colour Group', description: 'One colour of the product with the total stock of its sizes. Click it to see each size.', side: 'bottom' } },
        { element: '[data-tour="stock-available"]', popover: { title: 'Available Stock', description: 'Units available for this size in this warehouse.', side: 'bottom' } },
        { element: '[data-tour="stock-buying"]', popover: { title: 'Buying Price', description: 'What a unit cost you. It can be edited here for Arbella warehouse stock; elsewhere it is shown for reference only.', side: 'bottom' } },
        { element: '[data-tour="stock-selling"]', popover: { title: 'Selling Price', description: 'Type a new price and click Save to update it right away. It is disabled for sizes that have no stock record yet.', side: 'bottom' } },
        { element: '[data-tour="stock-actions"]', popover: { title: 'Add or Deduct Stock', description: '+ adds stock and − deducts it. You scan barcodes one by one, and each scan counts as one unit. To add, the barcode must match the product, and stock can never go below zero.', side: 'left' } },
        { element: '[data-tour="stock-pagination"]', popover: { title: 'Pagination', description: 'The list shows 10 products per page. Use the arrows or page numbers to see the rest.', side: 'top' } },
    ],
    '/stocks/add': [
        { element: '[data-tour="stock-form-header"]', popover: { title: 'Create Stock', description: 'Add a stock record for a product: how many units, what they cost, and where they are kept.', side: 'bottom' } },
        { element: '[data-tour="stock-form-product_id"]', popover: { title: 'Product ID', description: 'Required. The ID of the product this stock belongs to.', side: 'bottom' } },
        { element: '[data-tour="stock-form-stocks"]', popover: { title: 'Stocks', description: 'The number of units you are adding. Zero or more.', side: 'bottom' } },
        { element: '[data-tour="stock-form-buying_price"]', popover: { title: 'Buying Price', description: 'What one unit cost you.', side: 'bottom' } },
        { element: '[data-tour="stock-form-selling_price"]', popover: { title: 'Selling Price', description: 'What you sell one unit for. Leave it empty and it is saved as 0; you can change it later in the Stock List.', side: 'bottom' } },
        { element: '[data-tour="stock-form-warehouse_id"]', popover: { title: 'Warehouse ID', description: 'Optional. The warehouse that holds this stock.', side: 'bottom' } },
        { element: '[data-tour="stock-form-brand_id"]', popover: { title: 'Brand ID', description: 'Optional. The brand this stock belongs to.', side: 'bottom' } },
        { element: '[data-tour="stock-form-cartoon_id"]', popover: { title: 'Carton ID', description: 'Optional. The carton this stock came from.', side: 'bottom' } },
        { element: '[data-tour="stock-form-barcode"]', popover: { title: 'Barcode', description: 'Scan or type barcodes. Separate several with commas. Each barcode counts as one unit of stock.', side: 'top' } },
        { element: '[data-tour="stock-form-actions"]', popover: { title: 'Create or Cancel', description: 'Create Stock saves the record and takes you back to the Stock List. Cancel leaves without saving. Any field that needs fixing shows a red message under it.', side: 'top' } },
    ],
    '/stocks/:id/edit': [
        { element: '[data-tour="stock-form-header"]', popover: { title: 'Edit Stock', description: 'Update this stock record. The fields already hold its current values.', side: 'bottom' } },
        { element: '[data-tour="stock-form-product_id"]', popover: { title: 'Product ID', description: 'The product this stock belongs to.', side: 'bottom' } },
        { element: '[data-tour="stock-form-stocks"]', popover: { title: 'Stocks', description: 'The number of units in stock.', side: 'bottom' } },
        { element: '[data-tour="stock-form-buying_price"]', popover: { title: 'Buying Price', description: 'What one unit cost you.', side: 'bottom' } },
        { element: '[data-tour="stock-form-selling_price"]', popover: { title: 'Selling Price', description: 'What you sell one unit for.', side: 'bottom' } },
        { element: '[data-tour="stock-form-warehouse_id"]', popover: { title: 'Warehouse ID', description: 'The warehouse that holds this stock.', side: 'bottom' } },
        { element: '[data-tour="stock-form-brand_id"]', popover: { title: 'Brand ID', description: 'The brand this stock belongs to.', side: 'bottom' } },
        { element: '[data-tour="stock-form-cartoon_id"]', popover: { title: 'Carton ID', description: 'The carton this stock came from.', side: 'bottom' } },
        { element: '[data-tour="stock-form-barcode"]', popover: { title: 'Scan New Barcodes', description: 'Enter only new barcodes to add; separate several with commas. Each one adds one unit and is removed from the carton.', side: 'top' } },
        { element: '[data-tour="stock-form-existing"]', popover: { title: 'Already in Stock', description: 'The barcodes this record already holds. You do not need to enter them again.', side: 'top' } },
        { element: '[data-tour="stock-form-actions"]', popover: { title: 'Update or Cancel', description: 'Update Stock saves your changes and returns to the Stock List. Cancel leaves without saving.', side: 'top' } },
    ],
    '/received-cartoons': [
        { element: '[data-tour="carton-scan"]', popover: { title: 'Scan Carton Barcode', description: 'Scan the carton barcode, or type the carton number. This box is selected for you when the page opens, so a scanner works straight away.', side: 'bottom' } },
        { element: '[data-tour="carton-receive-btn"]', popover: { title: 'Receive Carton', description: 'Moves everything in the carton into warehouse stock. It stays disabled until a carton number is entered; pressing Enter after a scan does the same.', side: 'bottom' } },
        { element: '[data-tour="carton-pending-count"]', popover: { title: 'Pending Cartons', description: 'How many cartons are still waiting to be received.', side: 'bottom' } },
        { element: '[data-tour="carton-table"]', popover: { title: 'Pending Received Cartons', description: 'Each carton shows its PO number, warehouse, products (name, colour, size) and quantity. A carton leaves this list once it is received. Opened from a purchase order, the list shows only that PO\'s cartons.', side: 'top' } },
        { element: '[data-tour="carton-raise-issue"]', popover: { title: 'Raise Issue', description: 'Report a problem with a carton, such as damage or missing items. Give the issue a title (required) and an optional description.', side: 'left' } },
        { element: '[data-tour="carton-issues"]', popover: { title: 'Raised Receive Issues', description: 'Every issue raised, with its PO, carton, warehouse, who raised it, status and date. Only the concerned warehouse users and super admins can see these.', side: 'top' } },
    ],
    '/cartoon-tracking': [
        { element: '[data-tour="tracking-search"]', popover: { title: 'Search Cartons', description: 'Find a carton by its carton number, PO number, PO status or warehouse name. The list filters as you type.', side: 'bottom' } },
        { element: '[data-tour="tracking-table"]', popover: { title: 'Carton Tracking', description: 'Every carton with its PO and warehouse, and where it is stored. Use the edit action on a carton to change its rack placement: choose a rack, then optionally a row and column inside it. Only racks in the carton\'s own warehouse are offered.', side: 'top' } },
    ],
    '/cartoons': [
        { element: '[data-tour="carton-search"]', popover: { title: 'Search', description: 'Find cartons by purchase order number or carton number. The list updates a moment after you stop typing.', side: 'bottom' } },
        { element: '[data-tour="carton-add"]', popover: { title: 'Add Carton', description: 'Create a new carton for a purchase order.', side: 'bottom' } },
        { element: '[data-tour="carton-table"]', popover: { title: 'Cartons by Purchase Order', description: 'Cartons are grouped by purchase order. Each line shows the PO number, how many cartons it has and the total quantity of products inside.', side: 'top' } },
        { element: '[data-tour="carton-group-select"]', popover: { title: 'Select All Cartons', description: 'Tick this to select every carton of the purchase order, so you can print their stickers together.', side: 'right' } },
        { element: '[data-tour="carton-group-actions"]', popover: { title: 'Print, View and Details', description: 'The printer icon prints the stickers of the selected cartons (it stays disabled until you select some). The eye opens the purchase order, and Show details lists its cartons.', side: 'left' } },
        { element: '[data-tour="carton-details"]', popover: { title: 'Cartons in This PO', description: 'Every carton of the purchase order with its products, warehouse and quantity.', side: 'top' } },
        { element: '[data-tour="carton-row-select"]', popover: { title: 'Select a Carton', description: 'Tick individual cartons to print just their stickers.', side: 'right' } },
        { element: '[data-tour="carton-row-products"]', popover: { title: 'Product Details', description: 'The products packed in this carton, shown as name, colour and size. It shows N/A until products have been scanned into the carton.', side: 'top' } },
        { element: '[data-tour="carton-row-actions"]', popover: { title: 'Carton Actions', description: 'Barcode shows and prints the carton barcode. Edit and Delete change or remove the carton. + and − add or deduct product quantity by scanning. Assign Rack appears once the purchase order is received. Actions are disabled after the PO has shipped.', side: 'left' } },
        { element: '[data-tour="carton-pagination"]', popover: { title: 'Pagination', description: 'The list shows 20 purchase orders per page. Use the arrows or page numbers to see the rest.', side: 'top' } },
    ],
    '/cartoons/add': [
        { element: '[data-tour="carton-form"]', popover: { title: 'Create Carton', description: 'Create a new carton for a purchase order and a warehouse.', side: 'top' } },
        { element: '[data-tour="carton-form-p_o_number"]', popover: { title: 'Purchase Order Number', description: 'Required. Pick the purchase order this carton belongs to. Cancelled orders are not offered. Choosing one fills the start of the carton number for you.', side: 'bottom' } },
        { element: '[data-tour="carton-form-cartoon_number"]', popover: { title: 'Carton Number', description: 'Required. It starts with the PO number; add your own ending to make it unique.', side: 'bottom' } },
        { element: '[data-tour="carton-form-warehouse_id"]', popover: { title: 'Warehouse', description: 'Super admins choose a warehouse. Everyone else uses their own login warehouse, which is filled in automatically.', side: 'top' } },
        { element: '[data-tour="carton-form-actions"]', popover: { title: 'Create or Cancel', description: 'Create Carton saves it and returns to the Cartons list. Cancel leaves without saving.', side: 'top' } },
    ],
    '/cartoons/:id/edit': [
        { element: '[data-tour="carton-form"]', popover: { title: 'Edit Carton', description: 'Update the carton details and where it sits on the racks, then save.', side: 'top' } },
        { element: '[data-tour="carton-form-p_o_number"]', popover: { title: 'Purchase Order Number', description: 'The purchase order this carton belongs to. Changing it updates the start of the carton number.', side: 'bottom' } },
        { element: '[data-tour="carton-form-cartoon_number"]', popover: { title: 'Carton Number', description: 'Required. The carton\'s unique number.', side: 'bottom' } },
        { element: '[data-tour="carton-form-warehouse_id"]', popover: { title: 'Warehouse', description: 'Super admins can change the warehouse. Everyone else sees their own login warehouse.', side: 'bottom' } },
        { element: '[data-tour="carton-form-rack_id"]', popover: { title: 'Rack', description: 'The rack where this carton is stored.', side: 'top' } },
        { element: '[data-tour="carton-form-rack_row_id"]', popover: { title: 'Rack Row', description: 'Choose a row inside the rack. It unlocks after you pick a rack.', side: 'top' } },
        { element: '[data-tour="carton-form-rack_column_id"]', popover: { title: 'Rack Column', description: 'Choose a column inside that row. It unlocks after you pick a row. Together they give the carton\'s exact spot.', side: 'top' } },
        { element: '[data-tour="carton-form-actions"]', popover: { title: 'Update or Cancel', description: 'Update Carton saves your changes and returns to the Cartons list. Cancel leaves without saving.', side: 'top' } },
    ],
    // Retail: POS
    '/retail': [
        { element: '[data-tour="pos-warehouse"]', popover: { title: 'Warehouse', description: 'The warehouse you are selling from. Super admins can pick any warehouse; everyone else is fixed to their own login warehouse. Scanning stays off until a warehouse is selected.', side: 'bottom' } },
        { element: '[data-tour="pos-brand"]', popover: { title: 'Brand', description: 'Choose which brand this sale belongs to. The list shows the brands of the selected warehouse. Leave it as Unassigned if the sale has no brand.', side: 'bottom' } },
        { element: '[data-tour="pos-approved-order"]', popover: { title: 'Approved Order List', description: 'Filling an online order? Pick it here and the cart is matched to its items. Choose Clear / Manual Scan Selection to go back to a normal walk-in sale (this also empties the cart).', side: 'bottom' } },
        { element: '[data-tour="pos-required-items"]', popover: { title: 'Required Items', description: 'Appears once you pick an approved order. Each line shows the product, SKU, colour, size and barcode, plus how many you have scanned out of how many are needed (e.g. 1/2).', side: 'bottom' } },
        { element: '[data-tour="pos-scan"]', popover: { title: 'Scan Barcode', description: 'Scan a product barcode with your scanner, then press Enter. The scan box is focused for you, so scanning works straight away. Each scan adds one unit to the cart.', side: 'bottom' } },
        { element: '[data-tour="pos-manual"]', popover: { title: 'Add Product Manually', description: 'No scanner? Click here to show a barcode box, type the barcode and press Enter or the barcode button. Click again to hide it.', side: 'top' } },
        { element: '[data-tour="pos-cart"]', popover: { title: 'Cart', description: 'Everything you have scanned so far. This section only appears after the first scan.', side: 'top' } },
        { element: '[data-tour="pos-cart-clear"]', popover: { title: 'Clear Cart', description: 'Empties the whole cart and drops the selected approved order, so you can start the sale again.', side: 'left' } },
        { element: '[data-tour="pos-cart-item"]', popover: { title: 'Cart Line', description: 'One scanned product, with its size, colour and barcode.', side: 'bottom' } },
        { element: '[data-tour="pos-cart-price"]', popover: { title: 'Unit Price', description: 'Change the selling price of this line if needed. The line total updates immediately.', side: 'bottom' } },
        { element: '[data-tour="pos-cart-qty"]', popover: { title: 'Quantity', description: 'Use + and − to change how many units you are selling.', side: 'bottom' } },
        { element: '[data-tour="pos-cart-remove"]', popover: { title: 'Remove Item', description: 'Removes this product from the cart.', side: 'left' } },
        { element: '[data-tour="pos-cart-carton"]', popover: { title: 'Carton for This Item', description: 'When the product sits in cartons, choose which carton its stock is deducted from. Pick No carton (stock only) to deduct from stock alone.', side: 'top' } },
        { element: '[data-tour="pos-customer"]', popover: { title: 'Customer & Shipping', description: 'Shown for walk-in sales while Buy Shipping Label is Yes. Name, street address, city, state and postal code are required; email and phone are optional. At checkout the order is created in Veeqo and a shipping label is bought for this address.', side: 'top' } },
        { element: '[data-tour="pos-summary"]', popover: { title: 'Summary', description: 'A live receipt of the sale. It stays in view as you scroll.', side: 'left' } },
        { element: '[data-tour="pos-summary-items"]', popover: { title: 'Items in the Sale', description: 'Each product with its unit price, quantity and line total, and the number of items in the cart.', side: 'left' } },
        { element: '[data-tour="pos-totals"]', popover: { title: 'Subtotal & Charges', description: 'The product subtotal. For an approved order, state tax, delivery charge, Stripe charge and processing fee are listed here too.', side: 'left' } },
        { element: '[data-tour="pos-grand-total"]', popover: { title: 'Total', description: 'What the customer pays: the subtotal plus any order charges.', side: 'left' } },
        { element: '[data-tour="pos-payment"]', popover: { title: 'Payment Method', description: 'Choose how the customer paid: Cash, Card, Bank Transfer or Other.', side: 'left' } },
        { element: '[data-tour="pos-carton"]', popover: { title: 'Warehouse Carton', description: 'Pick one carton to deduct all cart items from. Only cartons that hold every product in the cart are listed. A message appears if no single carton has them all.', side: 'left' } },
        { element: '[data-tour="pos-shipping-label"]', popover: { title: 'Buy Shipping Label', description: 'Yes buys a shipping label with Veeqo at checkout; walk-in sales then need the Customer & Shipping address. Choose No for a sale that does not ship, or whose label is bought elsewhere: checkout then buys no label.', side: 'left' } },
        { element: '[data-tour="pos-note"]', popover: { title: 'Note', description: 'Optional. Add any remark to save with this sale.', side: 'left' } },
        { element: '[data-tour="pos-checkout"]', popover: { title: 'Checkout', description: 'Completes the sale. It stays disabled until the cart has an item and a warehouse is selected. Afterwards a receipt appears with the reference number, the shipping label (when one was bought) and a Print button.', side: 'top' } },
    ],
    // Retail: Sales
    '/retail-sales': [
        { element: '[data-tour="sales-search"]', popover: { title: 'Search Sales', description: 'Find a sale by reference, order number, warehouse, brand, seller or payment method. The list filters as you type.', side: 'bottom' } },
        { element: '[data-tour="sales-table"]', popover: { title: 'Retail Sales', description: 'Every retail sale, 20 per page. Click any row to open its full details.', side: 'top' } },
        { element: '[data-tour="sales-head"]', popover: { title: 'Columns', description: 'Reference, shipping level, date, warehouse, brand, seller, payment method, item count, total and status for each sale.', side: 'bottom' } },
        { element: '[data-tour="sales-row"]', popover: { title: 'Open a Sale', description: 'Click a row to see the full sale: its details, the customer, the shipment and label, and every item with its SKU, variant, carton, price and quantity.', side: 'bottom' } },
        { element: '[data-tour="sales-ref"]', popover: { title: 'Reference', description: 'The order number of the sale (or Sale # and its ID when it has none).', side: 'bottom' } },
        { element: '[data-tour="sales-shipping"]', popover: { title: 'Shipping Level', description: 'The carrier and service bought for this sale. Hover it to see the tracking link. N/A means no shipping label was booked.', side: 'bottom' } },
        { element: '[data-tour="sales-label"]', popover: { title: 'View / Print Label', description: 'Opens the shipping label for this sale, with a Track link and a Print Label button.', side: 'bottom' } },
        { element: '[data-tour="sales-total"]', popover: { title: 'Total', description: 'The total amount of the sale.', side: 'bottom' } },
        { element: '[data-tour="sales-status"]', popover: { title: 'Status', description: 'Shows Cancelled or Refunded once set. For active sales, use Update status to mark a sale as Refunded or Cancelled. Cancelling also cancels its Veeqo booking, if there is one.', side: 'left' } },
        { element: '[data-tour="sales-count"]', popover: { title: 'Showing', description: 'Which sales are on screen and how many match your search.', side: 'top' } },
        { element: '[data-tour="sales-pagination"]', popover: { title: 'Pagination', description: 'Use the arrows or page numbers to move through the sales.', side: 'top' } },
    ],
    // Remote orders: list
    '/remote-orders': [
        // Header
        { element: '[data-tour="orders-header"]', popover: { title: 'Remote Orders', description: 'Orders from your online store, saved in Inventory. New orders and shipping updates are synced automatically every minute.', side: 'bottom' } },
        { element: '[data-tour="orders-pdf"]', popover: { title: 'Download PDF', description: 'Saves the orders on this page as a PDF report, with your current tab, search and dates applied.', side: 'bottom' } },
        { element: '[data-tour="orders-emails"]', popover: { title: 'Send Tracking Emails', description: 'Emails the tracking link to every customer whose order has one but has not been emailed yet. Orders with no email address are skipped.', side: 'bottom' } },
        { element: '[data-tour="orders-sync"]', popover: { title: 'Sync Now', description: 'Pulls in new orders and the latest Veeqo shipping status right away, instead of waiting for the automatic sync.', side: 'bottom' } },
        { element: '[data-tour="orders-create"]', popover: { title: 'Create Order', description: 'Add an order by hand.', side: 'bottom' } },
        // Filters
        { element: '[data-tour="orders-tabs"]', popover: { title: 'Status Tabs', description: 'Show only the orders in one status. All shows every order. Your search and dates stay applied when you switch tabs.', side: 'bottom' } },
        { element: '[data-tour="orders-search"]', popover: { title: 'Search Orders', description: 'Find orders by order number, customer name or status, or by other order details such as an email or product name.', side: 'bottom' } },
        { element: '[data-tour="orders-date-from"]', popover: { title: 'From Date', description: 'Show orders last updated on or after this day. Leave it empty for no start date.', side: 'bottom' } },
        { element: '[data-tour="orders-date-to"]', popover: { title: 'To Date', description: 'Show orders last updated on or before this day. If it is earlier than the From date, the two are swapped for you.', side: 'bottom' } },
        { element: '[data-tour="orders-search-btn"]', popover: { title: 'Search', description: 'Applies the search text and dates. Pressing Enter in the search box does the same.', side: 'bottom' } },
        { element: '[data-tour="orders-bulk"]', popover: { title: 'Bulk Actions', description: 'Update the status of every selected order at once, or delete them from Inventory (you will be asked to confirm). Only the actions your role allows are shown.', side: 'bottom' } },
        { element: '[data-tour="orders-summary"]', popover: { title: 'Status Count', description: 'How many orders on this page are in each status.', side: 'bottom' } },
        // Table
        { element: '[data-tour="orders-table"]', popover: { title: 'Orders List', description: 'Every order that matches your filters. Click any row to open the full order.', side: 'top' } },
        { element: '[data-tour="orders-select-all"]', popover: { title: 'Select Orders', description: 'Tick this to select every order on the page, or tick single orders in the rows below. Selected rows are shaded, and a bar appears next to the search to update or delete them together.', side: 'right' } },
        { element: '[data-tour="orders-head"]', popover: { title: 'Columns', description: 'Order number, Stripe payment ID, customer, products, quantity, status, total and last update, with the actions at the end.', side: 'bottom' } },
        { element: '[data-tour="orders-row"]', popover: { title: 'Open an Order', description: 'Click a row, or focus it and press Enter, to see the customer, shipping address, items, totals, shipping details and notes.', side: 'bottom' } },
        { element: '[data-tour="orders-row-select"]', popover: { title: 'Select One Order', description: 'Tick a single order. Ticking does not open the order.', side: 'right' } },
        { element: '[data-tour="orders-number"]', popover: { title: 'Order Number', description: 'The order number your customer sees.', side: 'bottom' } },
        { element: '[data-tour="orders-products"]', popover: { title: 'Products', description: 'Every product in the order with its colour and size. The Qty column next to it shows how many of each.', side: 'bottom' } },
        { element: '[data-tour="orders-status"]', popover: { title: 'Status', description: 'Where the order is in its life. Once a shipment is booked, the carrier and its latest shipping status from Veeqo appear underneath; hover it to see when it was last checked.', side: 'bottom' } },
        { element: '[data-tour="orders-total"]', popover: { title: 'Total', description: 'The full amount of the order.', side: 'bottom' } },
        { element: '[data-tour="orders-pos"]', popover: { title: 'Send to POS', description: 'Opens this order in Retail POS, so you can scan the items and fulfil it.', side: 'left' } },
        { element: '[data-tour="orders-stock"]', popover: { title: 'Stock Locations', description: 'Shows where each product of the order sits: warehouse, carton, rack and rack row, with the quantity there.', side: 'left' } },
        { element: '[data-tour="orders-menu"]', popover: { title: 'Update Status', description: 'Move the order forward: pending, waiting for shipment, ready for shipment, shipped or delivered. You can also mark it cancelled or refunded. An order cannot go back to an earlier status. Only shown if your role allows updates.', side: 'left' } },
        // Footer
        { element: '[data-tour="orders-count"]', popover: { title: 'Showing', description: 'Which orders are on screen and how many match your filters.', side: 'top' } },
        { element: '[data-tour="orders-pagination"]', popover: { title: 'Pagination', description: 'The list shows 20 orders per page. Use the arrows or page numbers to see the rest.', side: 'top' } },
    ],
    // Remote orders: edit
    '/remote-orders/:id/edit': [
        { element: '[data-tour="order-form"]', popover: { title: 'Edit Order', description: 'Update the contact, shipping and status details of this order, then save. Fields marked * are required.', side: 'top' } },
        { element: '[data-tour="order-form-first_name"]', popover: { title: 'First Name', description: 'Required. The customer\'s first name.', side: 'bottom' } },
        { element: '[data-tour="order-form-last_name"]', popover: { title: 'Last Name', description: 'Required. The customer\'s last name.', side: 'bottom' } },
        { element: '[data-tour="order-form-email"]', popover: { title: 'Email', description: 'Required. Where the customer is contacted, for example with tracking updates.', side: 'bottom' } },
        { element: '[data-tour="order-form-phone"]', popover: { title: 'Phone', description: 'Optional. A contact number for the delivery.', side: 'bottom' } },
        { element: '[data-tour="order-form-address_line_1"]', popover: { title: 'Address Line 1', description: 'Required. Street address for the shipment.', side: 'bottom' } },
        { element: '[data-tour="order-form-address_line_2"]', popover: { title: 'Address Line 2', description: 'Optional. Apartment, suite or unit.', side: 'bottom' } },
        { element: '[data-tour="order-form-city"]', popover: { title: 'City', description: 'Required. The delivery city.', side: 'bottom' } },
        { element: '[data-tour="order-form-state"]', popover: { title: 'State', description: 'Optional. The delivery state or region.', side: 'bottom' } },
        { element: '[data-tour="order-form-postal_code"]', popover: { title: 'Postal Code', description: 'Optional. The ZIP or postal code.', side: 'bottom' } },
        { element: '[data-tour="order-form-country"]', popover: { title: 'Country', description: 'Optional. The delivery country.', side: 'bottom' } },
        { element: '[data-tour="order-form-status"]', popover: { title: 'Order Status', description: 'Pending, waiting for shipment, ready for shipment, shipped, delivered, cancelled or refunded.', side: 'top' } },
        { element: '[data-tour="order-form-notes"]', popover: { title: 'Notes', description: 'Optional. Any remark about the order.', side: 'top' } },
        { element: '[data-tour="order-form-actions"]', popover: { title: 'Save or Cancel', description: 'Save Changes updates the order. Cancel leaves without saving. A field that needs fixing shows a red message under it.', side: 'top' } },
    ],
    // Add more modules the same way, e.g.:
    // '/stocks': [
    //     { element: '[data-tour="stock-filters"]', popover: { title: 'Filters', description: '...', side: 'bottom' } },
    // ],
};

// Viveren, Joor and Amazon orders use the same list and edit pages as 1971co orders
['/viveren-orders', '/joor-orders', '/amazon-orders'].forEach((path) => {
    PAGE_TOURS[path] = PAGE_TOURS['/remote-orders'];
    PAGE_TOURS[`${path}/:id/edit`] = PAGE_TOURS['/remote-orders/:id/edit'];
});

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/*
 * Optional setup that runs before a module's tour starts (e.g. opening collapsed rows so their steps
 * have something to point at). Return a function to undo it when the tour ends.
 */
const PAGE_PREP = {
    '/cartoons': async () => {
        const selector = '[data-tour="carton-show-details"]';
        const el = document.querySelector(selector);
        if (!el || el.dataset.open !== '0') return undefined;
        el.click();
        await wait(150);
        return () => {
            const again = document.querySelector(selector);
            if (again && again.dataset.open === '1') again.click();
        };
    },
    '/stocks': async () => {
        const opened = [];
        const open = async (selector) => {
            const el = document.querySelector(selector);
            if (el && el.dataset.open === '0') {
                el.click();
                opened.push(selector);
                await wait(150);
            }
        };
        await open('[data-tour="stock-product-row"]');
        await open('[data-tour="stock-color-row"]');
        return () => {
            [...opened].reverse().forEach((selector) => {
                const el = document.querySelector(selector);
                if (el && el.dataset.open === '1') el.click();
            });
        };
    },
};

const isVisible = (target) => {
    const el = typeof target === 'string' ? document.querySelector(target) : target;
    return !!el && el.getClientRects().length > 0;
};

// How well a route key matches a path (-1 = no match). ':id' matches any one segment, a key also
// matches everything below it, and literal segments beat ':param' ones. Highest score wins.
function routeScore(key, pathname) {
    const k = key.split('/').filter(Boolean);
    const parts = pathname.split('/').filter(Boolean);
    if (k.length > parts.length) return -1;
    for (let i = 0; i < k.length; i++) {
        if (!k[i].startsWith(':') && k[i] !== parts[i]) return -1;
    }
    return k.length * 2 - k.filter((seg) => seg.startsWith(':')).length;
}

function bestKey(map, pathname) {
    return Object.keys(map)
        .map((key) => ({ key, score: routeScore(key, pathname) }))
        .filter((m) => m.score >= 0)
        .sort((a, b) => b.score - a.score)[0]?.key;
}

function registeredSteps(pathname) {
    const key = bestKey(PAGE_TOURS, pathname);
    return key ? PAGE_TOURS[key] : null;
}

function declaredSteps() {
    return [...document.querySelectorAll('[data-tour-title]')].map((el) => ({
        element: el,
        popover: {
            title: el.dataset.tourTitle,
            description: el.dataset.tourText || '',
            side: el.dataset.tourSide || 'bottom',
        },
    }));
}

// Final centered step (no element, so nothing is highlighted)
const FINAL_STEP = {
    popover: {
        title: "You're all set!",
        description: 'Enjoy exploring. You can replay this tour anytime with Take a Tour in the sidebar.',
    },
};

const h = (tag, className, text) => {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text) el.textContent = text;
    return el;
};

// Rebuilds the popover footer: Skip/Back  ·  dots  ·  Next (or a centered "Got it!" on the last step)
function renderPopover(popover, { state, driver: tour }) {
    const total = tour.getConfig().steps.length;
    const index = state.activeIndex ?? 0;
    const isFirst = index === 0;
    const isLast = index === total - 1;

    // Hide driver.js's built-in Previous/Next buttons: we render our own footer below
    [popover.footer, popover.footerButtons, popover.previousButton, popover.nextButton].forEach((el) => {
        if (el) el.style.setProperty('display', 'none', 'important');
    });

    popover.progress.textContent = `${index + 1} / ${total}`;
    popover.wrapper.insertBefore(popover.progress, popover.title);

    popover.wrapper.querySelector('.tour-row')?.remove();
    const row = h('div', `tour-row${isLast ? ' is-last' : ''}`);

    if (!isLast) {
        const left = h('button', 'tour-link', isFirst ? 'Skip' : '← Back');
        left.type = 'button';
        left.onclick = () => (isFirst ? tour.destroy() : tour.movePrevious());
        row.append(left);

        if (total <= 8) {
            const dots = h('div', 'tour-dots');
            for (let i = 0; i < total; i++) dots.append(h('span', i === index ? 'active' : ''));
            row.append(dots);
        } else {
            const bar = h('div', 'tour-bar');
            const fill = h('span');
            fill.style.width = `${((index + 1) / total) * 100}%`;
            bar.append(fill);
            row.append(bar);
        }
    }

    const primary = h('button', 'tour-primary', isLast ? 'Got it!' : 'Next →');
    primary.type = 'button';
    primary.onclick = () => (isLast ? tour.destroy() : tour.moveNext());
    row.append(primary);

    popover.wrapper.append(row);
}

export function startPageTour(pathname = window.location.pathname) {
    let cancelled = false;
    let tour = null;
    let cleanup = null;

    const runCleanup = () => {
        const fn = cleanup;
        cleanup = null;
        fn?.();
    };

    (async () => {
        const prepKey = bestKey(PAGE_PREP, pathname);
        if (prepKey) {
            try {
                cleanup = (await PAGE_PREP[prepKey]()) || null;
            } catch {
                cleanup = null;
            }
        }
        if (cancelled) return runCleanup();

        const pageSteps = registeredSteps(pathname) ?? declaredSteps();
        const steps = [...LAYOUT_STEPS, ...pageSteps].filter((s) => isVisible(s.element));
        if (!steps.length) return runCleanup();
        steps.push(FINAL_STEP);

        tour = driver({
            showProgress: true,
            allowClose: true,
            overlayColor: '#1e1b4b',
            overlayOpacity: 0.6,
            stagePadding: 6,
            stageRadius: 16,
            popoverClass: 'app-tour',
            steps,
            onPopoverRender: renderPopover,
            onDestroyed: runCleanup,
        });
        tour.drive();
        return undefined;
    })();

    // Returns a handle so callers can stop the tour (the dashboard does this on unmount)
    return {
        destroy() {
            cancelled = true;
            if (tour) tour.destroy();
            else runCleanup();
        },
    };
}

// For callers that open the page first (the help chat): waits until the page has drawn one of its
// tour targets, so the tour does not start on the loading screen. Starts anyway after `timeout` ms.
// Does nothing while another tour is open.
export function startPageTourWhenReady(pathname, { timeout = 8000 } = {}) {
    const key = bestKey(PAGE_TOURS, pathname);
    const targets = key ? PAGE_TOURS[key].map((step) => step.element) : [];
    const startedAt = Date.now();
    let stopped = false;
    let handle = null;

    const tick = () => {
        if (stopped || document.body.classList.contains('driver-active')) return;

        const onPage = window.location.pathname === pathname;
        const drawn = targets.some(isVisible) || Boolean(document.querySelector('[data-tour-title]'));
        if ((onPage && drawn) || Date.now() - startedAt > timeout) {
            handle = startPageTour(pathname);
            return;
        }
        window.setTimeout(tick, 200);
    };
    window.setTimeout(tick, 200);

    return {
        destroy() {
            stopped = true;
            handle?.destroy();
        },
    };
}
