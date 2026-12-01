/**
 * TC LIMITED - Dedicated Sales & Purchases Report Center
 * Supports Sales Report & Purchases Report with Date Range, Branch Scope, Search, CSV & PDF Export
 */

const SPReports = {
    activeTab: 'sales',
    initialized: false,
    salesData: null,
    purchasesData: null,
    searchQuery: '',

    init() {
        if (!this.initialized) {
            this.applyQuickPeriod('month', false);
            this.initialized = true;
        }
        this.refresh();
    },

    esc(val) {
        return String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    },

    fmtMoney(n) {
        return '$' + parseFloat(n || 0).toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    },

    fmtDateInput(d) {
        const yr = d.getFullYear();
        const mo = String(d.getMonth() + 1).padStart(2, '0');
        const da = String(d.getDate()).padStart(2, '0');
        return `${yr}-${mo}-${da}`;
    },

    applyQuickPeriod(period, shouldRefresh = true) {
        if (!period) return;
        const today = new Date();
        const toDate = new Date(today);
        const fromDate = new Date(today);

        if (period === 'today') {
            // same day
        } else if (period === 'yesterday') {
            fromDate.setDate(today.getDate() - 1);
            toDate.setDate(today.getDate() - 1);
        } else if (period === 'week') {
            fromDate.setDate(today.getDate() - 6);
        } else if (period === 'month') {
            fromDate.setDate(today.getDate() - 29);
        } else if (period === 'quarter') {
            fromDate.setDate(today.getDate() - 89);
        } else if (period === 'year') {
            fromDate.setMonth(0, 1);
        }

        const fromEl = document.getElementById('sp-date-from');
        const toEl = document.getElementById('sp-date-to');
        if (fromEl) fromEl.value = this.fmtDateInput(fromDate);
        if (toEl) toEl.value = this.fmtDateInput(toDate);

        if (shouldRefresh) {
            this.refresh();
        }
    },

    onCustomDateChange() {
        const qp = document.getElementById('sp-quick-period');
        if (qp) qp.value = '';
        this.refresh();
    },

    switchTab(tab) {
        this.activeTab = tab === 'purchases' ? 'purchases' : 'sales';

        const salesBtn = document.getElementById('sp-tab-sales');
        const purchBtn = document.getElementById('sp-tab-purchases');
        const salesPanel = document.getElementById('sp-panel-sales');
        const purchPanel = document.getElementById('sp-panel-purchases');

        if (salesBtn) salesBtn.classList.toggle('sp-tab-active', this.activeTab === 'sales');
        if (purchBtn) purchBtn.classList.toggle('sp-tab-active', this.activeTab === 'purchases');
        if (salesPanel) salesPanel.style.display = this.activeTab === 'sales' ? 'block' : 'none';
        if (purchPanel) purchPanel.style.display = this.activeTab === 'purchases' ? 'block' : 'none';

        this.refresh();
    },

    getQueryParams() {
        const branchMode = document.getElementById('sp-branch-select')?.value || 'current';
        const branchId = branchMode === 'all' ? 'all' : (window.TC_App ? window.TC_App.currentBranchId : 1);
        const dateFrom = document.getElementById('sp-date-from')?.value || '';
        const dateTo = document.getElementById('sp-date-to')?.value || '';

        const params = new URLSearchParams();
        params.set('action', this.activeTab === 'sales' ? 'sales_report' : 'purchases_report');
        params.set('branch_id', branchId);
        if (dateFrom) params.set('date_from', dateFrom);
        if (dateTo) params.set('date_to', dateTo);
        return params.toString();
    },

    async refresh() {
        this.searchQuery = (document.getElementById('sp-search-input')?.value || '').trim().toLowerCase();
        const kpiEl = document.getElementById('sp-kpi-strip');
        if (kpiEl) {
            kpiEl.innerHTML = `<div class="sp-kpi-box"><div class="sp-kpi-label">Status</div><div class="sp-kpi-value" style="font-size:14px;">Loading report...</div></div>`;
        }

        try {
            const res = await fetch(`api/reports.php?${this.getQueryParams()}`);
            const json = await res.json();
            if (!json.success) {
                window.TC_App && window.TC_App.toast(json.error || 'Failed to load report.', 'danger');
                return;
            }

            if (this.activeTab === 'sales') {
                this.salesData = json.data;
                this.renderSales();
            } else {
                this.purchasesData = json.data;
                this.renderPurchases();
            }
        } catch (e) {
            console.error('[SPReports] Error loading report:', e);
            window.TC_App && window.TC_App.toast('Report error: ' + e.message, 'danger');
        }
    },

    filterRows(query) {
        this.searchQuery = (query || '').trim().toLowerCase();
        if (this.activeTab === 'sales' && this.salesData) {
            this.renderSales();
        } else if (this.activeTab === 'purchases' && this.purchasesData) {
            this.renderPurchases();
        }
    },

    matchesQuery(obj) {
        if (!this.searchQuery) return true;
        return Object.values(obj).some(v => String(v ?? '').toLowerCase().includes(this.searchQuery));
    },

    renderKpis(items) {
        const el = document.getElementById('sp-kpi-strip');
        if (!el) return;
        el.innerHTML = items.map(k => `
            <div class="sp-kpi-box">
                <div class="sp-kpi-label">${this.esc(k.label)}</div>
                <div class="sp-kpi-value" style="color:${k.color || 'var(--primary-darker)'}">${this.esc(k.value)}</div>
            </div>
        `).join('');
    },

    // -------------------------------------------------------------
    // RENDER: SALES REPORT
    // -------------------------------------------------------------
    renderSales() {
        const d = this.salesData;
        if (!d) return;

        const s = d.summary || {};
        const rev = parseFloat(s.total_revenue || 0);
        const gp = parseFloat(s.total_gross_profit || 0);
        const txCount = parseInt(s.total_transactions || 0, 10);
        const units = parseFloat(s.total_units_sold || 0);
        const avgTicket = txCount > 0 ? rev / txCount : 0;

        this.renderKpis([
            { label: 'Total Sales Revenue', value: this.fmtMoney(rev), color: '#15803d' },
            { label: 'Completed Receipts', value: txCount.toLocaleString() },
            { label: 'Total Units Sold', value: units.toLocaleString(undefined, { maximumFractionDigits: 2 }) },
            { label: 'Gross Profit', value: this.fmtMoney(gp), color: '#16a34a' },
            { label: 'Avg Ticket Value', value: this.fmtMoney(avgTicket) }
        ]);

        // Products table
        const products = (d.products || []).filter(r => this.matchesQuery(r));
        const countEl = document.getElementById('sp-sales-row-count');
        if (countEl) countEl.innerText = `${products.length} product rows`;

        const prodTbody = document.getElementById('sp-tbody-sales-products');
        if (prodTbody) {
            if (products.length === 0) {
                prodTbody.innerHTML = `<tr><td colspan="9" style="text-align:center;padding:30px;color:var(--text-muted);">No sales records found for the selected filters.</td></tr>`;
            } else {
                prodTbody.innerHTML = products.map((r, i) => `
                    <tr>
                        <td>${i + 1}</td>
                        <td><strong>${this.esc(r.product_name)}</strong><br><small class="text-muted">${this.esc(r.sku)}</small></td>
                        <td>${this.esc(r.category_name)}</td>
                        <td>${parseFloat(r.units_sold || 0).toFixed(1)}</td>
                        <td><strong>${this.fmtMoney(r.revenue)}</strong></td>
                        <td>${this.fmtMoney(r.cost_of_goods)}</td>
                        <td><span class="badge-tag success">${this.fmtMoney(r.gross_profit)}</span></td>
                        <td>${parseFloat(r.margin_pct || 0).toFixed(1)}%</td>
                        <td><span class="badge-tag info">${this.esc(r.payment_method)}</span></td>
                    </tr>
                `).join('');
            }
        }

        // Daily table
        const daily = d.daily || [];
        const dailyTbody = document.getElementById('sp-tbody-sales-daily');
        if (dailyTbody) {
            if (daily.length === 0) {
                dailyTbody.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:24px;color:var(--text-muted);">No daily sales data in period.</td></tr>`;
            } else {
                dailyTbody.innerHTML = daily.map(r => {
                    const txs = parseInt(r.transactions || 0, 10);
                    const rRev = parseFloat(r.revenue || 0);
                    const avg = txs > 0 ? rRev / txs : 0;
                    return `
                        <tr>
                            <td><strong>${this.esc(r.sale_date)}</strong></td>
                            <td>${txs}</td>
                            <td>${parseFloat(r.units_sold || 0).toFixed(1)}</td>
                            <td><strong>${this.fmtMoney(rRev)}</strong></td>
                            <td><span class="badge-tag success">${this.fmtMoney(r.gross_profit)}</span></td>
                            <td>${this.fmtMoney(avg)}</td>
                        </tr>
                    `;
                }).join('');
            }
        }

        // Payment split
        const pay = d.payment_methods || [];
        const payTbody = document.getElementById('sp-tbody-payment-methods');
        if (payTbody) {
            if (pay.length === 0) {
                payTbody.innerHTML = `<tr><td colspan="3" style="text-align:center;padding:24px;color:var(--text-muted);">No payments recorded.</td></tr>`;
            } else {
                payTbody.innerHTML = pay.map(r => `
                    <tr>
                        <td><span class="badge-tag info">${this.esc(r.payment_method)}</span></td>
                        <td>${parseInt(r.transactions || 0, 10)}</td>
                        <td><strong>${this.fmtMoney(r.total)}</strong></td>
                    </tr>
                `).join('');
            }
        }
    },

    // -------------------------------------------------------------
    // RENDER: PURCHASES REPORT
    // -------------------------------------------------------------
    renderPurchases() {
        const d = this.purchasesData;
        if (!d) return;

        const s = d.summary || {};
        const grnsCount = parseInt(s.total_grns || 0, 10);
        const unitsRecv = parseFloat(s.total_units_received || 0);
        const totalVal = parseFloat(s.total_purchase_value || 0);
        const supCount = (d.suppliers || []).length;

        this.renderKpis([
            { label: 'Total Purchase Spend', value: this.fmtMoney(totalVal), color: '#15803d' },
            { label: 'GRN Deliveries', value: grnsCount.toLocaleString() },
            { label: 'Total Units Received', value: unitsRecv.toLocaleString(undefined, { maximumFractionDigits: 2 }) },
            { label: 'Active Suppliers', value: supCount.toLocaleString() }
        ]);

        // GRN list
        const grns = (d.grns || []).filter(r => this.matchesQuery(r));
        const countEl = document.getElementById('sp-purchases-row-count');
        if (countEl) countEl.innerText = `${grns.length} GRN deliveries`;

        const grnTbody = document.getElementById('sp-tbody-grns');
        if (grnTbody) {
            if (grns.length === 0) {
                grnTbody.innerHTML = `<tr><td colspan="12" style="text-align:center;padding:30px;color:var(--text-muted);">No GRN deliveries found for the selected filters.</td></tr>`;
            } else {
                grnTbody.innerHTML = grns.map((r, i) => `
                    <tr>
                        <td>${i + 1}</td>
                        <td><strong>${this.esc(r.grn_number)}</strong></td>
                        <td><code>${this.esc(r.po_number || 'Direct')}</code></td>
                        <td><small>${this.esc(String(r.received_at || '').slice(0, 16))}</small></td>
                        <td><strong>${this.esc(r.supplier_name)}</strong></td>
                        <td>${this.esc(r.invoice_number || '-')}</td>
                        <td>${this.esc(r.branch_name)}</td>
                        <td>${parseInt(r.line_items || 0, 10)}</td>
                        <td>${parseFloat(r.total_qty || 0).toFixed(1)}</td>
                        <td><strong>${this.fmtMoney(r.total_value)}</strong></td>
                        <td><span class="badge-tag success">${this.esc(r.status)}</span></td>
                        <td>${this.esc(r.received_by)}</td>
                    </tr>
                `).join('');
            }
        }

        // Products purchased
        const prods = (d.products || []).filter(r => this.matchesQuery(r));
        const prodTbody = document.getElementById('sp-tbody-products-received');
        if (prodTbody) {
            if (prods.length === 0) {
                prodTbody.innerHTML = `<tr><td colspan="9" style="text-align:center;padding:24px;color:var(--text-muted);">No purchased products in period.</td></tr>`;
            } else {
                prodTbody.innerHTML = prods.map((r, i) => `
                    <tr>
                        <td>${i + 1}</td>
                        <td><strong>${this.esc(r.product_name)}</strong><br><small class="text-muted">${this.esc(r.sku)}</small></td>
                        <td>${this.esc(r.category_name)}</td>
                        <td>${this.esc(r.supplier_name)}</td>
                        <td><strong>${parseFloat(r.total_received || 0).toFixed(1)}</strong></td>
                        <td>${this.fmtMoney(r.min_unit_cost)}</td>
                        <td>${this.fmtMoney(r.max_unit_cost)}</td>
                        <td>${this.fmtMoney(r.avg_unit_cost)}</td>
                        <td><strong style="color:#15803d;">${this.fmtMoney(r.total_cost)}</strong></td>
                    </tr>
                `).join('');
            }
        }

        // Supplier spend
        const suppliers = (d.suppliers || []).filter(r => this.matchesQuery(r));
        const supTbody = document.getElementById('sp-tbody-suppliers');
        if (supTbody) {
            if (suppliers.length === 0) {
                supTbody.innerHTML = `<tr><td colspan="4" style="text-align:center;padding:24px;color:var(--text-muted);">No supplier spend in period.</td></tr>`;
            } else {
                supTbody.innerHTML = suppliers.map(r => `
                    <tr>
                        <td><strong>${this.esc(r.supplier_name)}</strong></td>
                        <td>${parseInt(r.grn_count || 0, 10)}</td>
                        <td>${parseFloat(r.total_units || 0).toFixed(1)}</td>
                        <td><strong style="color:#15803d;">${this.fmtMoney(r.total_spend)}</strong></td>
                    </tr>
                `).join('');
            }
        }
    },

    getBranchScopeLabel() {
        const branchMode = document.getElementById('sp-branch-select')?.value || 'current';
        if (branchMode === 'all') return 'All Branches (Consolidated)';
        const mainSel = document.getElementById('branch-select');
        return mainSel?.selectedOptions[0]?.text || 'Current Branch';
    },

    // -------------------------------------------------------------
    // EXPORT AS CSV (UTF-8 BOM)
    // -------------------------------------------------------------
    exportCSV() {
        const isSales = this.activeTab === 'sales';
        const data = isSales ? this.salesData : this.purchasesData;
        if (!data) {
            window.TC_App && window.TC_App.toast('No report data loaded yet.', 'warning');
            return;
        }

        const csvEscape = (cell) => {
            const str = String(cell ?? '');
            if (str.includes(',') || str.includes('"') || str.includes('\n') || str.includes('\r')) {
                return `"${str.replace(/"/g, '""')}"`;
            }
            return `"${str}"`;
        };

        const rows = [];
        const dateFrom = data.date_from || '';
        const dateTo = data.date_to || '';
        const branchLabel = this.getBranchScopeLabel();

        rows.push([`TC LIMITED - ${isSales ? 'SALES REPORT' : 'PURCHASES REPORT'}`]);
        rows.push(['Branch Scope', branchLabel, 'Period', `${dateFrom} to ${dateTo}`]);
        rows.push([]);

        if (isSales) {
            const products = (data.products || []).filter(r => this.matchesQuery(r));
            const daily = data.daily || [];
            if (products.length === 0 && daily.length === 0) {
                window.TC_App && window.TC_App.toast('No sales records to export.', 'warning');
                return;
            }
            const s = data.summary || {};
            rows.push(['SUMMARY']);
            rows.push(['Total Transactions', 'Total Units Sold', 'Total Revenue ($)', 'Total Discounts ($)', 'Total Tax ($)', 'Total Gross Profit ($)']);
            rows.push([
                s.total_transactions || 0,
                parseFloat(s.total_units_sold || 0).toFixed(2),
                parseFloat(s.total_revenue || 0).toFixed(2),
                parseFloat(s.total_discounts || 0).toFixed(2),
                parseFloat(s.total_tax || 0).toFixed(2),
                parseFloat(s.total_gross_profit || 0).toFixed(2)
            ]);
            rows.push([]);

            rows.push(['SALES BY PRODUCT']);
            rows.push(['SKU', 'Product Name', 'Category', 'Units Sold', 'Revenue ($)', 'COGS ($)', 'Gross Profit ($)', 'Margin (%)', 'Payment Method']);
            products.forEach(r => {
                rows.push([
                    r.sku, r.product_name, r.category_name,
                    parseFloat(r.units_sold || 0).toFixed(2),
                    parseFloat(r.revenue || 0).toFixed(2),
                    parseFloat(r.cost_of_goods || 0).toFixed(2),
                    parseFloat(r.gross_profit || 0).toFixed(2),
                    parseFloat(r.margin_pct || 0).toFixed(2),
                    r.payment_method
                ]);
            });
            rows.push([]);

            rows.push(['DAILY SALES BREAKDOWN']);
            rows.push(['Date', 'Receipts', 'Units Sold', 'Revenue ($)', 'Gross Profit ($)']);
            daily.forEach(r => {
                rows.push([
                    r.sale_date,
                    r.transactions,
                    parseFloat(r.units_sold || 0).toFixed(2),
                    parseFloat(r.revenue || 0).toFixed(2),
                    parseFloat(r.gross_profit || 0).toFixed(2)
                ]);
            });
        } else {
            const grns = (data.grns || []).filter(r => this.matchesQuery(r));
            const prods = (data.products || []).filter(r => this.matchesQuery(r));
            const sups = (data.suppliers || []).filter(r => this.matchesQuery(r));
            if (grns.length === 0 && prods.length === 0) {
                window.TC_App && window.TC_App.toast('No purchase records to export.', 'warning');
                return;
            }
            const s = data.summary || {};
            rows.push(['SUMMARY']);
            rows.push(['Total GRNs', 'Total Units Received', 'Total Purchase Value ($)']);
            rows.push([
                s.total_grns || 0,
                parseFloat(s.total_units_received || 0).toFixed(2),
                parseFloat(s.total_purchase_value || 0).toFixed(2)
            ]);
            rows.push([]);

            rows.push(['GRN DELIVERIES']);
            rows.push(['GRN Number', 'PO Reference', 'Date Received', 'Supplier', 'Invoice #', 'Branch', 'Line Items', 'Total Qty', 'Total Value ($)', 'Status', 'Received By']);
            grns.forEach(r => {
                rows.push([
                    r.grn_number, r.po_number || 'Direct', r.received_at, r.supplier_name,
                    r.invoice_number || '', r.branch_name, r.line_items,
                    parseFloat(r.total_qty || 0).toFixed(2),
                    parseFloat(r.total_value || 0).toFixed(2),
                    r.status, r.received_by
                ]);
            });
            rows.push([]);

            rows.push(['PRODUCTS PURCHASED']);
            rows.push(['SKU', 'Product Name', 'Category', 'Supplier', 'Units Received', 'Min Unit Cost ($)', 'Max Unit Cost ($)', 'Avg Unit Cost ($)', 'Total Cost ($)']);
            prods.forEach(r => {
                rows.push([
                    r.sku, r.product_name, r.category_name, r.supplier_name,
                    parseFloat(r.total_received || 0).toFixed(2),
                    parseFloat(r.min_unit_cost || 0).toFixed(2),
                    parseFloat(r.max_unit_cost || 0).toFixed(2),
                    parseFloat(r.avg_unit_cost || 0).toFixed(2),
                    parseFloat(r.total_cost || 0).toFixed(2)
                ]);
            });
            rows.push([]);

            rows.push(['SPEND BY SUPPLIER']);
            rows.push(['Supplier', 'GRN Count', 'Total Units', 'Total Spend ($)']);
            sups.forEach(r => {
                rows.push([
                    r.supplier_name, r.grn_count,
                    parseFloat(r.total_units || 0).toFixed(2),
                    parseFloat(r.total_spend || 0).toFixed(2)
                ]);
            });
        }

        const csvString = '\uFEFF' + rows.map(row => row.map(csvEscape).join(',')).join('\r\n');
        const blob = new Blob([csvString], { type: 'text/csv;charset=utf-8;' });
        const fileName = `TC_Limited_${isSales ? 'SALES' : 'PURCHASES'}_${dateFrom}_to_${dateTo}.csv`;

        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = fileName;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(link.href);

        window.TC_App && window.TC_App.toast(`Downloaded CSV: ${fileName}`, 'success');
    },

    // -------------------------------------------------------------
    // EXPORT AS PDF (A4 Executive Print Layout via #printable-report)
    // -------------------------------------------------------------
    exportPDF() {
        const printable = document.getElementById('printable-report');
        const isSales = this.activeTab === 'sales';
        const data = isSales ? this.salesData : this.purchasesData;
        if (!printable || !data) {
            window.TC_App && window.TC_App.toast('No report data available for PDF.', 'warning');
            return;
        }

        const branchScope = this.getBranchScopeLabel();
        const periodText = `${data.date_from || ''} to ${data.date_to || ''}`;
        const currentUser = (window.TC_App && window.TC_App.currentUser) || { full_name: 'Administrator', role: 'admin' };
        const timestamp = new Date().toLocaleString('en-GB', { dateStyle: 'full', timeStyle: 'medium' });

        let kpisHtml = '';
        let bodyTablesHtml = '';
        let totalRows = 0;

        if (isSales) {
            const s = data.summary || {};
            const products = (data.products || []).filter(r => this.matchesQuery(r));
            const daily = data.daily || [];
            totalRows = products.length;
            if (products.length === 0 && daily.length === 0) {
                window.TC_App && window.TC_App.toast('No sales records to export as PDF.', 'warning');
                return;
            }

            const kpis = [
                { label: 'Total Sales Revenue', val: this.fmtMoney(s.total_revenue) },
                { label: 'Completed Receipts', val: parseInt(s.total_transactions || 0, 10) },
                { label: 'Units Sold', val: parseFloat(s.total_units_sold || 0).toFixed(1) },
                { label: 'Gross Profit', val: this.fmtMoney(s.total_gross_profit) }
            ];
            kpisHtml = kpis.map(k => `
                <div class="report-print-kpi">
                    <div class="kpi-label">${this.esc(k.label)}</div>
                    <div class="kpi-val">${this.esc(k.val)}</div>
                </div>
            `).join('');

            const prodRows = products.map((r, i) => `
                <tr>
                    <td class="text-center">${i + 1}</td>
                    <td><strong>${this.esc(r.product_name)}</strong><br><small>${this.esc(r.sku)}</small></td>
                    <td>${this.esc(r.category_name)}</td>
                    <td class="text-right">${parseFloat(r.units_sold || 0).toFixed(1)}</td>
                    <td class="text-right"><strong>${this.fmtMoney(r.revenue)}</strong></td>
                    <td class="text-right">${this.fmtMoney(r.cost_of_goods)}</td>
                    <td class="text-right">${this.fmtMoney(r.gross_profit)}</td>
                    <td class="text-right">${parseFloat(r.margin_pct || 0).toFixed(1)}%</td>
                    <td>${this.esc(r.payment_method)}</td>
                </tr>
            `).join('');

            const dailyRows = daily.map(r => `
                <tr>
                    <td>${this.esc(r.sale_date)}</td>
                    <td class="text-right">${parseInt(r.transactions || 0, 10)}</td>
                    <td class="text-right">${parseFloat(r.units_sold || 0).toFixed(1)}</td>
                    <td class="text-right"><strong>${this.fmtMoney(r.revenue)}</strong></td>
                    <td class="text-right">${this.fmtMoney(r.gross_profit)}</td>
                </tr>
            `).join('');

            bodyTablesHtml = `
                <h3 style="margin:10px 0 6px;font-size:10.5pt;color:#14532d;">Sales by Product</h3>
                <table class="report-print-table">
                    <thead>
                        <tr>
                            <th class="text-center">#</th><th>Product / SKU</th><th>Category</th>
                            <th class="text-right">Units</th><th class="text-right">Revenue</th>
                            <th class="text-right">COGS</th><th class="text-right">Gross Profit</th>
                            <th class="text-right">Margin %</th><th>Payment</th>
                        </tr>
                    </thead>
                    <tbody>${prodRows || '<tr><td colspan="9" class="text-center">No product rows</td></tr>'}</tbody>
                </table>

                <h3 style="margin:14px 0 6px;font-size:10.5pt;color:#14532d;">Daily Sales Breakdown</h3>
                <table class="report-print-table">
                    <thead>
                        <tr>
                            <th>Date</th><th class="text-right">Receipts</th><th class="text-right">Units Sold</th>
                            <th class="text-right">Revenue</th><th class="text-right">Gross Profit</th>
                        </tr>
                    </thead>
                    <tbody>${dailyRows || '<tr><td colspan="5" class="text-center">No daily rows</td></tr>'}</tbody>
                </table>
            `;
        } else {
            const s = data.summary || {};
            const grns = (data.grns || []).filter(r => this.matchesQuery(r));
            const prods = (data.products || []).filter(r => this.matchesQuery(r));
            totalRows = grns.length;
            if (grns.length === 0 && prods.length === 0) {
                window.TC_App && window.TC_App.toast('No purchase records to export as PDF.', 'warning');
                return;
            }

            const kpis = [
                { label: 'Total Purchase Spend', val: this.fmtMoney(s.total_purchase_value) },
                { label: 'GRN Deliveries', val: parseInt(s.total_grns || 0, 10) },
                { label: 'Units Received', val: parseFloat(s.total_units_received || 0).toFixed(1) },
                { label: 'Suppliers', val: (data.suppliers || []).length }
            ];
            kpisHtml = kpis.map(k => `
                <div class="report-print-kpi">
                    <div class="kpi-label">${this.esc(k.label)}</div>
                    <div class="kpi-val">${this.esc(k.val)}</div>
                </div>
            `).join('');

            const grnRows = grns.map((r, i) => `
                <tr>
                    <td class="text-center">${i + 1}</td>
                    <td><strong>${this.esc(r.grn_number)}</strong></td>
                    <td>${this.esc(r.po_number || 'Direct')}</td>
                    <td>${this.esc(String(r.received_at || '').slice(0, 10))}</td>
                    <td>${this.esc(r.supplier_name)}</td>
                    <td>${this.esc(r.invoice_number || '-')}</td>
                    <td class="text-right">${parseFloat(r.total_qty || 0).toFixed(1)}</td>
                    <td class="text-right"><strong>${this.fmtMoney(r.total_value)}</strong></td>
                    <td>${this.esc(r.received_by)}</td>
                </tr>
            `).join('');

            const prodRows = prods.map((r, i) => `
                <tr>
                    <td class="text-center">${i + 1}</td>
                    <td><strong>${this.esc(r.product_name)}</strong><br><small>${this.esc(r.sku)}</small></td>
                    <td>${this.esc(r.category_name)}</td>
                    <td>${this.esc(r.supplier_name)}</td>
                    <td class="text-right">${parseFloat(r.total_received || 0).toFixed(1)}</td>
                    <td class="text-right">${this.fmtMoney(r.avg_unit_cost)}</td>
                    <td class="text-right"><strong>${this.fmtMoney(r.total_cost)}</strong></td>
                </tr>
            `).join('');

            bodyTablesHtml = `
                <h3 style="margin:10px 0 6px;font-size:10.5pt;color:#14532d;">Goods Received Deliveries (GRN)</h3>
                <table class="report-print-table">
                    <thead>
                        <tr>
                            <th class="text-center">#</th><th>GRN #</th><th>PO Ref</th><th>Date</th>
                            <th>Supplier</th><th>Invoice #</th><th class="text-right">Total Qty</th>
                            <th class="text-right">Total Value</th><th>Received By</th>
                        </tr>
                    </thead>
                    <tbody>${grnRows || '<tr><td colspan="9" class="text-center">No GRN deliveries</td></tr>'}</tbody>
                </table>

                <h3 style="margin:14px 0 6px;font-size:10.5pt;color:#14532d;">Products Purchased</h3>
                <table class="report-print-table">
                    <thead>
                        <tr>
                            <th class="text-center">#</th><th>Product / SKU</th><th>Category</th><th>Supplier</th>
                            <th class="text-right">Units Recv</th><th class="text-right">Avg Cost</th><th class="text-right">Total Cost</th>
                        </tr>
                    </thead>
                    <tbody>${prodRows || '<tr><td colspan="7" class="text-center">No purchased products</td></tr>'}</tbody>
                </table>
            `;
        }

        printable.innerHTML = `
            <div class="report-print-header">
                <div class="report-print-logo">
                    <h1>TC LIMITED GROCERY STORE</h1>
                    <div class="subtitle">Enterprise Retail &amp; Inventory Management</div>
                </div>
                <div class="report-print-meta">
                    <div><strong>Generated:</strong> ${this.esc(timestamp)}</div>
                    <div><strong>Prepared By:</strong> ${this.esc(currentUser.full_name)} (${this.esc((currentUser.role || '').toUpperCase())})</div>
                    <div><strong>Branch:</strong> ${this.esc(branchScope)}</div>
                </div>
            </div>

            <div class="report-print-title-bar">
                <h2>${isSales ? 'Sales Performance & Revenue Report' : 'Purchases & Goods Received (GRN) Report'}</h2>
                <div class="scope-info">Scope: <strong>${this.esc(branchScope)}</strong> | Reporting Period: <strong>${this.esc(periodText)}</strong> | Records: <strong>${totalRows}</strong></div>
            </div>

            <div class="report-print-kpis">${kpisHtml}</div>
            ${bodyTablesHtml}

            <div class="report-print-signoff">
                <div class="sign-box">
                    <div class="sign-line"></div>
                    <div class="sign-label">Prepared By</div>
                    <div class="sign-sub">${this.esc(currentUser.full_name)}</div>
                </div>
                <div class="sign-box">
                    <div class="sign-line"></div>
                    <div class="sign-label">Store Manager Verification</div>
                    <div class="sign-sub">Signature &amp; Date Stamp</div>
                </div>
                <div class="sign-box">
                    <div class="sign-line"></div>
                    <div class="sign-label">Finance / Audit Sign-Off</div>
                    <div class="sign-sub">TC Limited Compliance</div>
                </div>
            </div>

            <div class="report-print-footer">
                <div>Document ID: TCL-${isSales ? 'SALES' : 'PURCH'}-${Date.now().toString(36).toUpperCase()}</div>
                <div>CONFIDENTIAL - FOR INTERNAL OPERATIONAL USE ONLY</div>
                <div>Generated via TC Limited Reports</div>
            </div>
        `;

        document.body.classList.add('printing-report');
        setTimeout(() => {
            window.print();
            setTimeout(() => {
                document.body.classList.remove('printing-report');
            }, 1000);
        }, 200);
    }
};

window.SPReports = SPReports;
