<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/firebase.php';

if (!Auth::check()) {
    header('Location: login.php');
    exit;
}
$currentUser = Auth::user();
$firebaseClientConfig = json_encode(FirebaseService::getClientConfig());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TC Limited - Grocery Store Inventory Management System</title>
    <!-- Modern Enterprise Styles & Typography -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=20261214c">
    <link rel="stylesheet" href="assets/css/print.css?v=20261214b" media="print">
    <!-- Lucide Enterprise Vector Icons -->
    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <!-- Chart.js CDN with safe fallback -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <!-- Mobile Camera QR & Barcode Scanner -->
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <!-- Firebase SDK (Compat) -->
    <script src="https://www.gstatic.com/firebasejs/9.23.0/firebase-app-compat.js"></script>
    <script src="https://www.gstatic.com/firebasejs/9.23.0/firebase-database-compat.js"></script>
    <script>
        window.TC_FIREBASE_CONFIG = <?php echo $firebaseClientConfig; ?>;
    </script>
</head>
<body>

    <!-- Mobile Sidebar Backdrop -->
    <div class="sidebar-backdrop" id="sidebar-backdrop" onclick="TC_App.closeMobileMenu()"></div>

    <!-- Sidebar Navigation -->
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <div class="brand-icon"><i data-lucide="shopping-bag"></i></div>
            <div class="brand-text">
                <h1>TC LIMITED</h1>
                <span>Grocery Inventory</span>
            </div>
            <button type="button" class="sidebar-close-btn" onclick="TC_App.closeMobileMenu()" aria-label="Close Menu"><i data-lucide="x"></i></button>
        </div>

        <ul class="nav-menu">
            <li class="nav-header">Core Operations</li>
            <li class="nav-item">
                <a class="nav-link active" data-view="dashboard">
                    <i data-lucide="layout-dashboard"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-view="stock">
                    <i data-lucide="boxes"></i>
                    <span>Stock Matrix</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-view="pos">
                    <i data-lucide="credit-card"></i>
                    <span>Cashier POS</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-view="expiry">
                    <i data-lucide="calendar-clock"></i>
                    <span>Perishables &amp; FEFO</span>
                    <span class="badge" id="badge-expiry-count" style="display:none;">0</span>
                </a>
            </li>

            <li class="nav-header" data-role-min="storekeeper">Inventory Control</li>
            <li class="nav-item" data-role-min="manager">
                <a class="nav-link" data-view="purchasing">
                    <i data-lucide="clipboard-list"></i>
                    <span>Purchasing &amp; Auto PO</span>
                </a>
            </li>
            <li class="nav-item" data-role-min="storekeeper">
                <a class="nav-link" data-view="grn">
                    <i data-lucide="package-check"></i>
                    <span>Goods Received (GRN)</span>
                </a>
            </li>
            <li class="nav-item" data-role-min="storekeeper">
                <a class="nav-link" data-view="stocktake">
                    <i data-lucide="scan-search"></i>
                    <span>Stocktakes &amp; Variances</span>
                </a>
            </li>
            <li class="nav-item" data-role-min="manager">
                <a class="nav-link" data-view="transfers">
                    <i data-lucide="arrow-left-right"></i>
                    <span>Branch Transfers</span>
                </a>
            </li>

            <li class="nav-header">Reports &amp; Financials</li>
            <li class="nav-item">
                <a class="nav-link" data-view="sp-reports">
                    <i data-lucide="receipt-text"></i>
                    <span>Sales &amp; Purchases</span>
                    <span style="background:#16a34a;color:#fff;font-size:9px;padding:2px 7px;border-radius:9px;margin-left:auto;font-weight:700;">NEW</span>
                </a>
            </li>
            <li class="nav-header" data-role-min="manager">Intelligence &amp; Admin</li>
            <li class="nav-item" data-role-min="manager">
                <a class="nav-link" data-view="reports">
                    <i data-lucide="bar-chart-3"></i>
                    <span>Reports &amp; Exports</span>
                </a>
            </li>
            <li class="nav-item" data-role-min="manager">
                <a class="nav-link" data-view="branches">
                    <i data-lucide="building-2"></i>
                    <span>Branch Monitor</span>
                </a>
            </li>
            <li class="nav-item" data-role-min="manager">
                <a class="nav-link" data-view="audit">
                    <i data-lucide="history"></i>
                    <span>Audit Trail</span>
                </a>
            </li>
            <li class="nav-item" data-role-min="admin">
                <a class="nav-link" data-view="users">
                    <i data-lucide="users"></i>
                    <span>Staff &amp; Roles</span>
                </a>
            </li>
        </ul>

        <div class="sidebar-footer">
            <div class="user-info">
                <div class="user-avatar" id="user-avatar">U</div>
                <div class="user-details">
                    <div class="user-name" id="user-full-name">User</div>
                    <div class="user-role" id="user-role-badge">Role</div>
                </div>
            </div>
            <button type="button" class="btn btn-danger btn-sm" title="Logout" onclick="TC_App.logout()"><i data-lucide="log-out"></i> Logout</button>
        </div>
    </aside>

    <!-- Main Wrapper -->
    <div class="main-wrapper">
        <!-- Topbar -->
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" id="mobile-menu-btn" onclick="TC_App.toggleMobileMenu()" aria-label="Toggle Menu"><i data-lucide="menu"></i></button>
                <h2 class="page-title" id="page-title-text">Executive Grocery Dashboard</h2>
                <div class="branch-selector">
                    <i data-lucide="map-pin"></i>
                    <span>Branch:</span>
                    <select id="branch-select"></select>
                </div>
            </div>

            <div class="topbar-right">
                <div class="live-indicator" id="live-status-badge">
                    <span class="live-dot"></span> Live Sync
                </div>
                <button class="btn btn-secondary btn-sm" onclick="BarcodeScanner.openSimModal(true)">
                    <i data-lucide="qr-code"></i> Scan QR / Barcode
                </button>
                <a href="test_suite.php" target="_blank" class="btn btn-secondary btn-sm">
                    <i data-lucide="flask-conical"></i> System Tests
                </a>
                <button type="button" class="btn btn-danger btn-sm" onclick="TC_App.logout()">
                    <i data-lucide="log-out"></i> Logout
                </button>
            </div>
        </header>

        <!-- Dynamic Content Area -->
        <main class="content-area">

            <!-- 1. VIEW: DASHBOARD -->
            <section id="view-dashboard" class="view-panel">
                <!-- KPI Grid -->
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-info">
                            <h3>Total Stock Value (FIFO)</h3>
                            <div class="kpi-value" id="dash-val-cost">$0.00</div>
                            <div class="kpi-sub">Retail Valuation: <span id="dash-val-retail">$0.00</span></div>
                        </div>
                        <div class="kpi-icon kpi-green"><i data-lucide="wallet"></i></div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-info">
                            <h3>Low Stock Alerts</h3>
                            <div class="kpi-value" id="dash-low-stock">0</div>
                            <div class="kpi-sub">At or below reorder point</div>
                        </div>
                        <div class="kpi-icon kpi-amber"><i data-lucide="alert-triangle"></i></div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-info">
                            <h3>Expiring Batches (≤ 7d)</h3>
                            <div class="kpi-value" id="dash-expiring">0</div>
                            <div class="kpi-sub">Suggested markdowns available</div>
                        </div>
                        <div class="kpi-icon kpi-red"><i data-lucide="timer"></i></div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-info">
                            <h3>Wastage &amp; Spoilage (MTD)</h3>
                            <div class="kpi-value" id="dash-wastage">$0.00</div>
                            <div class="kpi-sub">Recorded damage &amp; expired</div>
                        </div>
                        <div class="kpi-icon kpi-purple"><i data-lucide="trash-2"></i></div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-info">
                            <h3>Today's POS Sales</h3>
                            <div class="kpi-value" id="dash-today-sales">$0.00</div>
                            <div class="kpi-sub"><span id="dash-today-trans">0</span> completed receipts</div>
                        </div>
                        <div class="kpi-icon kpi-blue"><i data-lucide="receipt"></i></div>
                    </div>
                </div>

                <!-- Dashboard Charts & Action Panels -->
                <div class="dashboard-grid">
                    <div class="card">
                        <div class="card-header">
                            <span class="card-title"><i data-lucide="pie-chart"></i> Inventory Valuation by Category</span>
                        </div>
                        <div class="card-body" style="height:280px;position:relative;">
                            <canvas id="chart-categories"></canvas>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <span class="card-title"><i data-lucide="zap"></i> Quick Core Actions</span>
                        </div>
                        <div class="card-body" style="display:flex;flex-direction:column;gap:12px;">
                            <button class="btn btn-primary" onclick="TC_App.navigateTo('pos')">
                                <i data-lucide="shopping-cart"></i> Open Cashier POS Terminal
                            </button>
                            <button class="btn btn-warning" onclick="TC_App.triggerAutoPO()">
                                <i data-lucide="sparkles"></i> Run 1-Click Auto PO Engine
                            </button>
                            <button class="btn btn-secondary" onclick="TC_App.openNewGRNModal()">
                                <i data-lucide="package-plus"></i> Record Inbound GRN Delivery
                            </button>
                            <button class="btn btn-secondary" onclick="TC_App.navigateTo('expiry')">
                                <i data-lucide="calendar-clock"></i> Review Expiring &amp; Markdowns
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2. VIEW: STOCK MATRIX -->
            <section id="view-stock" class="view-panel" style="display:none;">
                <div class="card">
                    <div class="card-header">
                        <span class="card-title"><i data-lucide="boxes"></i> Multi-Branch Real-Time Inventory Matrix</span>
                        <div class="toolbar-right">
                            <button class="btn btn-secondary btn-sm" onclick="BarcodeScanner.openSimModal(true)"><i data-lucide="qr-code"></i> Scan Stock QR</button>
                            <button class="btn btn-primary btn-sm" data-role-min="manager" onclick="TC_App.openAddStockModal()"><i data-lucide="plus"></i> Add New Stock</button>
                            <button class="btn btn-secondary btn-sm" onclick="TC_App.loadStockView()"><i data-lucide="refresh-cw"></i> Refresh Stock</button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table" id="table-stock-matrix">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Category</th>
                                        <th>Selling Price</th>
                                        <th>Company Total</th>
                                        <th>Stock Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 3. VIEW: CASHIER POS TERMINAL -->
            <section id="view-pos" class="view-panel" style="display:none;">
                <div class="pos-container">
                    <!-- Left: Product Catalog & Quick Search -->
                    <div class="pos-catalog-panel">
                        <div class="pos-search-bar">
                            <div class="search-input-wrap" style="flex:1;">
                                <span class="search-icon"><i data-lucide="search"></i></span>
                                <input type="text" class="scanner-input" placeholder="Scan barcode or type name..." oninput="TC_POS.searchProducts(this.value)">
                            </div>
                            <button class="btn btn-secondary btn-sm" onclick="BarcodeScanner.openSimModal(true)">
                                <i data-lucide="qr-code"></i> Scan QR
                            </button>
                        </div>
                        <div class="pos-categories-tabs" id="pos-categories"></div>
                        <div class="pos-products-grid" id="pos-products-grid"></div>
                    </div>

                    <!-- Right: Cart & Tender -->
                    <div class="pos-cart-panel">
                        <div class="pos-cart-header">
                            <h3>Active Cart Items</h3>
                            <button class="btn btn-secondary btn-sm" onclick="TC_POS.clearCart()">Clear</button>
                        </div>
                        <div class="pos-cart-items" id="pos-cart-items"></div>
                        <div class="cart-summary">
                            <div class="summary-line"><span>Subtotal:</span><span id="pos-subtotal">$0.00</span></div>
                            <div class="summary-line"><span>Promotional Discount:</span><span id="pos-discount" style="color:var(--danger);">-$0.00</span></div>
                            <div class="summary-line"><span>Sales Tax (VAT):</span><span id="pos-tax">$0.00</span></div>
                            <div class="summary-line total"><span>Total Payable:</span><span id="pos-grand-total">$0.00</span></div>
                            <button class="pos-checkout-btn" onclick="TC_POS.openCheckoutModal()">
                                <i data-lucide="credit-card"></i> Proceed to Tender / Pay
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 4. VIEW: PERISHABLES & EXPIRY -->
            <section id="view-expiry" class="view-panel" style="display:none;">
                <div class="card">
                    <div class="card-header">
                        <span class="card-title">🍎 Expiry Tracking, FEFO Picking & Markdown Engine</span>
                        <div style="font-size:12px;color:var(--text-muted);">
                            Highlights batches expiring within 14 days with automated price markdown recommendations.
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table" id="table-expiry">
                                <thead>
                                    <tr>
                                        <th>Product / SKU</th>
                                        <th>Batch #</th>
                                        <th>Expiry Date</th>
                                        <th>Stock (Shelf / Backroom)</th>
                                        <th>Price</th>
                                        <th>Suggested Clearance Markdown</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 5. VIEW: PURCHASING & AUTO REPLENISHMENT -->
            <section id="view-purchasing" class="view-panel" style="display:none;">
                <div class="card">
                    <div class="card-header">
                        <span class="card-title">⚠️ Reorder Point Stock Alerts</span>
                        <button class="btn btn-warning" onclick="TC_App.triggerAutoPO()">
                            ⚡ Generate Automatic Purchase Orders
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table" id="table-reorder-alerts">
                                <thead>
                                    <tr>
                                        <th>Product / SKU</th>
                                        <th>Category</th>
                                        <th>Current Stock</th>
                                        <th>Suggested Order Qty</th>
                                        <th>Preferred Supplier</th>
                                        <th>Contract Unit Cost</th>
                                        <th>Est. Total Cost</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <span class="card-title">📑 Purchase Orders Log</span>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table" id="table-pos">
                                <thead>
                                    <tr>
                                        <th>PO Number</th>
                                        <th>Supplier</th>
                                        <th>Order Date</th>
                                        <th>Expected Delivery</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <th>Generation Type</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 6. VIEW: GOODS RECEIVED NOTES (GRN) -->
            <section id="view-grn" class="view-panel" style="display:none;">
                <div class="card">
                    <div class="card-header">
                        <span class="card-title">📥 Goods Received Notes (GRN) Receiving</span>
                        <button class="btn btn-primary" onclick="TC_App.openNewGRNModal()">
                            + New Inbound Delivery (GRN)
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table" id="table-grn">
                                <thead>
                                    <tr>
                                        <th>GRN #</th>
                                        <th>Matched PO #</th>
                                        <th>Supplier</th>
                                        <th>Invoice #</th>
                                        <th>Received Date</th>
                                        <th>Units Received</th>
                                        <th>Received By</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 7. VIEW: STOCKTAKES & VARIANCES -->
            <section id="view-stocktake" class="view-panel" style="display:none;">
                <div class="card">
                    <div class="card-header">
                        <span class="card-title">🔍 Stocktake Audits & Variance Reconciliation</span>
                        <div class="toolbar-right">
                            <button class="btn btn-primary" onclick="TC_App.startNewStocktakePrompt()">
                                + Start New Stocktake Session
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table" id="table-stocktakes">
                                <thead>
                                    <tr>
                                        <th>Count #</th>
                                        <th>Audit Type</th>
                                        <th>Status</th>
                                        <th>Started At</th>
                                        <th>Lines Counted</th>
                                        <th>Net Variance Cost</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 8. VIEW: INTER-BRANCH TRANSFERS -->
            <section id="view-transfers" class="view-panel" style="display:none;">
                <div class="card">
                    <div class="card-header">
                        <span class="card-title">🔄 Inter-Branch Stock Transfers</span>
                        <button class="btn btn-primary" onclick="TC_App.openTransferModal()">
                            + Request New Transfer
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table" id="table-transfers">
                                <thead>
                                    <tr>
                                        <th>Transfer #</th>
                                        <th>From Branch</th>
                                        <th>To Branch</th>
                                        <th>Status</th>
                                        <th>Requested At</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SP-REPORTS: SALES & PURCHASES REPORT -->
            <section id="view-sp-reports" class="view-panel" style="display:none;">
                <div class="sp-report-header">
                    <div>
                        <h2>🧾 Sales &amp; Purchases Report Center</h2>
                        <p>Generate, filter, and export Sales and Purchase reports as PDF or CSV.</p>
                    </div>
                    <div class="sp-export-actions">
                        <button class="btn btn-secondary" onclick="SPReports.exportCSV()" title="Download active report as CSV">📥 Export CSV</button>
                        <button class="btn btn-primary" onclick="SPReports.exportPDF()" title="Print or save active report as PDF">📄 Export PDF</button>
                        <button class="btn btn-secondary" onclick="SPReports.refresh()" title="Refresh report data">🔄 Refresh</button>
                    </div>
                </div>

                <!-- Tab Switcher -->
                <div class="sp-tab-bar">
                    <button id="sp-tab-sales" class="sp-tab sp-tab-active" onclick="SPReports.switchTab('sales')">
                        💳 Sales Report
                    </button>
                    <button id="sp-tab-purchases" class="sp-tab" onclick="SPReports.switchTab('purchases')">
                        📦 Purchases Report
                    </button>
                </div>

                <!-- Filters Bar -->
                <div class="card" style="margin-bottom:16px;">
                    <div class="card-body" style="padding:16px 20px;">
                        <div class="sp-filters-grid">
                            <div class="form-group" style="margin:0;">
                                <label>Date From</label>
                                <input type="date" id="sp-date-from" class="form-control" onchange="SPReports.onCustomDateChange()">
                            </div>
                            <div class="form-group" style="margin:0;">
                                <label>Date To</label>
                                <input type="date" id="sp-date-to" class="form-control" onchange="SPReports.onCustomDateChange()">
                            </div>
                            <div class="form-group" style="margin:0;">
                                <label>Branch Scope</label>
                                <select id="sp-branch-select" class="form-control" onchange="SPReports.refresh()">
                                    <option value="current">Current Active Branch</option>
                                    <option value="all">All Branches (Consolidated)</option>
                                </select>
                            </div>
                            <div class="form-group" style="margin:0;">
                                <label>Quick Period</label>
                                <select id="sp-quick-period" class="form-control" onchange="SPReports.applyQuickPeriod(this.value)">
                                    <option value="">Custom Range</option>
                                    <option value="today">Today</option>
                                    <option value="yesterday">Yesterday</option>
                                    <option value="week">Last 7 Days</option>
                                    <option value="month" selected>Last 30 Days</option>
                                    <option value="quarter">Last 90 Days</option>
                                    <option value="year">This Year</option>
                                </select>
                            </div>
                            <div class="form-group" style="margin:0;">
                                <label>Search / Filter Rows</label>
                                <input type="text" id="sp-search-input" class="form-control" placeholder="Search product, SKU, supplier, GRN..." oninput="SPReports.filterRows(this.value)">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- KPI Summary Strip -->
                <div id="sp-kpi-strip"></div>

                <!-- SALES PANEL -->
                <div id="sp-panel-sales">
                    <div class="card" style="margin-bottom:16px;">
                        <div class="card-header">
                            <span class="card-title">💳 Sales by Product</span>
                            <span id="sp-sales-row-count" class="sp-count-label">Loading...</span>
                        </div>
                        <div class="card-body" style="padding:0;">
                            <div class="table-responsive" style="max-height:420px;overflow-y:auto;">
                                <table class="data-table sp-sticky-table" id="sp-table-sales-products">
                                    <thead>
                                        <tr>
                                            <th>#</th><th>Product / SKU</th><th>Category</th>
                                            <th>Units Sold</th><th>Revenue</th><th>COGS</th>
                                            <th>Gross Profit</th><th>Margin %</th><th>Payment Method</th>
                                        </tr>
                                    </thead>
                                    <tbody id="sp-tbody-sales-products"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div style="display:grid;grid-template-columns:2fr 1fr;gap:16px;" class="sp-two-col">
                        <div class="card">
                            <div class="card-header"><span class="card-title">📅 Daily Sales Breakdown</span></div>
                            <div class="card-body" style="padding:0;">
                                <div class="table-responsive" style="max-height:320px;overflow-y:auto;">
                                    <table class="data-table sp-sticky-table">
                                        <thead>
                                            <tr>
                                                <th>Date</th><th>Receipts</th><th>Units Sold</th>
                                                <th>Revenue</th><th>Gross Profit</th><th>Avg Ticket</th>
                                            </tr>
                                        </thead>
                                        <tbody id="sp-tbody-sales-daily"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header"><span class="card-title">💰 Payment Method Split</span></div>
                            <div class="card-body" style="padding:0;">
                                <div class="table-responsive">
                                    <table class="data-table">
                                        <thead><tr><th>Method</th><th>Receipts</th><th>Total</th></tr></thead>
                                        <tbody id="sp-tbody-payment-methods"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- PURCHASES PANEL -->
                <div id="sp-panel-purchases" style="display:none;">
                    <div class="card" style="margin-bottom:16px;">
                        <div class="card-header">
                            <span class="card-title">📦 Goods Received Deliveries (GRN)</span>
                            <span id="sp-purchases-row-count" class="sp-count-label">Loading...</span>
                        </div>
                        <div class="card-body" style="padding:0;">
                            <div class="table-responsive" style="max-height:400px;overflow-y:auto;">
                                <table class="data-table sp-sticky-table" id="sp-table-grns">
                                    <thead>
                                        <tr>
                                            <th>#</th><th>GRN #</th><th>PO Ref</th><th>Date</th><th>Supplier</th>
                                            <th>Invoice #</th><th>Branch</th><th>Lines</th>
                                            <th>Total Qty</th><th>Total Value</th><th>Status</th><th>Received By</th>
                                        </tr>
                                    </thead>
                                    <tbody id="sp-tbody-grns"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="card" style="margin-bottom:16px;">
                        <div class="card-header"><span class="card-title">📋 Products Purchased</span></div>
                        <div class="card-body" style="padding:0;">
                            <div class="table-responsive" style="max-height:360px;overflow-y:auto;">
                                <table class="data-table sp-sticky-table">
                                    <thead>
                                        <tr>
                                            <th>#</th><th>Product / SKU</th><th>Category</th><th>Supplier</th>
                                            <th>Units Received</th><th>Min Cost</th><th>Max Cost</th><th>Avg Cost</th><th>Total Cost</th>
                                        </tr>
                                    </thead>
                                    <tbody id="sp-tbody-products-received"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><span class="card-title">🏭 Spend by Supplier</span></div>
                        <div class="card-body" style="padding:0;">
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr><th>Supplier</th><th>GRN Count</th><th>Total Units Received</th><th>Total Spend</th></tr>
                                    </thead>
                                    <tbody id="sp-tbody-suppliers"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 9. VIEW: REPORTS & ANALYTICS -->
            <section id="view-reports" class="view-panel" style="display:none;">
                <div class="card" style="margin-bottom: 20px;">
                    <div class="card-header" style="flex-wrap: wrap; gap: 14px; justify-content: space-between; align-items: center;">
                        <div style="display:flex; align-items:center; gap: 10px;">
                            <span class="card-title" style="font-size: 18px;">📊 Reports & Analytical Intelligence</span>
                            <span class="badge-tag success" style="font-size: 11px;">PDF & CSV Export Engine</span>
                        </div>
                        <div class="toolbar-right" style="display:flex; gap: 10px; flex-wrap: wrap;">
                            <button class="btn btn-secondary" onclick="TC_Reports.exportCSV()" title="Download current report as CSV">
                                📥 Export as CSV
                            </button>
                            <button class="btn btn-primary" onclick="TC_Reports.exportPDF()" title="Print or save as executive PDF">
                                📄 Export as PDF
                            </button>
                            <button class="btn btn-secondary btn-icon" onclick="TC_Reports.loadCurrentReport()" title="Refresh Data">
                                🔄
                            </button>
                        </div>
                    </div>
                    <div class="card-body" style="background: var(--bg-main); border-bottom: 1px solid var(--border); padding: 18px 24px;">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; align-items: flex-end;">
                            <div class="form-group" style="margin-bottom:0;">
                                <label style="font-weight: 700; font-size: 12px; text-transform: uppercase; color: var(--primary-darker);">Select Report Type</label>
                                <select id="report-type-select" class="form-control" onchange="TC_Reports.onReportTypeChange(this.value)">
                                    <optgroup label="Inventory Valuation & Control">
                                        <option value="valuation" selected>💰 Stock Valuation (FIFO vs WAC)</option>
                                        <option value="abc">📊 ABC Pareto Analysis (Revenue Class)</option>
                                        <option value="stock_matrix">📦 Live Stock Matrix (Shelf vs Backroom)</option>
                                        <option value="stocktake_variance">🔍 Stocktake Audits & Variance Report</option>
                                    </optgroup>
                                    <optgroup label="Perishables & Spoilage">
                                        <option value="perishables">🍎 Perishables & Expiry Risk Tracker</option>
                                        <option value="wastage">🗑️ Spoilage & Wastage Loss Summary</option>
                                    </optgroup>
                                    <optgroup label="Demand & Velocity">
                                        <option value="forecast">📈 Demand Forecast & DOI Runout Risk</option>
                                        <option value="movers">🚀 Fast & Slow Moving SKUs (Velocity)</option>
                                        <option value="margins">🏷️ Gross Margins & Profitability</option>
                                    </optgroup>
                                    <optgroup label="Sales & Financials">
                                        <option value="sales_reconciliation">🧾 Daily Sales & Cashier Tender Reconciliation</option>
                                    </optgroup>
                                </select>
                            </div>

                            <div class="form-group" style="margin-bottom:0;">
                                <label style="font-weight: 700; font-size: 12px; text-transform: uppercase; color: var(--primary-darker);">Branch Scope</label>
                                <select id="report-branch-select" class="form-control" onchange="TC_Reports.loadCurrentReport()">
                                    <option value="current">Current Active Branch</option>
                                    <option value="all">All Branches (Consolidated)</option>
                                </select>
                            </div>

                            <div class="form-group" style="margin-bottom:0;">
                                <label style="font-weight: 700; font-size: 12px; text-transform: uppercase; color: var(--primary-darker);">Timeframe / Period</label>
                                <select id="report-period-select" class="form-control" onchange="TC_Reports.loadCurrentReport()">
                                    <option value="30" selected>Last 30 Days (Standard)</option>
                                    <option value="7">Last 7 Days (Weekly)</option>
                                    <option value="1">Today (Daily Close)</option>
                                    <option value="90">Last 90 Days (Quarterly)</option>
                                    <option value="365">This Year (Annual)</option>
                                </select>
                            </div>

                            <div class="form-group" style="margin-bottom:0;">
                                <label style="font-weight: 700; font-size: 12px; text-transform: uppercase; color: var(--primary-darker);">Search / Filter Rows</label>
                                <input type="text" id="report-search-input" class="form-control" placeholder="Search by product, SKU, batch..." oninput="TC_Reports.filterTable(this.value)">
                            </div>
                        </div>
                    </div>

                    <!-- Dynamic KPI Strip -->
                    <div id="report-kpi-strip" style="display: flex; gap: 14px; padding: 14px 24px; background: #ffffff; border-bottom: 1px solid var(--border); overflow-x: auto;"></div>

                    <!-- Report Preview Table -->
                    <div class="card-body" style="padding: 0;">
                        <div class="table-responsive" style="max-height: 560px; overflow-y: auto;">
                            <table class="data-table" id="report-preview-table">
                                <thead id="report-table-head"></thead>
                                <tbody id="report-table-body"></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Report Table Summary Footer -->
                    <div class="card-footer" id="report-table-footer" style="display:flex; justify-content:space-between; align-items:center; padding: 12px 24px; background: var(--bg-main); font-size: 13px; color: var(--text-muted);">
                        <div id="report-row-count">0 records loaded</div>
                        <div style="font-size:12px; color:var(--text-light);">TC Limited Enterprise Inventory Reporting</div>
                    </div>
                </div>
            </section>

            <!-- 9b. VIEW: BRANCH MONITOR & RECORDS -->
            <section id="view-branches" class="view-panel" style="display:none;">
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-info">
                            <h3>Branches Using System</h3>
                            <div class="kpi-value" id="bm-active-branches">0 / 0</div>
                            <div class="kpi-sub">Active branches with records</div>
                        </div>
                        <div class="kpi-icon kpi-green">🏢</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-info">
                            <h3>Assigned Staff</h3>
                            <div class="kpi-value" id="bm-total-staff">0</div>
                            <div class="kpi-sub">Across all branches</div>
                        </div>
                        <div class="kpi-icon kpi-blue">👥</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-info">
                            <h3>Total Branch Sales</h3>
                            <div class="kpi-value" id="bm-total-sales">$0.00</div>
                            <div class="kpi-sub"><span id="bm-total-receipts">0</span> completed receipts</div>
                        </div>
                        <div class="kpi-icon kpi-amber">💳</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-info">
                            <h3>Total Stock Records</h3>
                            <div class="kpi-value" id="bm-total-movements">0</div>
                            <div class="kpi-sub">Audit movements logged</div>
                        </div>
                        <div class="kpi-icon kpi-purple">📜</div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <span class="card-title">🏢 Branches Using System &amp; Activity Summary</span>
                        <button class="btn btn-secondary btn-sm" onclick="TC_App.loadBranchesMonitorView()">🔄 Refresh Monitor</button>
                    </div>
                    <div class="card-body" style="padding:0;">
                        <div class="table-responsive">
                            <table class="data-table" id="table-branch-monitor">
                                <thead>
                                    <tr>
                                        <th>Branch</th>
                                        <th>System Usage</th>
                                        <th>Staff</th>
                                        <th>SKUs / Units</th>
                                        <th>Stock Value</th>
                                        <th>Sales (Receipts)</th>
                                        <th>GRNs / POs</th>
                                        <th>Audit Records</th>
                                        <th>Last Activity</th>
                                        <th>Records</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Branch Records Drilldown Card -->
                <div class="card" id="branch-records-card" style="display:none;">
                    <div class="card-header">
                        <span class="card-title" id="branch-records-title">📋 Branch Records</span>
                        <span id="branch-records-meta" style="font-size:12px;color:var(--text-muted);"></span>
                    </div>
                    <div class="card-body">
                        <div class="sp-tab-bar" style="margin-bottom:16px;">
                            <button type="button" class="sp-tab sp-tab-active" data-br-tab="sales" onclick="TC_App.switchBranchRecordTab('sales')">💳 Sales</button>
                            <button type="button" class="sp-tab" data-br-tab="grns" onclick="TC_App.switchBranchRecordTab('grns')">📥 GRNs</button>
                            <button type="button" class="sp-tab" data-br-tab="inventory" onclick="TC_App.switchBranchRecordTab('inventory')">📦 Inventory</button>
                            <button type="button" class="sp-tab" data-br-tab="movements" onclick="TC_App.switchBranchRecordTab('movements')">📜 Movements</button>
                            <button type="button" class="sp-tab" data-br-tab="staff" onclick="TC_App.switchBranchRecordTab('staff')">👥 Staff</button>
                        </div>

                        <div id="br-panel-sales" class="br-tab-panel">
                            <div class="table-responsive" style="max-height:360px;overflow-y:auto;">
                                <table class="data-table">
                                    <thead><tr><th>Receipt #</th><th>Date / Time</th><th>Cashier</th><th>Method</th><th>Total</th><th>Status</th></tr></thead>
                                    <tbody id="br-tbody-sales"></tbody>
                                </table>
                            </div>
                        </div>

                        <div id="br-panel-grns" class="br-tab-panel" style="display:none;">
                            <div class="table-responsive" style="max-height:360px;overflow-y:auto;">
                                <table class="data-table">
                                    <thead><tr><th>GRN #</th><th>Received Date</th><th>Supplier</th><th>Invoice #</th><th>Total Qty</th><th>Total Value</th><th>Received By</th></tr></thead>
                                    <tbody id="br-tbody-grns"></tbody>
                                </table>
                            </div>
                        </div>

                        <div id="br-panel-inventory" class="br-tab-panel" style="display:none;">
                            <div class="table-responsive" style="max-height:360px;overflow-y:auto;">
                                <table class="data-table">
                                    <thead><tr><th>Product / SKU</th><th>Category</th><th>Shelf</th><th>Backroom</th><th>Total Qty</th><th>Cost Value</th></tr></thead>
                                    <tbody id="br-tbody-inventory"></tbody>
                                </table>
                            </div>
                        </div>

                        <div id="br-panel-movements" class="br-tab-panel" style="display:none;">
                            <div class="table-responsive" style="max-height:360px;overflow-y:auto;">
                                <table class="data-table">
                                    <thead><tr><th>Timestamp</th><th>Product / SKU</th><th>Location</th><th>Type</th><th>Ref</th><th>Change</th><th>After</th><th>User</th></tr></thead>
                                    <tbody id="br-tbody-movements"></tbody>
                                </table>
                            </div>
                        </div>

                        <div id="br-panel-staff" class="br-tab-panel" style="display:none;">
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead><tr><th>Full Name</th><th>Username</th><th>Role</th><th>Email</th><th>Status</th></tr></thead>
                                    <tbody id="br-tbody-staff"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 10. VIEW: AUDIT TRAIL -->
            <section id="view-audit" class="view-panel" style="display:none;">
                <div class="card">
                    <div class="card-header">
                        <span class="card-title">📜 Immutable Stock Movement Audit Trail</span>
                        <button class="btn btn-secondary btn-sm" onclick="TC_App.loadAuditView()">🔄 Refresh Log</button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table" id="table-audit">
                                <thead>
                                    <tr>
                                        <th>Timestamp</th>
                                        <th>Product / SKU</th>
                                        <th>Location</th>
                                        <th>Movement Type</th>
                                        <th>Reference ID</th>
                                        <th>Before</th>
                                        <th>Qty Change</th>
                                        <th>After</th>
                                        <th>User</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 11. VIEW: USERS & RBAC -->
            <section id="view-users" class="view-panel" style="display:none;">
                <div class="card">
                    <div class="card-header">
                        <span class="card-title">👥 Staff Directory & Role-Based Access Control</span>
                        <button class="btn btn-primary" onclick="TC_App.openAddUserModal()">
                            + Add New Staff User
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table" id="table-users">
                                <thead>
                                    <tr>
                                        <th>Full Name</th>
                                        <th>Username</th>
                                        <th>Assigned Role</th>
                                        <th>Home Branch</th>
                                        <th>POS PIN</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

        </main>
    </div>

    <!-- Toast Notifications Container -->
    <div class="toast-container" id="toast-container"></div>

    <!-- Printable Thermal Receipt (Hidden on screen, visible during window.print()) -->
    <div id="printable-receipt" class="print-only" style="display:none;"></div>
    <!-- Printable Executive Report (Hidden on screen, visible during window.print() report mode) -->
    <div id="printable-report" class="print-only" style="display:none;"></div>

    <!-- ===================================================================
         MODALS
         =================================================================== -->

    <!-- Modal 1: Mobile QR & Barcode Scanner -->
    <div class="modal-overlay" id="modal-scanner-sim">
        <div class="modal-card">
            <div class="modal-header">
                <h3>📷 Mobile QR &amp; Barcode Scanner</h3>
                <button class="modal-close" onclick="BarcodeScanner.closeSimModal()">✕</button>
            </div>
            <div class="modal-body">
                <p style="font-size:13px;color:var(--text-muted);margin-bottom:12px;">
                    Use your phone camera to scan a product QR code or barcode, or enter/select a code manually below:
                </p>

                <!-- Mobile Camera Scanner Controls -->
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
                    <button type="button" id="btn-start-qr-cam" class="btn btn-primary btn-sm" onclick="BarcodeScanner.startCamera()">
                        📷 Start Rear Camera
                    </button>
                    <button type="button" id="btn-stop-qr-cam" class="btn btn-danger btn-sm" style="display:none;" onclick="BarcodeScanner.stopCamera()">
                        ⏹ Stop Camera
                    </button>
                    <button type="button" id="btn-flip-qr-cam" class="btn btn-secondary btn-sm" style="display:none;" onclick="BarcodeScanner.flipCamera()">
                        🔄 Flip Camera
                    </button>
                    <label class="btn btn-secondary btn-sm" style="margin:0;cursor:pointer;">
                        🖼️ Scan Photo
                        <input type="file" id="qr-photo-input" accept="image/*" capture="environment" style="display:none;" onchange="BarcodeScanner.scanImageFile(this)">
                    </label>
                </div>

                <!-- Camera Viewport -->
                <div id="qr-reader-wrap" style="display:none;margin-bottom:14px;border:2px solid var(--primary-border);border-radius:var(--radius-sm);overflow:hidden;background:#000;">
                    <div id="qr-reader" style="width:100%;"></div>
                </div>
                <div id="qr-cam-status" style="display:none;font-size:12px;margin-bottom:12px;padding:8px 10px;border-radius:6px;background:var(--primary-light);color:var(--primary-darker);"></div>

                <div class="form-group">
                    <label>Scan or Type Barcode / QR / SKU</label>
                    <input type="text" id="sim-barcode-input" class="form-control" placeholder="e.g. 8901001001" onkeydown="if(event.key==='Enter') BarcodeScanner.submitSimScan()">
                </div>
                <div style="font-size:12px;font-weight:700;margin-bottom:8px;color:var(--dark);">Quick Test Barcodes:</div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    <button class="btn btn-secondary btn-sm" onclick="document.getElementById('sim-barcode-input').value='8901001001'; BarcodeScanner.submitSimScan()">🥛 Milk 1L (8901001001)</button>
                    <button class="btn btn-secondary btn-sm" onclick="document.getElementById('sim-barcode-input').value='8902001002'; BarcodeScanner.submitSimScan()">🍅 Tomatoes 1kg (8902001002)</button>
                    <button class="btn btn-secondary btn-sm" onclick="document.getElementById('sim-barcode-input').value='8903001001'; BarcodeScanner.submitSimScan()">🍞 White Bread (8903001001)</button>
                    <button class="btn btn-secondary btn-sm" onclick="document.getElementById('sim-barcode-input').value='8905001001'; BarcodeScanner.submitSimScan()">🍚 Basmati Rice (8905001001)</button>
                    <button class="btn btn-secondary btn-sm" onclick="document.getElementById('sim-barcode-input').value='8906001001'; BarcodeScanner.submitSimScan()">💧 Spring Water (8906001001)</button>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="BarcodeScanner.closeSimModal()">Cancel</button>
                <button class="btn btn-primary" onclick="BarcodeScanner.submitSimScan()">Lookup / Add</button>
            </div>
        </div>
    </div>

    <!-- Modal 2: POS Checkout / Tender -->
    <div class="modal-overlay" id="modal-checkout">
        <div class="modal-card">
            <div class="modal-header">
                <h3>💳 Complete POS Checkout</h3>
                <button class="modal-close" onclick="TC_POS.closeCheckoutModal()">✕</button>
            </div>
            <div class="modal-body">
                <div style="text-align:center;padding:16px 0;background:#f8fafc;border-radius:var(--radius-sm);margin-bottom:16px;">
                    <div style="font-size:13px;color:var(--text-muted);font-weight:600;">AMOUNT DUE</div>
                    <div style="font-size:32px;font-weight:800;color:var(--primary-dark);" id="checkout-payable">$0.00</div>
                </div>

                <div class="form-group">
                    <label>Payment Method</label>
                    <select id="checkout-payment-method" class="form-control">
                        <option value="CASH">Cash</option>
                        <option value="CARD">Debit / Credit Card</option>
                        <option value="MOBILE_MONEY">EcoCash / Mobile Money</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Amount Tendered ($)</label>
                    <input type="number" step="0.01" id="checkout-tendered" class="form-control" oninput="TC_POS.calculateChange()">
                </div>

                <div style="display:flex;justify-content:space-between;padding:12px;background:#f1f5f9;border-radius:6px;font-size:14px;font-weight:700;">
                    <span>Change Due:</span>
                    <span id="checkout-change" style="color:var(--dark);">$0.00</span>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="TC_POS.closeCheckoutModal()">Cancel</button>
                <button class="btn btn-primary" onclick="TC_POS.processPayment()">Complete Sale & Print Receipt</button>
            </div>
        </div>
    </div>

    <!-- Modal 3: Batches Detail -->
    <div class="modal-overlay" id="modal-batches">
        <div class="modal-card wide">
            <div class="modal-header">
                <h3 id="modal-batches-title">Batch & Lot Details</h3>
                <button class="modal-close" onclick="TC_App.closeBatchesModal()">✕</button>
            </div>
            <div class="modal-body">
                <table class="data-table" id="table-batches">
                    <thead>
                        <tr>
                            <th>Batch #</th>
                            <th>Expiry Date</th>
                            <th>Unit Cost</th>
                            <th>Shelf Qty</th>
                            <th>Backroom Qty</th>
                            <th>Total Qty</th>
                            <th>Supplier</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="TC_App.closeBatchesModal()">Close</button>
            </div>
        </div>
    </div>

    <!-- Modal 4: Shelf Replenishment -->
    <div class="modal-overlay" id="modal-replenish">
        <div class="modal-card">
            <div class="modal-header">
                <h3>Shelf Replenishment</h3>
                <button class="modal-close" onclick="TC_App.closeReplenishModal()">✕</button>
            </div>
            <div class="modal-body">
                <div style="font-size:14px;font-weight:700;margin-bottom:12px;" id="replenish-product-name">Product Name</div>
                <input type="hidden" id="replenish-product-id">

                <div class="form-group">
                    <label>Select Batch to Move (FEFO Priority)</label>
                    <select id="replenish-batch-select" class="form-control"></select>
                </div>

                <div class="form-group">
                    <label>Quantity to Transfer to Sales Shelf</label>
                    <input type="number" id="replenish-quantity" class="form-control" value="10" min="1">
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="TC_App.closeReplenishModal()">Cancel</button>
                <button class="btn btn-primary" onclick="TC_App.submitReplenishment()">Move to Shelf</button>
            </div>
        </div>
    </div>

    <!-- Modal 5: Spoilage / Wastage Logging -->
    <div class="modal-overlay" id="modal-wastage">
        <div class="modal-card">
            <div class="modal-header">
                <h3>Log Wastage & Spoilage</h3>
                <button class="modal-close" onclick="TC_App.closeWastageModal()">✕</button>
            </div>
            <div class="modal-body">
                <div style="font-size:14px;font-weight:700;margin-bottom:12px;" id="waste-item-name">Item</div>
                <input type="hidden" id="waste-product-id">
                <input type="hidden" id="waste-batch-id">

                <div class="form-group">
                    <label>Quarantine Location</label>
                    <select id="waste-location" class="form-control">
                        <option value="SHELF">Sales Floor Shelf</option>
                        <option value="BACKROOM">Backroom Cold Room / Rack</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Quantity Spoilage / Wasted</label>
                    <input type="number" id="waste-quantity" class="form-control" value="1" min="1">
                </div>

                <div class="form-group">
                    <label>Reason Code</label>
                    <select id="waste-reason" class="form-control">
                        <option value="EXPIRED">Passed Expiry Date</option>
                        <option value="SPOILED_ROTTEN">Spoiled / Rotten (Perishable Decay)</option>
                        <option value="DAMAGED_DROPPED">Damaged / Broken / Dropped</option>
                        <option value="TEMP_FAILURE">Cold-Chain Temperature Abuse</option>
                        <option value="PEST_DAMAGE">Pest / Rodent Contamination</option>
                        <option value="THEFT_PILFERAGE">Theft / Unaccounted Shortage</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Notes / Inspector Remarks</label>
                    <input type="text" id="waste-notes" class="form-control" placeholder="e.g. Broken packaging discovered during shelf reset">
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="TC_App.closeWastageModal()">Cancel</button>
                <button class="btn btn-danger" onclick="TC_App.submitWastage()">Confirm Wastage Write-Off</button>
            </div>
        </div>
    </div>

    <!-- Modal 6: New Inbound GRN Delivery -->
    <div class="modal-overlay" id="modal-grn">
        <div class="modal-card wide">
            <div class="modal-header">
                <h3>📥 Inbound Delivery: Goods Received Note (GRN)</h3>
                <button class="modal-close" onclick="TC_App.closeGRNModal()">✕</button>
            </div>
            <div class="modal-body">
                <div class="form-grid-3">
                    <div class="form-group">
                        <label>Supplier</label>
                        <select id="grn-supplier-id" class="form-control">
                            <option value="1">Golden Meadow Dairy Co</option>
                            <option value="2">FreshHarvest Farms Ltd</option>
                            <option value="3">Sunrise Bakery Mills</option>
                            <option value="4">PrimeCuts Butchery</option>
                            <option value="5">National Foods & Pantry</option>
                            <option value="6">PureFlow Springs</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Delivery Invoice #</label>
                        <input type="text" id="grn-invoice-no" class="form-control" placeholder="e.g. INV-2026-992">
                    </div>
                    <div class="form-group">
                        <label>Notes</label>
                        <input type="text" id="grn-notes" class="form-control" placeholder="Refrigerated truck ok">
                    </div>
                </div>

                <div style="display:flex;justify-content:space-between;align-items:center;margin:16px 0 8px 0;">
                    <div style="font-weight:700;font-size:13px;">Receiving Items & Shelf/Backroom Allocation</div>
                    <button class="btn btn-secondary btn-sm" onclick="TC_App.addGRNRow()">+ Add Item Row</button>
                </div>

                <div class="table-responsive">
                    <table class="data-table" id="table-grn-items">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Batch / Lot #</th>
                                <th>Expiry Date</th>
                                <th>Qty Recv</th>
                                <th>Shelf Qty</th>
                                <th>Unit Cost ($)</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="TC_App.closeGRNModal()">Cancel</button>
                <button class="btn btn-primary" onclick="TC_App.submitGRN()">Post GRN to Inventory</button>
            </div>
        </div>
    </div>

    <!-- Modal 7: Variance Report Modal -->
    <div class="modal-overlay" id="modal-variance-report">
        <div class="modal-card wide">
            <div class="modal-header">
                <h3 id="variance-report-title">Variance Audit Report</h3>
                <button class="modal-close" onclick="TC_App.closeVarianceModal()">✕</button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table class="data-table" id="table-variance-items">
                        <thead>
                            <tr>
                                <th>Product / SKU</th>
                                <th>Location</th>
                                <th>System Qty</th>
                                <th>Counted Qty</th>
                                <th>Variance</th>
                                <th>Variance Cost</th>
                                <th>Reason Code</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="TC_App.closeVarianceModal()">Close</button>
            </div>
        </div>
    </div>

    <!-- Modal 8: Add New Staff User -->
    <div class="modal-overlay" id="modal-add-user">
        <div class="modal-card">
            <div class="modal-header">
                <h3>👥 Add New Staff Member</h3>
                <button class="modal-close" onclick="TC_App.closeAddUserModal()">✕</button>
            </div>
            <div class="modal-body">
                <form id="form-add-user" onsubmit="event.preventDefault(); TC_App.submitAddUser();">
                    <div class="form-grid-2">
                        <div class="form-group">
                            <label>Full Name *</label>
                            <input type="text" id="new-user-fullname" class="form-control" placeholder="e.g. Simba Moyo" required>
                        </div>
                        <div class="form-group">
                            <label>Username *</label>
                            <input type="text" id="new-user-username" class="form-control" placeholder="e.g. simba" required autocomplete="off">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Email Address</label>
                        <input type="email" id="new-user-email" class="form-control" placeholder="e.g. simba@tclimited.co.zw">
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label>Role Assignment *</label>
                            <select id="new-user-role" class="form-control" required>
                                <option value="4">Cashier (POS Checkout & Returns)</option>
                                <option value="3">Storekeeper (GRN, Stocktakes, Wastage)</option>
                                <option value="2">Store Manager (Purchasing, Audits, Analytics)</option>
                                <option value="1">Administrator (Full System Access)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Assigned Branch</label>
                            <select id="new-user-branch" class="form-control">
                                <option value="">All Branches (Admin / Floating)</option>
                                <option value="1" selected>TC Supermarket - Central Branch</option>
                                <option value="2">TC Express - Westgate Mall</option>
                                <option value="3">TC Fresh Mart - Borrowdale</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label>Password *</label>
                            <input type="password" id="new-user-password" class="form-control" value="password123" required>
                        </div>
                        <div class="form-group">
                            <label>POS Quick PIN (4 digits)</label>
                            <input type="text" id="new-user-pin" class="form-control" value="1234" maxlength="6" pattern="[0-9]+" placeholder="1234">
                        </div>
                    </div>

                    <div id="add-user-error" style="display:none;padding:10px;background:#fee2e2;border:1px solid #fca5a5;color:#b91c1c;border-radius:6px;font-size:12px;margin-bottom:12px;"></div>

                    <div class="modal-footer" style="padding:0;padding-top:16px;background:none;border-top:1px solid var(--border);">
                        <button type="button" class="btn btn-secondary" onclick="TC_App.closeAddUserModal()">Cancel</button>
                        <button type="submit" class="btn btn-primary">Create User Account</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal 9: Manager Add New Stock (Existing Product or Brand-New Product) -->
    <div class="modal-overlay" id="modal-add-stock">
        <div class="modal-card wide">
            <div class="modal-header">
                <h3>📦 Add New Stock (Manager)</h3>
                <button class="modal-close" onclick="TC_App.closeAddStockModal()">✕</button>
            </div>
            <div class="modal-body">
                <div class="sp-tab-bar" style="margin-bottom:16px;">
                    <button type="button" id="tab-add-existing-stock" class="sp-tab sp-tab-active" onclick="TC_App.switchAddStockTab('existing')">Add to Existing Product</button>
                    <button type="button" id="tab-add-new-product" class="sp-tab" onclick="TC_App.switchAddStockTab('new')">Create New Product + Stock</button>
                </div>

                <!-- Tab 1: Existing Product -->
                <form id="form-add-existing-stock" onsubmit="event.preventDefault(); TC_App.submitAddExistingStock();">
                    <div class="form-grid-2">
                        <div class="form-group">
                            <label>Product *</label>
                            <div style="display:flex;gap:8px;">
                                <select id="add-stock-product" class="form-control" required onchange="TC_App.onAddStockProductChange()" style="flex:1;"></select>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="TC_App.scanIntoAddStock()" title="Scan Product QR or Barcode">📷 Scan QR</button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Target Branch *</label>
                            <select id="add-stock-branch" class="form-control" required></select>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label>Location *</label>
                            <select id="add-stock-location" class="form-control">
                                <option value="SHELF">Sales Floor Shelf</option>
                                <option value="BACKROOM">Backroom / Cold Room</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Quantity to Add *</label>
                            <input type="number" step="0.01" min="0.01" id="add-stock-qty" class="form-control" value="20" required>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label>Unit Cost ($)</label>
                            <input type="number" step="0.01" min="0" id="add-stock-cost" class="form-control" placeholder="Auto from product">
                        </div>
                        <div class="form-group">
                            <label>Selling Price ($)</label>
                            <input type="number" step="0.01" min="0.01" id="add-stock-selling-price" class="form-control" placeholder="Auto from product">
                        </div>
                    </div>

                    <div class="form-grid-3">
                        <div class="form-group">
                            <label>Batch / Lot Number</label>
                            <input type="text" id="add-stock-batch" class="form-control" placeholder="Auto-generated if blank">
                        </div>
                        <div class="form-group">
                            <label>Expiry Date</label>
                            <input type="date" id="add-stock-expiry" class="form-control">
                        </div>
                        <div class="form-group">
                            <label>Notes</label>
                            <input type="text" id="add-stock-notes" class="form-control" placeholder="e.g. Direct stock top-up">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Product Image (Optional - updates product image)</label>
                        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                            <img id="add-stock-img-preview" src="" alt="Preview" style="display:none;width:54px;height:54px;object-fit:cover;border-radius:8px;border:1px solid var(--border);">
                            <input type="file" id="add-stock-image-file" class="form-control" accept="image/*" style="flex:1;min-width:200px;" onchange="TC_App.handleStockImageUpload(this, 'existing')">
                            <button type="button" class="btn btn-secondary btn-sm" onclick="TC_App.clearStockImage('existing')">Clear</button>
                        </div>
                        <input type="hidden" id="add-stock-image-data" value="">
                    </div>

                    <div id="add-stock-error" style="display:none;padding:10px;background:#fee2e2;border:1px solid #fca5a5;color:#b91c1c;border-radius:6px;font-size:12px;margin-bottom:12px;"></div>

                    <div class="modal-footer" style="padding:0;padding-top:16px;background:none;border-top:1px solid var(--border);">
                        <button type="button" class="btn btn-secondary" onclick="TC_App.closeAddStockModal()">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Stock to Inventory</button>
                    </div>
                </form>

                <!-- Tab 2: Brand-New Product + Stock -->
                <form id="form-add-new-product" style="display:none;" onsubmit="event.preventDefault(); TC_App.submitAddNewProductStock();">
                    <div class="form-grid-2">
                        <div class="form-group">
                            <label>Product Name *</label>
                            <input type="text" id="new-prod-name" class="form-control" placeholder="e.g. Organic Honey 500g" required>
                        </div>
                        <div class="form-group">
                            <label>Category *</label>
                            <select id="new-prod-category" class="form-control" required></select>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label>Barcode *</label>
                            <div style="display:flex;gap:8px;">
                                <input type="text" id="new-prod-barcode" class="form-control scanner-input" placeholder="Scan or type e.g. 8905001099" required onkeydown="if(event.key==='Enter'){event.preventDefault();}" style="flex:1;">
                                <button type="button" class="btn btn-secondary btn-sm" onclick="TC_App.scanIntoNewProductBarcode()" title="Scan Barcode or QR with Camera">📷 Scan</button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Unit of Measure (UOM)</label>
                            <select id="new-prod-uom" class="form-control">
                                <option value="unit">unit</option>
                                <option value="kg">kg</option>
                                <option value="litres">litres</option>
                                <option value="pack">pack</option>
                                <option value="can">can</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-grid-3">
                        <div class="form-group">
                            <label>Cost Price ($) *</label>
                            <input type="number" step="0.01" min="0" id="new-prod-cost" class="form-control" value="2.00" required>
                        </div>
                        <div class="form-group">
                            <label>Selling Price ($) *</label>
                            <input type="number" step="0.01" min="0.01" id="new-prod-price" class="form-control" value="3.50" required>
                        </div>
                        <div class="form-group">
                            <label>Reorder Point</label>
                            <input type="number" min="0" id="new-prod-reorder" class="form-control" value="15">
                        </div>
                    </div>

                    <div class="form-grid-3">
                        <div class="form-group">
                            <label>Initial Stock Qty *</label>
                            <input type="number" step="0.01" min="0" id="new-prod-qty" class="form-control" value="30" required>
                        </div>
                        <div class="form-group">
                            <label>Initial Location</label>
                            <select id="new-prod-location" class="form-control">
                                <option value="SHELF">Sales Floor Shelf</option>
                                <option value="BACKROOM">Backroom / Cold Room</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Target Branch</label>
                            <select id="new-prod-branch" class="form-control"></select>
                        </div>
                    </div>

                    <div class="form-grid-3">
                        <div class="form-group">
                            <label>Batch / Lot Number</label>
                            <input type="text" id="new-prod-batch" class="form-control" placeholder="Auto-generated if blank">
                        </div>
                        <div class="form-group">
                            <label>Expiry Date</label>
                            <input type="date" id="new-prod-expiry" class="form-control">
                        </div>
                        <div class="form-group" style="display:flex;align-items:center;gap:8px;padding-top:24px;">
                            <input type="checkbox" id="new-prod-perishable" style="width:18px;height:18px;">
                            <label for="new-prod-perishable" style="margin:0;cursor:pointer;">Perishable Item (FEFO)</label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Product Image (Optional)</label>
                        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                            <img id="new-prod-img-preview" src="" alt="Preview" style="display:none;width:54px;height:54px;object-fit:cover;border-radius:8px;border:1px solid var(--border);">
                            <input type="file" id="new-prod-image-file" class="form-control" accept="image/*" style="flex:1;min-width:200px;" onchange="TC_App.handleStockImageUpload(this, 'new')">
                            <button type="button" class="btn btn-secondary btn-sm" onclick="TC_App.clearStockImage('new')">Clear</button>
                        </div>
                        <input type="hidden" id="new-prod-image-data" value="">
                    </div>

                    <div id="new-prod-error" style="display:none;padding:10px;background:#fee2e2;border:1px solid #fca5a5;color:#b91c1c;border-radius:6px;font-size:12px;margin-bottom:12px;"></div>

                    <div class="modal-footer" style="padding:0;padding-top:16px;background:none;border-top:1px solid var(--border);">
                        <button type="button" class="btn btn-secondary" onclick="TC_App.closeAddStockModal()">Cancel</button>
                        <button type="submit" class="btn btn-primary">Create Product &amp; Add Stock</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="assets/js/firebase-sync.js"></script>
    <script src="assets/js/scanner.js?v=20261214c"></script>
    <script src="assets/js/charts.js"></script>
    <script src="assets/js/pos.js?v=20261214e"></script>
    <script src="assets/js/reports.js?v=20261201"></script>
    <script src="assets/js/sp-reports.js?v=20261201"></script>
    <script src="assets/js/app.js?v=20261217b"></script>
</body>
</html>
