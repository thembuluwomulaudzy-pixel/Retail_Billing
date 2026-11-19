/**
 * TC LIMITED - Reports & Analytics Center
 * Features: Multi-format PDF / CSV Export Engine, Dynamic KPI Strips, and Real-Time Data Tables
 */

const TC_Reports = {
    currentData: [],
    filteredData: [],
    currentType: 'valuation',
    currentHeaders: [],
    currentSummary: {},

    // Report Definitions & Column Specifications
    configs: {
        valuation: {
            title: 'Stock Valuation Report (FIFO vs WAC)',
            apiAction: 'valuation',
            headers: ['Product / SKU', 'Category', 'Total Units', 'FIFO Valuation', 'WAC Unit Cost', 'Total WAC Valuation', 'Retail Value', 'Gross Margin Potential'],
            csvHeaders: ['Product Name', 'SKU', 'Category', 'Total Units', 'UOM', 'FIFO Valuation ($)', 'WAC Unit Cost ($)', 'Total WAC Valuation ($)', 'Retail Value ($)', 'Potential Gross Profit ($)'],
            extractRow: (r) => [
                `<strong>${r.name}</strong><br><small class="text-muted">${r.sku}</small>`,
                r.category_name,
                `${parseFloat(r.total_stock).toFixed(1)} ${r.uom}`,
                `<strong>$${parseFloat(r.fifo_valuation).toFixed(2)}</strong>`,
                `$${parseFloat(r.weighted_avg_unit_cost).toFixed(2)}`,
                `$${parseFloat(r.wac_valuation).toFixed(2)}`,
                `$${parseFloat(r.retail_valuation).toFixed(2)}`,
                `<span class="badge-tag success">+$${parseFloat(r.potential_gross_profit).toFixed(2)}</span>`
            ],
            extractCsvRow: (r) => [
                r.name, r.sku, r.category_name, r.total_stock, r.uom,
                parseFloat(r.fifo_valuation).toFixed(2),
                parseFloat(r.weighted_avg_unit_cost).toFixed(2),
                parseFloat(r.wac_valuation).toFixed(2),
                parseFloat(r.retail_valuation).toFixed(2),
                parseFloat(r.potential_gross_profit).toFixed(2)
            ],
            calculateKpis: (data) => {
                const totalUnits = data.reduce((sum, r) => sum + parseFloat(r.total_stock || 0), 0);
                const totalFifo = data.reduce((sum, r) => sum + parseFloat(r.fifo_valuation || 0), 0);
                const totalRetail = data.reduce((sum, r) => sum + parseFloat(r.retail_valuation || 0), 0);
                const potentialProfit = totalRetail - totalFifo;
                return [
                    { label: 'Active SKUs', val: data.length },
                    { label: 'Total Physical Stock', val: totalUnits.toLocaleString() + ' Units' },
                    { label: 'Total FIFO Cost Valuation', val: '$' + totalFifo.toFixed(2), color: '#15803d' },
                    { label: 'Potential Gross Margin', val: '+$' + potentialProfit.toFixed(2), color: '#16a34a' }
                ];
            }
        },

        abc: {
            title: 'ABC Inventory Pareto Analysis',
            apiAction: 'abc_analysis',
            headers: ['Class', 'Product / SKU', 'Category', 'Units Sold', 'Revenue Contribution', 'Cumulative %', 'Management Action'],
            csvHeaders: ['Class', 'Product Name', 'SKU', 'Category', 'Units Sold', 'Total Revenue ($)', 'Cumulative Percentage (%)', 'Holding Value ($)', 'Management Priority'],
            extractRow: (r) => [
                `<span class="badge-tag ${r.abc_class === 'A' ? 'critical' : (r.abc_class === 'B' ? 'warning' : 'info')}">Class ${r.abc_class}</span>`,
                `<strong>${r.product_name}</strong><br><small class="text-muted">${r.sku}</small>`,
                r.category_name,
                r.units_sold,
                `<strong>$${parseFloat(r.total_revenue).toFixed(2)}</strong>`,
                `${r.cumulative_percentage}%`,
                `<span style="font-size:12px;">${r.management_priority}</span>`
            ],
            extractCsvRow: (r) => [
                r.abc_class, r.product_name, r.sku, r.category_name, r.units_sold,
                parseFloat(r.total_revenue).toFixed(2), r.cumulative_percentage,
                parseFloat(r.holding_value || 0).toFixed(2), r.management_priority
            ],
            calculateKpis: (data) => {
                const countA = data.filter(r => r.abc_class === 'A').length;
                const countB = data.filter(r => r.abc_class === 'B').length;
                const countC = data.filter(r => r.abc_class === 'C').length;
                const totalRev = data.reduce((sum, r) => sum + parseFloat(r.total_revenue || 0), 0);
                return [
                    { label: 'Total Products', val: data.length },
                    { label: 'Class A (Top 80% Rev)', val: countA + ' SKUs', color: '#15803d' },
                    { label: 'Class B (Next 15% Rev)', val: countB + ' SKUs', color: '#d97706' },
                    { label: 'Total Revenue Evaluated', val: '$' + totalRev.toFixed(2), color: '#14532d' }
                ];
            }
        },

        stock_matrix: {
            title: 'Stock Matrix Report (Shelf vs Backroom)',
            apiAction: 'stock_matrix',
            headers: ['Product / SKU', 'Barcode', 'Category', 'Shelf Qty', 'Backroom Qty', 'Total Stock', 'Cost Value', 'Status'],
            csvHeaders: ['Product Name', 'SKU', 'Barcode', 'Category', 'UOM', 'Shelf Qty', 'Backroom Qty', 'Total Quantity', 'Cost Price ($)', 'Selling Price ($)', 'Total Cost Value ($)', 'Stock Status'],
            extractRow: (r) => [
                `<strong>${r.product_name}</strong><br><small class="text-muted">${r.sku}</small>`,
                `<code>${r.barcode || 'N/A'}</code>`,
                r.category_name,
                `<span style="font-weight:700;color:#15803d;">${parseFloat(r.shelf_quantity).toFixed(1)}</span>`,
                `<span style="font-weight:700;color:#0284c7;">${parseFloat(r.backroom_quantity).toFixed(1)}</span>`,
                `<strong>${parseFloat(r.total_quantity).toFixed(1)} ${r.uom}</strong>`,
                `$${parseFloat(r.total_cost_value).toFixed(2)}`,
                `<span class="badge-tag ${r.stock_status === 'OUT_OF_STOCK' || r.stock_status === 'CRITICAL_LOW' ? 'critical' : (r.stock_status === 'REORDER_POINT' ? 'warning' : 'success')}">${r.stock_status}</span>`
            ],
            extractCsvRow: (r) => [
                r.product_name, r.sku, r.barcode, r.category_name, r.uom,
                r.shelf_quantity, r.backroom_quantity, r.total_quantity,
                parseFloat(r.cost_price).toFixed(2), parseFloat(r.selling_price).toFixed(2),
                parseFloat(r.total_cost_value).toFixed(2), r.stock_status
            ],
            calculateKpis: (data) => {
                const totalShelf = data.reduce((s, r) => s + parseFloat(r.shelf_quantity || 0), 0);
                const totalBackroom = data.reduce((s, r) => s + parseFloat(r.backroom_quantity || 0), 0);
                const totalValue = data.reduce((s, r) => s + parseFloat(r.total_cost_value || 0), 0);
                const outOfStock = data.filter(r => r.stock_status === 'OUT_OF_STOCK' || r.stock_status === 'CRITICAL_LOW').length;
                return [
                    { label: 'Total Catalog SKUs', val: data.length },
                    { label: 'On Sales Shelf', val: totalShelf.toFixed(1) + ' Units', color: '#15803d' },
                    { label: 'In Cold/Backroom', val: totalBackroom.toFixed(1) + ' Units', color: '#0284c7' },
                    { label: 'Stockout / Critical', val: outOfStock + ' Items', color: outOfStock > 0 ? '#dc2626' : '#15803d' }
                ];
            }
        },

        perishables: {
            title: 'Perishables & Expiry Risk Tracker (FEFO)',
            apiAction: 'perishables',
            headers: ['Batch #', 'Product', 'Expiry Date', 'Days Left', 'Shelf', 'Backroom', 'Total Qty', 'Cost at Risk', 'Risk Tier', 'Promo %'],
            csvHeaders: ['Batch Number', 'Product Name', 'SKU', 'Category', 'Expiry Date', 'Days to Expiry', 'Shelf Qty', 'Backroom Qty', 'Total Quantity', 'Unit Cost ($)', 'At Risk Cost ($)', 'Risk Tier', 'Markdown %'],
            extractRow: (r) => [
                `<code>${r.batch_number}</code>`,
                `<strong>${r.product_name}</strong><br><small class="text-muted">${r.sku}</small>`,
                r.expiry_date,
                `<strong>${r.days_to_expiry} days</strong>`,
                r.shelf_qty,
                r.backroom_qty,
                `<strong>${parseFloat(r.total_qty).toFixed(1)} ${r.uom}</strong>`,
                `$${parseFloat(r.at_risk_cost_value).toFixed(2)}`,
                `<span class="badge-tag ${r.risk_tier === 'EXPIRED' || r.risk_tier === 'CRITICAL' ? 'critical' : (r.risk_tier === 'WARNING' ? 'warning' : 'success')}">${r.risk_tier}</span>`,
                parseFloat(r.active_markdown_pct) > 0 ? `<span class="badge-tag warning">-${r.active_markdown_pct}%</span>` : 'None'
            ],
            extractCsvRow: (r) => [
                r.batch_number, r.product_name, r.sku, r.category_name, r.expiry_date,
                r.days_to_expiry, r.shelf_qty, r.backroom_qty, r.total_qty,
                parseFloat(r.unit_cost).toFixed(2), parseFloat(r.at_risk_cost_value).toFixed(2),
                r.risk_tier, r.active_markdown_pct
            ],
            calculateKpis: (data) => {
                const expired = data.filter(r => r.risk_tier === 'EXPIRED').length;
                const critical = data.filter(r => r.risk_tier === 'CRITICAL').length;
                const warning = data.filter(r => r.risk_tier === 'WARNING').length;
                const totalCostAtRisk = data.reduce((s, r) => s + parseFloat(r.at_risk_cost_value || 0), 0);
                return [
                    { label: 'Tracked Perishable Batches', val: data.length },
                    { label: 'Expired / Past Date', val: expired + ' Batches', color: '#dc2626' },
                    { label: 'Critical (≤ 2 Days)', val: critical + ' Batches', color: '#d97706' },
                    { label: 'Total Value at Risk', val: '$' + totalCostAtRisk.toFixed(2), color: '#b91c1c' }
                ];
            }
        },

        wastage: {
            title: 'Spoilage & Wastage Write-Off Audit Report',
            apiAction: 'wastage',
            headers: ['Date & Time', 'Product / SKU', 'Batch #', 'Quarantine Loc', 'Qty Wasted', 'Cost Loss ($)', 'Reason Code', 'Logged By', 'Branch'],
            csvHeaders: ['Logged Timestamp', 'Product Name', 'SKU', 'Category', 'Batch Number', 'Location Type', 'Quantity Wasted', 'Cost Loss ($)', 'Reason Code', 'Logged By Staff', 'Branch Name', 'Inspector Notes'],
            extractRow: (r) => [
                r.logged_at ? r.logged_at.slice(0, 16) : 'N/A',
                `<strong>${r.product_name}</strong><br><small class="text-muted">${r.sku}</small>`,
                `<code>${r.batch_number}</code>`,
                r.location_type,
                `<strong>${parseFloat(r.quantity).toFixed(1)}</strong>`,
                `<strong style="color:#dc2626;">-$${parseFloat(r.cost_loss).toFixed(2)}</strong>`,
                `<span class="badge-tag critical">${r.reason_code}</span>`,
                r.logged_by_user,
                r.branch_name
            ],
            extractCsvRow: (r) => [
                r.logged_at, r.product_name, r.sku, r.category_name, r.batch_number,
                r.location_type, r.quantity, parseFloat(r.cost_loss).toFixed(2),
                r.reason_code, r.logged_by_user, r.branch_name, r.notes || ''
            ],
            calculateKpis: (data) => {
                const totalLoss = data.reduce((s, r) => s + parseFloat(r.cost_loss || 0), 0);
                const totalUnits = data.reduce((s, r) => s + parseFloat(r.quantity || 0), 0);
                return [
                    { label: 'Wastage Incidents', val: data.length },
                    { label: 'Total Disposed Units', val: totalUnits.toFixed(1) + ' Units' },
                    { label: 'Total Spoilage Loss ($)', val: '-$' + totalLoss.toFixed(2), color: '#dc2626' }
                ];
            }
        },

        forecast: {
            title: 'Demand Forecasting & DOI Runout Predictor',
            apiAction: 'forecasting',
            headers: ['Product / SKU', 'Category', 'Daily Burn Rate', 'Current Stock', 'Days of Inventory (DOI)', 'Projected Stockout Date', 'Stockout Risk'],
            csvHeaders: ['Product Name', 'SKU', 'Category', 'Current Stock', '30-Day Sold Units', 'Daily Burn Rate (units/day)', 'Days of Inventory (DOI)', 'Projected Runout Date', 'Stockout Risk Status'],
            extractRow: (r) => [
                `<strong>${r.name}</strong><br><small class="text-muted">${r.sku}</small>`,
                r.category_name,
                `${r.daily_burn_rate} units/day`,
                r.current_stock,
                `<strong>${r.days_of_inventory} days</strong>`,
                r.projected_runout_date,
                `<span class="badge-tag ${r.stockout_risk.includes('CRITICAL') ? 'critical' : (r.stockout_risk.includes('WARNING') ? 'warning' : 'success')}">${r.stockout_risk}</span>`
            ],
            extractCsvRow: (r) => [
                r.name, r.sku, r.category_name, r.current_stock, r.units_sold_30d,
                r.daily_burn_rate, r.days_of_inventory, r.projected_runout_date, r.stockout_risk
            ],
            calculateKpis: (data) => {
                const critical = data.filter(r => r.stockout_risk.includes('CRITICAL')).length;
                const warning = data.filter(r => r.stockout_risk.includes('WARNING')).length;
                const healthy = data.filter(r => r.stockout_risk.includes('HEALTHY')).length;
                return [
                    { label: 'Forecasted Products', val: data.length },
                    { label: 'Critical (≤ 3 Days Left)', val: critical + ' SKUs', color: '#dc2626' },
                    { label: 'Reorder Warning (≤ 7 Days)', val: warning + ' SKUs', color: '#d97706' },
                    { label: 'Healthy Buffer', val: healthy + ' SKUs', color: '#15803d' }
                ];
            }
        },

        movers: {
            title: 'Fast & Slow Moving Products Report',
            apiAction: 'movers',
            headers: ['Product / SKU', 'Category', 'Units Sold', 'Revenue Generated', 'Frequency', 'Current Stock Level', 'Velocity Status'],
            csvHeaders: ['Product Name', 'SKU', 'Category', 'Units Sold', 'Revenue Generated ($)', 'Transaction Frequency', 'Current Stock'],
            extractRow: (r) => [
                `<strong>${r.name}</strong><br><small class="text-muted">${r.sku}</small>`,
                r.category_name,
                `<strong>${r.units_sold}</strong>`,
                `$${parseFloat(r.revenue_generated).toFixed(2)}`,
                `${r.transaction_frequency} transactions`,
                r.current_stock,
                `<span class="badge-tag ${parseInt(r.units_sold) > 10 ? 'success' : (parseInt(r.units_sold) > 0 ? 'info' : 'warning')}">${parseInt(r.units_sold) > 10 ? '⚡ FAST MOVER' : (parseInt(r.units_sold) > 0 ? 'STEADY' : '🐢 SLOW / DORMANT')}</span>`
            ],
            extractCsvRow: (r) => [
                r.name, r.sku, r.category_name, r.units_sold,
                parseFloat(r.revenue_generated).toFixed(2), r.transaction_frequency, r.current_stock
            ],
            calculateKpis: (data) => {
                const totalSold = data.reduce((s, r) => s + parseInt(r.units_sold || 0), 0);
                const totalRev = data.reduce((s, r) => s + parseFloat(r.revenue_generated || 0), 0);
                return [
                    { label: 'Products Analyzed', val: data.length },
                    { label: 'Total Units Sold', val: totalSold.toLocaleString() + ' Units' },
                    { label: 'Total Revenue Generated', val: '$' + totalRev.toFixed(2), color: '#15803d' }
                ];
            }
        },

        margins: {
            title: 'Gross Margin & Category Profitability Report',
            apiAction: 'margins',
            headers: ['Category', 'Product / SKU', 'Units Sold', 'Total Revenue', 'Cost of Goods (COGS)', 'Gross Profit ($)', 'Margin %'],
            csvHeaders: ['Category', 'Product Name', 'SKU', 'Units Sold', 'Total Revenue ($)', 'Total COGS ($)', 'Gross Profit ($)', 'Gross Margin (%)'],
            extractRow: (r) => [
                `<strong>${r.category_name}</strong>`,
                `<strong>${r.product_name}</strong><br><small class="text-muted">${r.sku}</small>`,
                r.units_sold,
                `$${parseFloat(r.total_revenue).toFixed(2)}`,
                `$${parseFloat(r.total_cogs).toFixed(2)}`,
                `<strong style="color:#15803d;">+$${parseFloat(r.gross_profit).toFixed(2)}</strong>`,
                `<span class="badge-tag ${parseFloat(r.gross_margin_percentage) >= 30 ? 'success' : 'warning'}">${parseFloat(r.gross_margin_percentage).toFixed(1)}%</span>`
            ],
            extractCsvRow: (r) => [
                r.category_name, r.product_name, r.sku, r.units_sold,
                parseFloat(r.total_revenue).toFixed(2), parseFloat(r.total_cogs).toFixed(2),
                parseFloat(r.gross_profit).toFixed(2), r.gross_margin_percentage
            ],
            calculateKpis: (data) => {
                const totalRev = data.reduce((s, r) => s + parseFloat(r.total_revenue || 0), 0);
                const totalCogs = data.reduce((s, r) => s + parseFloat(r.total_cogs || 0), 0);
                const totalProfit = totalRev - totalCogs;
                const overallMargin = totalRev > 0 ? ((totalProfit / totalRev) * 100).toFixed(1) : '0.0';
                return [
                    { label: 'Total Revenue', val: '$' + totalRev.toFixed(2) },
                    { label: 'Total COGS', val: '$' + totalCogs.toFixed(2) },
                    { label: 'Gross Profit', val: '+$' + totalProfit.toFixed(2), color: '#15803d' },
                    { label: 'Overall Gross Margin', val: overallMargin + '%', color: '#16a34a' }
                ];
            }
        },

        sales_reconciliation: {
            title: 'Daily Sales & Cashier Tender Reconciliation',
            apiAction: 'sales_reconciliation',
            headers: ['Receipt #', 'Sale Time', 'Cashier', 'Payment Tender', 'Subtotal', 'Tax (VAT)', 'Total Amount', 'Status'],
            csvHeaders: ['Receipt Number', 'Sale Time', 'Cashier Name', 'Branch', 'Payment Method', 'Subtotal ($)', 'Discount ($)', 'Tax Amount ($)', 'Total Amount ($)', 'Status', 'Line Items Count', 'Total Units Sold'],
            extractRow: (r) => [
                `<code>${r.receipt_number}</code>`,
                r.sale_time ? r.sale_time.slice(0, 16) : 'N/A',
                r.cashier_name,
                `<span class="badge-tag info">${r.payment_method}</span>`,
                `$${parseFloat(r.subtotal).toFixed(2)}`,
                `$${parseFloat(r.tax_amount).toFixed(2)}`,
                `<strong>$${parseFloat(r.total_amount).toFixed(2)}</strong>`,
                `<span class="badge-tag success">${r.status}</span>`
            ],
            extractCsvRow: (r) => [
                r.receipt_number, r.sale_time, r.cashier_name, r.branch_name, r.payment_method,
                parseFloat(r.subtotal).toFixed(2), parseFloat(r.discount_amount).toFixed(2),
                parseFloat(r.tax_amount).toFixed(2), parseFloat(r.total_amount).toFixed(2),
                r.status, r.line_items_count, r.total_units_sold
            ],
            calculateKpis: (data) => {
                const totalRev = data.reduce((s, r) => s + parseFloat(r.total_amount || 0), 0);
                const totalTax = data.reduce((s, r) => s + parseFloat(r.tax_amount || 0), 0);
                return [
                    { label: 'Total Transactions', val: data.length },
                    { label: 'Total Sales Revenue', val: '$' + totalRev.toFixed(2), color: '#15803d' },
                    { label: 'VAT Collected', val: '$' + totalTax.toFixed(2), color: '#0284c7' }
                ];
            }
        },

        stocktake_variance: {
            title: 'Stocktake Audit & Variance Reconciliation Report',
            apiAction: 'stocktake_variance',
            headers: ['Count #', 'Type', 'Product / SKU', 'Location', 'System Qty', 'Physical Count', 'Variance Units', 'Cost Variance ($)', 'Reason Code'],
            csvHeaders: ['Count Number', 'Audit Type', 'Audit Status', 'Date Started', 'Branch', 'Product Name', 'SKU', 'Batch Number', 'Location Type', 'System Qty', 'Counted Qty', 'Variance Qty', 'Unit Cost ($)', 'Variance Cost ($)', 'Reason Code'],
            extractRow: (r) => [
                `<code>${r.count_number}</code>`,
                r.count_type,
                `<strong>${r.product_name}</strong><br><small class="text-muted">${r.sku}</small>`,
                r.location_type,
                r.system_quantity,
                `<strong>${r.counted_quantity}</strong>`,
                `<strong style="color:${parseFloat(r.variance_quantity) < 0 ? '#dc2626' : (parseFloat(r.variance_quantity) > 0 ? '#15803d' : '#475569')}">${parseFloat(r.variance_quantity) > 0 ? '+' : ''}${parseFloat(r.variance_quantity).toFixed(1)}</strong>`,
                `<strong style="color:${parseFloat(r.variance_cost) < 0 ? '#dc2626' : (parseFloat(r.variance_cost) > 0 ? '#15803d' : '#475569')}">${parseFloat(r.variance_cost) > 0 ? '+' : ''}$${parseFloat(r.variance_cost).toFixed(2)}</strong>`,
                `<span class="badge-tag ${parseFloat(r.variance_quantity) === 0 ? 'success' : 'warning'}">${r.reason_code}</span>`
            ],
            extractCsvRow: (r) => [
                r.count_number, r.count_type, r.audit_status, r.started_at, r.branch_name,
                r.product_name, r.sku, r.batch_number, r.location_type,
                r.system_quantity, r.counted_quantity, r.variance_quantity,
                parseFloat(r.unit_cost).toFixed(2), parseFloat(r.variance_cost).toFixed(2),
                r.reason_code
            ],
            calculateKpis: (data) => {
                const totalVarianceCost = data.reduce((s, r) => s + parseFloat(r.variance_cost || 0), 0);
                const varianceLines = data.filter(r => parseFloat(r.variance_quantity || 0) !== 0).length;
                return [
                    { label: 'Audited Lines', val: data.length },
                    { label: 'Variance Discrepancies', val: varianceLines + ' Lines', color: varianceLines > 0 ? '#d97706' : '#15803d' },
                    { label: 'Net Discrepancy Cost', val: (totalVarianceCost >= 0 ? '+$' : '-$') + Math.abs(totalVarianceCost).toFixed(2), color: totalVarianceCost < 0 ? '#dc2626' : '#15803d' }
                ];
            }
        }
    },

    init() {
        const select = document.getElementById('report-type-select');
        if (select) {
            this.currentType = select.value || 'valuation';
        }
        this.loadCurrentReport();
    },

    onReportTypeChange(type) {
        this.currentType = type;
        const searchInput = document.getElementById('report-search-input');
        if (searchInput) searchInput.value = '';
        this.loadCurrentReport();
    },

    async loadCurrentReport() {
        const type = this.currentType;
        const cfg = this.configs[type];
        if (!cfg) return;

        const branchSelect = document.getElementById('report-branch-select');
        const periodSelect = document.getElementById('report-period-select');
        const tableBody = document.getElementById('report-table-body');
        const tableHead = document.getElementById('report-table-head');
        const kpiStrip = document.getElementById('report-kpi-strip');
        const rowCount = document.getElementById('report-row-count');

        const branchVal = branchSelect ? branchSelect.value : 'current';
        const branchParam = branchVal === 'all' ? 'all' : (window.TC_App ? window.TC_App.currentBranchId : 1);
        const days = periodSelect ? periodSelect.value : 30;

        if (tableBody) {
            tableBody.innerHTML = `<tr><td colspan="${cfg.headers.length}" style="text-align:center;padding:36px;color:var(--text-muted);">
                <div style="font-size:24px;margin-bottom:8px;">⏳</div>
                <strong>Loading ${cfg.title}...</strong>
            </td></tr>`;
        }

        try {
            const res = await fetch(`api/reports.php?action=${cfg.apiAction}&branch_id=${branchParam}&days=${days}`);
            const json = await res.json();

            if (!json.success) {
                throw new Error(json.error || 'Failed to fetch report');
            }

            let rawData = json.data;
            if (type === 'movers' && rawData.all) {
                rawData = rawData.all;
            }

            this.currentData = Array.isArray(rawData) ? rawData : [];
            this.filteredData = [...this.currentData];

            // Render KPIs
            if (kpiStrip && cfg.calculateKpis) {
                const kpis = cfg.calculateKpis(this.currentData);
                kpiStrip.innerHTML = kpis.map(k => `
                    <div style="flex:1;min-width:180px;background:var(--primary-light);border:1px solid var(--primary-border);border-radius:var(--radius-sm);padding:10px 14px;">
                        <div style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;">${k.label}</div>
                        <div style="font-size:18px;font-weight:800;color:${k.color || 'var(--primary-darker)'};margin-top:2px;">${k.val}</div>
                    </div>
                `).join('');
            }

            // Render Headers
            if (tableHead) {
                tableHead.innerHTML = `<tr>${cfg.headers.map(h => `<th>${h}</th>`).join('')}</tr>`;
            }

            // Render Rows
            this.renderRows(this.filteredData);

            if (rowCount) {
                rowCount.innerText = `${this.currentData.length} records loaded | Scope: ${branchVal === 'all' ? 'All Branches' : 'Current Active Branch'}`;
            }

        } catch (e) {
            if (tableBody) {
                tableBody.innerHTML = `<tr><td colspan="${cfg.headers.length}" style="text-align:center;padding:30px;color:var(--danger);">
                    ⚠️ Failed to load report data: ${e.message}
                </td></tr>`;
            }
        }
    },

    renderRows(data) {
        const cfg = this.configs[this.currentType];
        const tableBody = document.getElementById('report-table-body');
        if (!tableBody || !cfg) return;

        if (data.length === 0) {
            tableBody.innerHTML = `<tr><td colspan="${cfg.headers.length}" style="text-align:center;padding:36px;color:var(--text-muted);">
                No matching report records found for this period and branch.
            </td></tr>`;
            return;
        }

        tableBody.innerHTML = data.map(row => {
            const cells = cfg.extractRow(row);
            return `<tr>${cells.map(c => `<td>${c}</td>`).join('')}</tr>`;
        }).join('');
    },

    filterTable(query) {
        if (!query) {
            this.filteredData = [...this.currentData];
        } else {
            const q = query.toLowerCase();
            this.filteredData = this.currentData.filter(row => {
                return Object.values(row).some(v => String(v).toLowerCase().includes(q));
            });
        }
        this.renderRows(this.filteredData);
        const rowCount = document.getElementById('report-row-count');
        if (rowCount) {
            rowCount.innerText = `Showing ${this.filteredData.length} of ${this.currentData.length} records`;
        }
    },

    // -------------------------------------------------------------
    // EXPORT METHOD 1: CSV DOWNLOAD ENGINE
    // -------------------------------------------------------------
    exportCSV() {
        const cfg = this.configs[this.currentType];
        if (!cfg) return;

        const dataToExport = this.filteredData.length > 0 ? this.filteredData : this.currentData;
        if (dataToExport.length === 0) {
            window.TC_App && window.TC_App.toast('No data available to export.', 'warning');
            return;
        }

        const headers = cfg.csvHeaders || cfg.headers;
        const csvRows = [headers];

        dataToExport.forEach(r => {
            const rowValues = cfg.extractCsvRow ? cfg.extractCsvRow(r) : cfg.extractRow(r).map(v => v.replace(/<[^>]*>/g, '').trim());
            csvRows.push(rowValues);
        });

        // Convert array to CSV formatted string
        const csvContent = "\uFEFF" + csvRows.map(row => {
            return row.map(cell => {
                const str = String(cell === null || cell === undefined ? '' : cell);
                if (str.includes(',') || str.includes('"') || str.includes('\n')) {
                    return `"${str.replace(/"/g, '""')}"`;
                }
                return `"${str}"`;
            }).join(',');
        }).join("\r\n");

        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const branchSelect = document.getElementById('report-branch-select');
        const branchScope = branchSelect && branchSelect.value === 'all' ? 'AllBranches' : 'Branch';
        const dateStr = new Date().toISOString().slice(0, 10);
        const fileName = `TC_Limited_${this.currentType.toUpperCase()}_${branchScope}_${dateStr}.csv`;

        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = fileName;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);

        if (window.TC_App) {
            window.TC_App.toast(`Successfully downloaded: ${fileName}`, 'success');
        }
    },

    // -------------------------------------------------------------
    // EXPORT METHOD 2: EXECUTIVE PDF REPORT ENGINE
    // -------------------------------------------------------------
    exportPDF() {
        const cfg = this.configs[this.currentType];
        const printable = document.getElementById('printable-report');
        if (!cfg || !printable) return;

        const dataToExport = this.filteredData.length > 0 ? this.filteredData : this.currentData;
        if (dataToExport.length === 0) {
            window.TC_App && window.TC_App.toast('No data available to generate PDF.', 'warning');
            return;
        }

        const branchSelect = document.getElementById('report-branch-select');
        const branchScope = branchSelect && branchSelect.value === 'all' ? 'All Branches (Consolidated Audit)' : (document.getElementById('branch-select') ? document.getElementById('branch-select').selectedOptions[0]?.text : 'Central Branch');
        const periodSelect = document.getElementById('report-period-select');
        const periodText = periodSelect ? periodSelect.selectedOptions[0]?.text : 'Last 30 Days';

        const currentUser = (window.TC_App && window.TC_App.currentUser) || { full_name: 'Administrator', role: 'admin' };
        const timestamp = new Date().toLocaleString('en-GB', { dateStyle: 'full', timeStyle: 'medium' });

        // Calculate KPIs for PDF header
        const kpiHtml = cfg.calculateKpis ? cfg.calculateKpis(dataToExport).map(k => `
            <div class="report-print-kpi">
                <div class="kpi-label">${k.label}</div>
                <div class="kpi-val">${k.val}</div>
            </div>
        `).join('') : '';

        // Table Rows
        const rowsHtml = dataToExport.map((row, idx) => {
            const cells = cfg.extractRow(row);
            return `
                <tr>
                    <td class="text-center" style="width:30px;color:#64748b;">${idx + 1}</td>
                    ${cells.map(c => `<td>${c}</td>`).join('')}
                </tr>
            `;
        }).join('');

        printable.innerHTML = `
            <div class="report-print-header">
                <div class="report-print-logo">
                    <h1>TC LIMITED GROCERY STORE</h1>
                    <div class="subtitle">Enterprise Retail & Inventory Management</div>
                </div>
                <div class="report-print-meta">
                    <div><strong>Generated:</strong> ${timestamp}</div>
                    <div><strong>Prepared By:</strong> ${currentUser.full_name} (${currentUser.role.toUpperCase()})</div>
                    <div><strong>Branch:</strong> ${branchScope}</div>
                </div>
            </div>

            <div class="report-print-title-bar">
                <h2>${cfg.title}</h2>
                <div class="scope-info">Scope: <strong>${branchScope}</strong> | Reporting Period: <strong>${periodText}</strong> | Total Items: <strong>${dataToExport.length}</strong></div>
            </div>

            ${kpiHtml ? `<div class="report-print-kpis">${kpiHtml}</div>` : ''}

            <table class="report-print-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width:30px;">#</th>
                        ${cfg.headers.map(h => `<th>${h}</th>`).join('')}
                    </tr>
                </thead>
                <tbody>
                    ${rowsHtml}
                </tbody>
            </table>

            <div class="report-print-signoff">
                <div class="sign-box">
                    <div class="sign-line"></div>
                    <div class="sign-label">Prepared By</div>
                    <div class="sign-sub">${currentUser.full_name}</div>
                </div>
                <div class="sign-box">
                    <div class="sign-line"></div>
                    <div class="sign-label">Store Manager Verification</div>
                    <div class="sign-sub">Signature & Date Stamp</div>
                </div>
                <div class="sign-box">
                    <div class="sign-line"></div>
                    <div class="sign-label">Internal Audit Authorization</div>
                    <div class="sign-sub">TC Limited Compliance</div>
                </div>
            </div>

            <div class="report-print-footer">
                <div>Document ID: TCL-RPT-${Date.now().toString(36).toUpperCase()}</div>
                <div>CONFIDENTIAL - FOR INTERNAL OPERATIONAL USE ONLY</div>
                <div>Page 1 of 1</div>
            </div>
        `;

        // Switch print mode and open print / save as PDF dialog
        document.body.classList.add('printing-report');
        setTimeout(() => {
            window.print();
            setTimeout(() => {
                document.body.classList.remove('printing-report');
            }, 1000);
        }, 200);
    }
};

window.TC_Reports = TC_Reports;
