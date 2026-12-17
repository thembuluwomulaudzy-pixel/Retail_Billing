// =====================================================================
// TC LIMITED - Main Application Core & View Controller
// =====================================================================

const TC_App = {
    currentView: 'dashboard',
    currentBranchId: 1,
    currentUser: null,
    branches: [],

    async init() {
        console.log('[TC_App] Initializing TC Limited Grocery Inventory System...');
        if (window.lucide) lucide.createIcons();
        await this.checkAuth();
        await this.loadBranches();
        this.bindEvents();
        this.navigateTo(this.currentView);

        // Initialize Firebase Sync
        if (window.FirebaseSync) {
            window.FirebaseSync.init(window.TC_FIREBASE_CONFIG || {});
        }
    },

    async checkAuth() {
        try {
            const res = await fetch('api/auth.php?action=me');
            const json = await res.json();
            if (json.success) {
                this.currentUser = json.data;
                this.currentBranchId = this.currentUser.branch_id || 1;
                this.updateUserUI();
            } else {
                window.location.href = 'login.php';
            }
        } catch (e) {
            console.error('[TC_App] Auth check failed:', e);
        }
    },

    updateUserUI() {
        if (!this.currentUser) return;
        const nameEl = document.getElementById('user-full-name');
        const roleEl = document.getElementById('user-role-badge');
        const avatarEl = document.getElementById('user-avatar');

        if (nameEl) nameEl.innerText = this.currentUser.full_name;
        if (roleEl) roleEl.innerText = this.currentUser.role.toUpperCase();
        if (avatarEl) {
            avatarEl.innerText = this.currentUser.full_name.charAt(0);
        }

        // Apply RBAC UI restrictions
        document.querySelectorAll('[data-role-min]').forEach(el => {
            const minRole = el.getAttribute('data-role-min');
            if (!this.hasMinRole(minRole)) {
                el.style.display = 'none';
            }
        });
    },

    hasMinRole(requiredRole) {
        if (!this.currentUser) return false;
        const roleOrder = { 'cashier': 1, 'storekeeper': 2, 'manager': 3, 'admin': 4 };
        const userLevel = roleOrder[this.currentUser.role] || 1;
        const reqLevel = roleOrder[requiredRole] || 1;
        return userLevel >= reqLevel;
    },

    async loadBranches() {
        try {
            const res = await fetch('api/auth.php?action=branches');
            const json = await res.json();
            if (json.success) {
                this.branches = json.data;
                const select = document.getElementById('branch-select');
                if (select) {
                    select.innerHTML = this.branches.map(b => 
                        `<option value="${b.id}" ${b.id == this.currentBranchId ? 'selected' : ''}>${b.name}</option>`
                    ).join('');
                }
            }
        } catch (e) {
            console.error('[TC_App] Failed to load branches:', e);
        }
    },

    async switchBranch(branchId) {
        try {
            const formData = new FormData();
            formData.append('branch_id', branchId);
            const res = await fetch('api/auth.php?action=switch_branch', { method: 'POST', body: formData });
            const json = await res.json();
            if (json.success) {
                this.currentBranchId = parseInt(branchId);
                this.toast(`Switched branch to ${json.data.branch_name}`, 'info');
                this.refreshCurrentView();
            } else {
                this.toast(json.error, 'danger');
            }
        } catch (e) {
            this.toast('Failed to switch branch: ' + e.message, 'danger');
        }
    },

    bindEvents() {
        // Nav items click
        document.querySelectorAll('.nav-link[data-view]').forEach(link => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                const view = link.getAttribute('data-view');
                this.navigateTo(view);
            });
        });

        // Branch switcher change
        const branchSelect = document.getElementById('branch-select');
        if (branchSelect) {
            branchSelect.addEventListener('change', (e) => this.switchBranch(e.target.value));
        }
    },

    navigateTo(viewName) {
        this.currentView = viewName;

        // Close mobile drawer when navigating
        this.closeMobileMenu();

        // Update nav active classes
        document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
        const activeLink = document.querySelector(`.nav-link[data-view="${viewName}"]`);
        if (activeLink) activeLink.classList.add('active');

        // Hide all views, show requested view
        document.querySelectorAll('.view-panel').forEach(p => p.style.display = 'none');
        const targetView = document.getElementById(`view-${viewName}`);
        if (targetView) {
            targetView.style.display = 'block';
        }

        // Update page title
        const titleEl = document.getElementById('page-title-text');
        if (titleEl) {
            titleEl.innerText = this.getViewTitle(viewName);
        }

        // Load specific view data
        this.loadViewData(viewName);
    },

    getViewTitle(view) {
        const titles = {
            'dashboard': 'Executive Grocery Dashboard',
            'stock': 'Multi-Branch Inventory & Shelf Tracking',
            'pos': 'Cashier POS Terminal',
            'expiry': 'Perishables, FEFO & Suggested Markdowns',
            'purchasing': 'Purchasing & Auto-Replenishment Engine',
            'grn': 'Goods Receiving Notes (GRN)',
            'stocktake': 'Stocktakes, Cycle Counts & Variance Audits',
            'transfers': 'Inter-Branch Stock Transfers',
            'sp-reports': 'Sales & Purchases Report Center',
            'reports': 'Analytics, ABC Classification & Valuation',
            'branches': 'Branch Usage & Records Monitor',
            'audit': 'Stock Movement Audit Trail',
            'users': 'Staff Access & Role Management'
        };
        return titles[view] || 'Inventory Management';
    },

    refreshCurrentView() {
        this.loadViewData(this.currentView);
    },

    loadViewData(view) {
        switch (view) {
            case 'dashboard': this.loadDashboard(); break;
            case 'stock': this.loadStockView(); break;
            case 'pos': if (window.TC_POS) window.TC_POS.init(); break;
            case 'expiry': this.loadExpiryView(); break;
            case 'purchasing': this.loadPurchasingView(); break;
            case 'grn': this.loadGRNView(); break;
            case 'stocktake': this.loadStocktakeView(); break;
            case 'transfers': this.loadTransfersView(); break;
            case 'sp-reports': this.loadSPReportsView(); break;
            case 'reports': this.loadReportsView(); break;
            case 'branches': this.loadBranchesMonitorView(); break;
            case 'audit': this.loadAuditView(); break;
            case 'users': this.loadUsersView(); break;
        }
    },

    // 1. Dashboard
    async loadDashboard() {
        try {
            const res = await fetch(`api/reports.php?action=dashboard&branch_id=${this.currentBranchId}`);
            const json = await res.json();
            if (json.success) {
                const d = json.data;
                document.getElementById('dash-val-cost').innerText = '$' + d.inventory_cost_value.toLocaleString(undefined, {minimumFractionDigits: 2});
                document.getElementById('dash-val-retail').innerText = '$' + d.inventory_retail_value.toLocaleString(undefined, {minimumFractionDigits: 2});
                document.getElementById('dash-low-stock').innerText = d.low_stock_items;
                document.getElementById('dash-expiring').innerText = d.expiring_batches_count;
                document.getElementById('dash-wastage').innerText = '$' + d.monthly_wastage_cost.toFixed(2);
                document.getElementById('dash-today-sales').innerText = '$' + d.today_revenue.toFixed(2);
                document.getElementById('dash-today-trans').innerText = d.today_transactions;

                // Update notification badge on nav
                const expBadge = document.getElementById('badge-expiry-count');
                if (expBadge) {
                    expBadge.innerText = d.expiring_batches_count;
                    expBadge.style.display = d.expiring_batches_count > 0 ? 'inline-block' : 'none';
                }

                // Render Chart
                if (window.TC_Charts && d.category_breakdown) {
                    window.TC_Charts.renderCategoryDonut('chart-categories', d.category_breakdown);
                }
            }
        } catch (e) {
            console.error('[Dashboard] Error loading metrics:', e);
        }
    },

    // 2. Stock Matrix
    async loadStockView() {
        try {
            const res = await fetch(`api/stock.php?action=matrix`);
            const json = await res.json();
            if (json.success) {
                const tbody = document.querySelector('#table-stock-matrix tbody');
                if (!tbody) return;
                tbody.innerHTML = json.data.map(p => {
                    const thumb = p.image_url
                        ? `<img src="${p.image_url}" alt="${p.name.replace(/"/g, '&quot;')}" style="width:38px;height:38px;object-fit:cover;border-radius:6px;border:1px solid var(--border);flex-shrink:0;">`
                        : `<div style="width:38px;height:38px;border-radius:6px;background:var(--primary-light);border:1px solid var(--primary-border);color:var(--primary-dark);display:flex;align-items:center;justify-content:center;flex-shrink:0;"><i data-lucide="package"></i></div>`;
                    return `
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                ${thumb}
                                <div>
                                    <strong>${p.name}</strong><br><small class="text-muted">${p.barcode}</small>
                                </div>
                            </div>
                        </td>
                        <td>${p.category_name}</td>
                        <td>
                            <strong>$${parseFloat(p.selling_price || 0).toFixed(2)}</strong>
                            ${this.hasMinRole('manager') ? `<button class="btn btn-secondary btn-sm" style="margin-left:6px;padding:2px 6px;" title="Edit Selling Price" onclick="TC_App.editSellingPrice(${p.product_id}, '${p.name.replace(/'/g, "\\'")}', ${parseFloat(p.selling_price || 0)})"><i data-lucide="pencil"></i></button>` : ''}
                        </td>
                        <td><strong>${p.company_total}</strong> ${p.uom}</td>
                        <td>
                            ${parseFloat(p.company_total) <= parseInt(p.reorder_point) 
                                ? '<span class="badge-tag critical">REORDER</span>' 
                                : '<span class="badge-tag success">HEALTHY</span>'}
                        </td>
                        <td>
                            <button class="btn btn-secondary btn-sm" onclick="TC_App.openBatchesModal(${p.product_id}, '${p.name.replace(/'/g, "\\'")}')">Batches</button>
                            <button class="btn btn-primary btn-sm" onclick="TC_App.openReplenishModal(${p.product_id}, '${p.name.replace(/'/g, "\\'")}')">Replenish Shelf</button>
                            ${this.hasMinRole('manager') ? `<button class="btn btn-accent btn-sm" onclick="TC_App.openAddStockModal(${p.product_id})">+ Add Stock</button>` : ''}
                            ${this.hasMinRole('manager') ? `<button class="btn btn-danger btn-sm" onclick="TC_App.deleteStockProduct(${p.product_id}, '${p.name.replace(/'/g, "\\'")}')"><i data-lucide="trash-2"></i> Delete</button>` : ''}
                        </td>
                    </tr>
                `;
                }).join('');
                if (window.lucide) lucide.createIcons();
            }
        } catch (e) {
            this.toast('Error loading stock matrix: ' + e.message, 'danger');
        }
    },

    // 3. Batches Modal
    async openBatchesModal(productId, productName) {
        document.getElementById('modal-batches-title').innerText = `Batch & Lot Details: ${productName}`;
        const modal = document.getElementById('modal-batches');
        modal.classList.add('active');

        try {
            const res = await fetch(`api/stock.php?action=batches&product_id=${productId}&branch_id=${this.currentBranchId}`);
            const json = await res.json();
            if (json.success) {
                const tbody = document.querySelector('#table-batches tbody');
                tbody.innerHTML = json.data.map(b => {
                    const days = parseInt(b.days_to_expiry);
                    let badge = '<span class="badge-tag success">FRESH</span>';
                    if (days < 0) badge = '<span class="badge-tag expired">EXPIRED</span>';
                    else if (days <= 3) badge = `<span class="badge-tag critical">${days} DAYS LEFT</span>`;
                    else if (days <= 7) badge = `<span class="badge-tag warning">${days} DAYS LEFT</span>`;

                    return `
                        <tr>
                            <td><strong>${b.batch_number}</strong></td>
                            <td>${b.expiry_date} (${badge})</td>
                            <td>$${parseFloat(b.unit_cost).toFixed(2)}</td>
                            <td><span class="badge-tag shelf">${b.shelf_quantity}</span></td>
                            <td><span class="badge-tag backroom">${b.backroom_quantity}</span></td>
                            <td><strong>${b.total_quantity}</strong></td>
                            <td>${b.supplier_name || 'N/A'}</td>
                        </tr>
                    `;
                }).join('');
                if (window.lucide) lucide.createIcons();
            }
        } catch (e) {
            this.toast('Failed to load batches: ' + e.message, 'danger');
        }
    },

    closeBatchesModal() {
        document.getElementById('modal-batches').classList.remove('active');
    },

    // 4. Shelf Replenishment Modal
    async openReplenishModal(productId, productName) {
        document.getElementById('replenish-product-id').value = productId;
        document.getElementById('replenish-product-name').innerText = productName;
        const select = document.getElementById('replenish-batch-select');
        const modal = document.getElementById('modal-replenish');
        modal.classList.add('active');

        try {
            const res = await fetch(`api/stock.php?action=batches&product_id=${productId}&branch_id=${this.currentBranchId}`);
            const json = await res.json();
            if (json.success) {
                select.innerHTML = json.data.map(b => 
                    `<option value="${b.batch_id}">Batch: ${b.batch_number} (Avail in Backroom: ${b.backroom_quantity}) - Exp: ${b.expiry_date}</option>`
                ).join('');
            }
        } catch (e) {
            this.toast('Failed to load batch list: ' + e.message, 'danger');
        }
    },

    // 4b. Manager Add New Stock Modal (Existing Product or New Product + Stock)
    async openAddStockModal(preselectProductId = null, initialTab = 'existing', prefillBarcode = '') {
        if (!this.hasMinRole('manager')) {
            this.toast('Only Managers and Admins can add new stock.', 'warning');
            return;
        }
        const modal = document.getElementById('modal-add-stock');
        if (!modal) return;

        document.getElementById('add-stock-error').style.display = 'none';
        document.getElementById('new-prod-error').style.display = 'none';
        this.clearStockImage('existing');
        this.clearStockImage('new');
        this.switchAddStockTab(initialTab === 'new' ? 'new' : 'existing');
        if (prefillBarcode) {
            const bcEl = document.getElementById('new-prod-barcode');
            if (bcEl) bcEl.value = prefillBarcode;
        }
        modal.classList.add('active');

        // Populate branch dropdowns
        const branchOptions = (this.branches || []).map(b =>
            `<option value="${b.id}" ${parseInt(b.id) === parseInt(this.currentBranchId) ? 'selected' : ''}>${b.name}</option>`
        ).join('');
        const bSel1 = document.getElementById('add-stock-branch');
        const bSel2 = document.getElementById('new-prod-branch');
        if (bSel1 && branchOptions) bSel1.innerHTML = branchOptions;
        if (bSel2 && branchOptions) bSel2.innerHTML = branchOptions;

        // Default expiry date (+30 days)
        const defExp = new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10);
        document.getElementById('add-stock-expiry').value = defExp;
        document.getElementById('new-prod-expiry').value = defExp;

        try {
            const [prodRes, catRes] = await Promise.all([
                fetch(`api/products.php?branch_id=${this.currentBranchId}`),
                fetch('api/products.php?action=categories')
            ]);
            const prodJson = await prodRes.json();
            const catJson = await catRes.json();

            if (prodJson.success) {
                this._addStockProducts = prodJson.data || [];
                const pSel = document.getElementById('add-stock-product');
                if (pSel) {
                    pSel.innerHTML = this._addStockProducts.map(p =>
                        `<option value="${p.id}" data-cost="${p.cost_price}" data-selling="${p.selling_price}" data-image="${(p.image_url || '').replace(/"/g, '&quot;')}">${p.name} - $${parseFloat(p.selling_price || 0).toFixed(2)} (Cur: ${p.total_stock} ${p.uom})</option>`
                    ).join('');
                    if (preselectProductId) {
                        pSel.value = String(preselectProductId);
                    }
                    this.onAddStockProductChange();
                }
            }

            if (catJson.success) {
                const cSel = document.getElementById('new-prod-category');
                if (cSel) {
                    cSel.innerHTML = (catJson.data || []).map(c =>
                        `<option value="${c.id}">${c.name}</option>`
                    ).join('');
                }
            }
        } catch (e) {
            this.toast('Failed to load products/categories: ' + e.message, 'danger');
        }
    },

    scanIntoNewProductBarcode() {
        if (!window.BarcodeScanner) return;
        BarcodeScanner.setHandler((code) => {
            const bcEl = document.getElementById('new-prod-barcode');
            if (bcEl) bcEl.value = code;
            BarcodeScanner.setHandler(null);
            this.toast(`Scanned barcode: ${code}`, 'success');
            const nameEl = document.getElementById('new-prod-name');
            if (nameEl && !nameEl.value.trim()) nameEl.focus();
        });
        BarcodeScanner.openSimModal(true);
    },

    scanIntoAddStock() {
        if (!window.BarcodeScanner) return;
        BarcodeScanner.setHandler(async (code) => {
            BarcodeScanner.setHandler(null);
            await this.handleStockMatrixQrScan(code);
        });
        BarcodeScanner.openSimModal(true);
    },

    async handleStockMatrixQrScan(code) {
        try {
            const res = await fetch(`api/products.php?action=lookup&code=${encodeURIComponent(code)}&branch_id=${this.currentBranchId}`);
            const json = await res.json();
            if (json.success && json.data) {
                const p = json.data;
                await this.openAddStockModal(p.id, 'existing');
                this.toast(`Matched "${p.name}" — enter quantity to add stock.`, 'success');
                const qtyEl = document.getElementById('add-stock-qty');
                if (qtyEl) qtyEl.focus();
            } else {
                await this.openAddStockModal(null, 'new', code);
                this.toast(`New QR/barcode (${code}) — enter product details & initial stock.`, 'info');
                const nameEl = document.getElementById('new-prod-name');
                if (nameEl) nameEl.focus();
            }
        } catch (e) {
            this.toast('QR scan lookup failed: ' + e.message, 'danger');
        }
    },

    async editSellingPrice(productId, productName, currentPrice) {
        if (!this.hasMinRole('manager')) {
            this.toast('Only Managers and Admins can update selling prices.', 'warning');
            return;
        }
        const input = prompt(`Enter new Selling Price ($) for "${productName}":`, parseFloat(currentPrice || 0).toFixed(2));
        if (input === null) return;
        const newPrice = parseFloat(input);
        if (isNaN(newPrice) || newPrice <= 0) {
            this.toast('Please enter a valid selling price greater than 0.', 'warning');
            return;
        }

        try {
            const res = await fetch('api/stock.php?action=update_price', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ product_id: productId, selling_price: newPrice })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.loadStockView();
            } else {
                this.toast(json.error || 'Failed to update price.', 'danger');
            }
        } catch (e) {
            this.toast('Price update error: ' + e.message, 'danger');
        }
    },

    async deleteStockProduct(productId, productName) {
        if (!this.hasMinRole('manager')) {
            this.toast('Only Admins and Managers can delete stock.', 'warning');
            return;
        }
        if (!confirm(`Delete "${productName}" and remove its stock from the Stock Matrix?\n\nHistorical sales and audit logs will be preserved.`)) {
            return;
        }

        try {
            const res = await fetch('api/stock.php?action=delete_stock', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ product_id: productId })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.loadStockView();
            } else {
                this.toast(json.error || 'Failed to delete stock.', 'danger');
            }
        } catch (e) {
            this.toast('Delete stock error: ' + e.message, 'danger');
        }
    },

    closeAddStockModal() {
        const modal = document.getElementById('modal-add-stock');
        if (modal) modal.classList.remove('active');
    },

    switchAddStockTab(tab) {
        const isExisting = tab !== 'new';
        document.getElementById('tab-add-existing-stock')?.classList.toggle('sp-tab-active', isExisting);
        document.getElementById('tab-add-new-product')?.classList.toggle('sp-tab-active', !isExisting);
        const f1 = document.getElementById('form-add-existing-stock');
        const f2 = document.getElementById('form-add-new-product');
        if (f1) f1.style.display = isExisting ? 'block' : 'none';
        if (f2) f2.style.display = isExisting ? 'none' : 'block';
    },

    onAddStockProductChange() {
        const pSel = document.getElementById('add-stock-product');
        const costInput = document.getElementById('add-stock-cost');
        const sellInput = document.getElementById('add-stock-selling-price');
        if (!pSel || !costInput) return;
        const opt = pSel.selectedOptions[0];
        if (opt && opt.dataset.cost) {
            costInput.value = parseFloat(opt.dataset.cost).toFixed(2);
        }
        if (sellInput && opt && opt.dataset.selling) {
            sellInput.value = parseFloat(opt.dataset.selling).toFixed(2);
        }
        const preview = document.getElementById('add-stock-img-preview');
        const hidden = document.getElementById('add-stock-image-data');
        if (preview && hidden && !hidden.value) {
            const existingImg = opt?.dataset?.image || '';
            if (existingImg) {
                preview.src = existingImg;
                preview.style.display = 'block';
            } else {
                preview.src = '';
                preview.style.display = 'none';
            }
        }
    },

    handleStockImageUpload(inputEl, mode) {
        const file = inputEl?.files?.[0];
        if (!file) return;
        if (!file.type.startsWith('image/')) {
            this.toast('Please select a valid image file (PNG, JPG, WEBP).', 'warning');
            inputEl.value = '';
            return;
        }
        const reader = new FileReader();
        reader.onload = (ev) => {
            const img = new Image();
            img.onload = () => {
                const maxDim = 320;
                let w = img.width;
                let h = img.height;
                if (w > maxDim || h > maxDim) {
                    if (w >= h) {
                        h = Math.round((h * maxDim) / w);
                        w = maxDim;
                    } else {
                        w = Math.round((w * maxDim) / h);
                        h = maxDim;
                    }
                }
                const canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, w, h);
                const mime = file.type === 'image/png' ? 'image/png' : 'image/jpeg';
                const dataUrl = canvas.toDataURL(mime, 0.82);

                const previewId = mode === 'new' ? 'new-prod-img-preview' : 'add-stock-img-preview';
                const dataId = mode === 'new' ? 'new-prod-image-data' : 'add-stock-image-data';
                const preview = document.getElementById(previewId);
                const hidden = document.getElementById(dataId);
                if (hidden) hidden.value = dataUrl;
                if (preview) {
                    preview.src = dataUrl;
                    preview.style.display = 'block';
                }
            };
            img.src = ev.target.result;
        };
        reader.readAsDataURL(file);
    },

    clearStockImage(mode) {
        const isNew = mode === 'new';
        const fileEl = document.getElementById(isNew ? 'new-prod-image-file' : 'add-stock-image-file');
        const hiddenEl = document.getElementById(isNew ? 'new-prod-image-data' : 'add-stock-image-data');
        const previewEl = document.getElementById(isNew ? 'new-prod-img-preview' : 'add-stock-img-preview');
        if (fileEl) fileEl.value = '';
        if (hiddenEl) hiddenEl.value = '';
        if (previewEl) {
            previewEl.src = '';
            previewEl.style.display = 'none';
        }
    },

    async submitAddExistingStock() {
        const errEl = document.getElementById('add-stock-error');
        errEl.style.display = 'none';

        const payload = {
            product_id: parseInt(document.getElementById('add-stock-product').value || 0),
            branch_id: parseInt(document.getElementById('add-stock-branch').value || this.currentBranchId),
            location_type: document.getElementById('add-stock-location').value,
            quantity: parseFloat(document.getElementById('add-stock-qty').value || 0),
            unit_cost: document.getElementById('add-stock-cost').value,
            selling_price: document.getElementById('add-stock-selling-price').value,
            batch_number: document.getElementById('add-stock-batch').value.trim(),
            expiry_date: document.getElementById('add-stock-expiry').value,
            notes: document.getElementById('add-stock-notes').value.trim() || 'Manager manual stock addition',
            image_url: document.getElementById('add-stock-image-data').value
        };

        try {
            const res = await fetch('api/stock.php?action=add_stock', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.closeAddStockModal();
                this.loadStockView();
            } else {
                errEl.innerText = json.error || 'Failed to add stock.';
                errEl.style.display = 'block';
            }
        } catch (e) {
            errEl.innerText = 'Network error: ' + e.message;
            errEl.style.display = 'block';
        }
    },

    async submitAddNewProductStock() {
        const errEl = document.getElementById('new-prod-error');
        errEl.style.display = 'none';

        const skuInput = document.getElementById('new-prod-sku');
        const payload = {
            name: document.getElementById('new-prod-name').value.trim(),
            category_id: parseInt(document.getElementById('new-prod-category').value || 0),
            sku: skuInput ? skuInput.value.trim() : '',
            barcode: document.getElementById('new-prod-barcode').value.trim(),
            uom: document.getElementById('new-prod-uom').value,
            cost_price: parseFloat(document.getElementById('new-prod-cost').value || 0),
            selling_price: parseFloat(document.getElementById('new-prod-price').value || 0),
            reorder_point: parseInt(document.getElementById('new-prod-reorder').value || 10),
            quantity: parseFloat(document.getElementById('new-prod-qty').value || 0),
            location_type: document.getElementById('new-prod-location').value,
            branch_id: parseInt(document.getElementById('new-prod-branch').value || this.currentBranchId),
            batch_number: document.getElementById('new-prod-batch').value.trim(),
            expiry_date: document.getElementById('new-prod-expiry').value,
            is_perishable: document.getElementById('new-prod-perishable').checked,
            image_url: document.getElementById('new-prod-image-data').value
        };

        try {
            const res = await fetch('api/stock.php?action=add_new_product_stock', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.closeAddStockModal();
                this.loadStockView();
            } else {
                errEl.innerText = json.error || 'Failed to create product & stock.';
                errEl.style.display = 'block';
            }
        } catch (e) {
            errEl.innerText = 'Network error: ' + e.message;
            errEl.style.display = 'block';
        }
    },

    closeReplenishModal() {
        document.getElementById('modal-replenish').classList.remove('active');
    },

    async submitReplenishment() {
        const pId = document.getElementById('replenish-product-id').value;
        const bId = document.getElementById('replenish-batch-select').value;
        const qty = parseFloat(document.getElementById('replenish-quantity').value || 0);

        if (qty <= 0) {
            this.toast('Please enter a valid positive replenishment quantity.', 'warning');
            return;
        }

        try {
            const res = await fetch('api/stock.php?action=replenish', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    branch_id: this.currentBranchId,
                    product_id: parseInt(pId),
                    batch_id: parseInt(bId),
                    quantity: qty
                })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.closeReplenishModal();
                this.loadStockView();
            } else {
                this.toast(json.error, 'danger');
            }
        } catch (e) {
            this.toast('Replenishment failed: ' + e.message, 'danger');
        }
    },

    // 5. Expiry & Perishables View
    async loadExpiryView() {
        try {
            const res = await fetch(`api/expiry.php?action=alerts&branch_id=${this.currentBranchId}&days=14`);
            const json = await res.json();
            if (json.success) {
                const tbody = document.querySelector('#table-expiry tbody');
                if (!tbody) return;

                tbody.innerHTML = json.data.map(item => {
                    const days = parseInt(item.days_remaining);
                    let badge = '';
                    if (days < 0) badge = '<span class="badge-tag expired">EXPIRED</span>';
                    else if (days <= 2) badge = `<span class="badge-tag critical">${days} DAYS LEFT</span>`;
                    else if (days <= 5) badge = `<span class="badge-tag warning">${days} DAYS LEFT</span>`;
                    else badge = `<span class="badge-tag info">${days} DAYS</span>`;

                    return `
                        <tr>
                            <td><strong>${item.product_name}</strong><br><small class="text-muted">${item.sku}</small></td>
                            <td>${item.batch_number}</td>
                            <td>${item.expiry_date} (${badge})</td>
                            <td><span class="badge-tag shelf">${item.shelf_quantity}</span> / <span class="badge-tag backroom">${item.backroom_quantity}</span></td>
                            <td>$${parseFloat(item.selling_price).toFixed(2)}</td>
                            <td>
                                <strong>${item.action_recommendation}</strong>
                                ${item.suggested_markdown_pct > 0 ? `<br><small class="text-muted">Target Promo Price: $${item.suggested_promo_price}</small>` : ''}
                            </td>
                            <td>
                                ${item.suggested_markdown_pct > 0 && !item.active_promo_id ? `
                                    <button class="btn btn-warning btn-sm" onclick="TC_App.applyMarkdown(${item.product_id}, ${item.batch_id}, ${item.suggested_markdown_pct}, '${item.product_name.replace(/'/g, "\\'")}')">
                                        Apply ${item.suggested_markdown_pct}% Markdown
                                    </button>
                                ` : ''}
                                ${item.active_promo_id ? '<span class="badge-tag success">PROMO ACTIVE</span>' : ''}
                                <button class="btn btn-danger btn-sm" onclick="TC_App.openWastageModal(${item.product_id}, ${item.batch_id}, '${item.product_name.replace(/'/g, "\\'")}', '${item.batch_number}')">
                                    Log Spoilage
                                </button>
                            </td>
                        </tr>
                    `;
                }).join('');
                if (window.lucide) lucide.createIcons();
            }
        } catch (e) {
            this.toast('Failed to load expiry alerts: ' + e.message, 'danger');
        }
    },

    async applyMarkdown(productId, batchId, discountPct, productName) {
        if (!confirm(`Apply ${discountPct}% clearance markdown to ${productName} (Batch #${batchId})?`)) return;

        try {
            const res = await fetch('api/expiry.php?action=apply_markdown', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    product_id: productId,
                    batch_id: batchId,
                    discount_percent: discountPct,
                    title: `${productName} Near-Expiry ${discountPct}% Clearance`,
                    duration_days: 3
                })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.loadExpiryView();
            } else {
                this.toast(json.error, 'danger');
            }
        } catch (e) {
            this.toast('Markdown failed: ' + e.message, 'danger');
        }
    },

    // 6. Spoilage / Wastage Modal
    openWastageModal(productId, batchId, productName, batchNumber) {
        document.getElementById('waste-product-id').value = productId;
        document.getElementById('waste-batch-id').value = batchId;
        document.getElementById('waste-item-name').innerText = `${productName} (Batch: ${batchNumber})`;
        document.getElementById('modal-wastage').classList.add('active');
    },

    closeWastageModal() {
        document.getElementById('modal-wastage').classList.remove('active');
    },

    async submitWastage() {
        const productId = document.getElementById('waste-product-id').value;
        const batchId = document.getElementById('waste-batch-id').value;
        const loc = document.getElementById('waste-location').value;
        const qty = parseFloat(document.getElementById('waste-quantity').value || 0);
        const reason = document.getElementById('waste-reason').value;
        const notes = document.getElementById('waste-notes').value;

        if (qty <= 0) {
            this.toast('Please enter a valid wastage quantity.', 'warning');
            return;
        }

        try {
            const res = await fetch('api/expiry.php?action=log_wastage', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    branch_id: this.currentBranchId,
                    product_id: parseInt(productId),
                    batch_id: parseInt(batchId),
                    location_type: loc,
                    quantity: qty,
                    reason_code: reason,
                    notes: notes
                })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.closeWastageModal();
                this.loadExpiryView();
            } else {
                this.toast(json.error, 'danger');
            }
        } catch (e) {
            this.toast('Wastage logging error: ' + e.message, 'danger');
        }
    },

    // 7. Purchasing View
    async loadPurchasingView() {
        // Load Reorder Alerts
        try {
            const res = await fetch(`api/purchasing.php?action=reorder_alerts&branch_id=${this.currentBranchId}`);
            const json = await res.json();
            if (json.success) {
                const tbody = document.querySelector('#table-reorder-alerts tbody');
                if (tbody) {
                    if (json.data.length === 0) {
                        tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:20px;color:var(--text-muted);">All items have adequate inventory levels! No reorders needed right now.</td></tr>`;
                    } else {
                        tbody.innerHTML = json.data.map(item => `
                            <tr>
                                <td><strong>${item.product_name}</strong><br><small class="text-muted">${item.sku}</small></td>
                                <td>${item.category_name}</td>
                                <td><span class="badge-tag critical">${item.current_stock}</span> (Reorder: ${item.reorder_point})</td>
                                <td><strong>${item.suggested_order_qty}</strong> ${item.uom}</td>
                                <td>${item.supplier_name}</td>
                                <td>$${parseFloat(item.unit_order_cost).toFixed(2)}</td>
                                <td>$${(item.suggested_order_qty * item.unit_order_cost).toFixed(2)}</td>
                            </tr>
                        `).join('');
                    }
                }
            }

            // Load Existing POs
            const poRes = await fetch(`api/purchasing.php?branch_id=${this.currentBranchId}`);
            const poJson = await poRes.json();
            if (poJson.success) {
                const poTbody = document.querySelector('#table-pos tbody');
                if (poTbody) {
                    poTbody.innerHTML = poJson.data.map(po => `
                        <tr>
                            <td><strong>${po.po_number}</strong></td>
                            <td>${po.supplier_name}</td>
                            <td>${po.order_date}</td>
                            <td>${po.expected_delivery_date || 'N/A'}</td>
                            <td><strong>$${parseFloat(po.total_amount).toFixed(2)}</strong></td>
                            <td><span class="badge-tag ${po.status === 'COMPLETED' ? 'success' : 'warning'}">${po.status}</span></td>
                            <td>${po.is_auto_generated ? '<span class="badge-tag info">AUTO-GENERATED</span>' : 'Manual'}</td>
                        </tr>
                    `).join('');
                }
            }
        } catch (e) {
            this.toast('Failed to load purchasing: ' + e.message, 'danger');
        }
    },

    async triggerAutoPO() {
        if (!confirm('Run Automatic Purchase Order Engine now? This will scan all stock against reorder points and create draft POs for preferred suppliers.')) return;

        try {
            const res = await fetch('api/purchasing.php?action=auto_generate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ branch_id: this.currentBranchId })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.loadPurchasingView();
            } else {
                this.toast(json.error, 'danger');
            }
        } catch (e) {
            this.toast('Auto-PO error: ' + e.message, 'danger');
        }
    },

    // 8. Goods Receiving Notes (GRN) View
    async loadGRNView() {
        try {
            const res = await fetch(`api/grn.php?branch_id=${this.currentBranchId}`);
            const json = await res.json();
            if (json.success) {
                const tbody = document.querySelector('#table-grn tbody');
                if (tbody) {
                    tbody.innerHTML = json.data.map(grn => `
                        <tr>
                            <td><strong>${grn.grn_number}</strong></td>
                            <td>${grn.po_number || 'Direct Delivery'}</td>
                            <td>${grn.supplier_name}</td>
                            <td>${grn.invoice_number || 'N/A'}</td>
                            <td>${grn.received_date}</td>
                            <td><strong>${grn.total_units_received}</strong> units</td>
                            <td>${grn.received_by_name}</td>
                        </tr>
                    `).join('');
                }
            }
        } catch (e) {
            this.toast('Failed to load GRNs: ' + e.message, 'danger');
        }
    },

    openNewGRNModal() {
        document.getElementById('modal-grn').classList.add('active');
        this.addGRNRow();
    },

    closeGRNModal() {
        document.getElementById('modal-grn').classList.remove('active');
    },

    addGRNRow() {
        const tbody = document.querySelector('#table-grn-items tbody');
        if (!tbody) return;
        const row = document.createElement('tr');
        row.innerHTML = `
            <td>
                <select class="form-control grn-p-select">
                    ${(window.TC_POS ? window.TC_POS.catalog : []).map(p => `<option value="${p.id}" data-cost="${p.cost_price}">${p.name} (${p.sku})</option>`).join('')}
                </select>
            </td>
            <td><input type="text" class="form-control grn-batch" value="LOT-${new Date().toISOString().slice(0,10).replace(/-/g,'')}-01"></td>
            <td><input type="date" class="form-control grn-exp" value="${new Date(Date.now() + 30*86400000).toISOString().slice(0,10)}"></td>
            <td><input type="number" class="form-control grn-qty" value="50" min="1"></td>
            <td><input type="number" class="form-control grn-shelf" value="20" min="0"></td>
            <td><input type="number" class="form-control grn-cost" value="1.20" step="0.01"></td>
            <td><button class="btn btn-danger btn-sm" onclick="this.closest('tr').remove()">✕</button></td>
        `;
        tbody.appendChild(row);
    },

    async submitGRN() {
        const supId = document.getElementById('grn-supplier-id').value;
        const invNo = document.getElementById('grn-invoice-no').value;
        const notes = document.getElementById('grn-notes').value;

        const itemRows = document.querySelectorAll('#table-grn-items tbody tr');
        if (itemRows.length === 0) {
            this.toast('Add at least one product row to receive.', 'warning');
            return;
        }

        const items = [];
        itemRows.forEach(r => {
            const pId = parseInt(r.querySelector('.grn-p-select').value);
            const batch = r.querySelector('.grn-batch').value.trim();
            const exp = r.querySelector('.grn-exp').value;
            const qty = parseFloat(r.querySelector('.grn-qty').value || 0);
            const shelf = parseFloat(r.querySelector('.grn-shelf').value || 0);
            const backroom = Math.max(0, qty - shelf);
            const cost = parseFloat(r.querySelector('.grn-cost').value || 0);

            items.push({
                product_id: pId,
                batch_number: batch,
                expiry_date: exp,
                quantity_received: qty,
                allocated_shelf_qty: shelf,
                allocated_backroom_qty: backroom,
                unit_cost: cost
            });
        });

        try {
            const res = await fetch('api/grn.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    branch_id: this.currentBranchId,
                    supplier_id: parseInt(supId),
                    invoice_number: invNo,
                    notes: notes,
                    items: items
                })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.closeGRNModal();
                this.loadGRNView();
            } else {
                this.toast(json.error, 'danger');
            }
        } catch (e) {
            this.toast('GRN error: ' + e.message, 'danger');
        }
    },

    // 9. Stocktake & Variance Audits
    async loadStocktakeView() {
        try {
            const res = await fetch(`api/stocktake.php?branch_id=${this.currentBranchId}`);
            const json = await res.json();
            if (json.success) {
                const tbody = document.querySelector('#table-stocktakes tbody');
                if (tbody) {
                    tbody.innerHTML = json.data.map(st => `
                        <tr>
                            <td><strong>${st.count_number}</strong></td>
                            <td>${st.count_type.replace(/_/g, ' ')}</td>
                            <td><span class="badge-tag ${st.status === 'RECONCILED' ? 'success' : 'warning'}">${st.status}</span></td>
                            <td>${st.started_at}</td>
                            <td>${st.item_count} items (${st.variance_count} variances)</td>
                            <td>$${parseFloat(st.total_variance_cost).toFixed(2)}</td>
                            <td>
                                <button class="btn btn-secondary btn-sm" onclick="TC_App.openVarianceReport(${st.id})">View Variance Report</button>
                                ${st.status !== 'RECONCILED' ? `
                                    <button class="btn btn-primary btn-sm" onclick="TC_App.reconcileStocktake(${st.id})">Reconcile & Adjust</button>
                                ` : ''}
                            </td>
                        </tr>
                    `).join('');
                }
            }
        } catch (e) {
            this.toast('Failed to load stocktakes: ' + e.message, 'danger');
        }
    },

    async openVarianceReport(stocktakeId) {
        const modal = document.getElementById('modal-variance-report');
        modal.classList.add('active');

        try {
            const res = await fetch(`api/stocktake.php?stocktake_id=${stocktakeId}`);
            const json = await res.json();
            if (json.success) {
                document.getElementById('variance-report-title').innerText = `Variance Audit Report: ${json.data.stocktake.count_number}`;
                const tbody = document.querySelector('#table-variance-items tbody');
                tbody.innerHTML = json.data.items.map(it => {
                    const varQty = parseFloat(it.variance_quantity);
                    let varBadge = '<span class="badge-tag success">0 MATCH</span>';
                    if (varQty < 0) varBadge = `<span class="badge-tag critical">${varQty} LOSS</span>`;
                    else if (varQty > 0) varBadge = `<span class="badge-tag warning">+${varQty} SURPLUS</span>`;

                    return `
                        <tr>
                            <td><strong>${it.product_name}</strong><br><small class="text-muted">${it.sku} | ${it.batch_number}</small></td>
                            <td>${it.location_type}</td>
                            <td>${it.system_quantity}</td>
                            <td><strong>${it.counted_quantity}</strong></td>
                            <td>${varBadge}</td>
                            <td>$${parseFloat(it.variance_cost).toFixed(2)}</td>
                            <td>${it.reason_code || 'Unspecified'}</td>
                        </tr>
                    `;
                }).join('');
                if (window.lucide) lucide.createIcons();
            }
        } catch (e) {
            this.toast('Failed to load variance report: ' + e.message, 'danger');
        }
    },

    closeVarianceModal() {
        document.getElementById('modal-variance-report').classList.remove('active');
    },

    async reconcileStocktake(stocktakeId) {
        if (!confirm('Reconcile this stocktake session? This will automatically adjust physical inventory levels and record the variances into the Immutable Audit Trail.')) return;

        try {
            const res = await fetch('api/stocktake.php?action=reconcile', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ stocktake_id: stocktakeId })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.loadStocktakeView();
            } else {
                this.toast(json.error, 'danger');
            }
        } catch (e) {
            this.toast('Reconcile failed: ' + e.message, 'danger');
        }
    },

    // 10. Inter-branch Transfers View
    async loadTransfersView() {
        try {
            const res = await fetch('api/transfers.php');
            const json = await res.json();
            if (json.success) {
                const tbody = document.querySelector('#table-transfers tbody');
                if (tbody) {
                    tbody.innerHTML = json.data.map(trf => `
                        <tr>
                            <td><strong>${trf.transfer_number}</strong></td>
                            <td>${trf.from_branch_name}</td>
                            <td>${trf.to_branch_name}</td>
                            <td><span class="badge-tag ${trf.status === 'RECEIVED' ? 'success' : (trf.status === 'DISPATCHED' ? 'warning' : 'info')}">${trf.status}</span></td>
                            <td>${trf.created_at}</td>
                            <td>
                                ${trf.status === 'PENDING' ? `
                                    <button class="btn btn-primary btn-sm" onclick="TC_App.dispatchTransfer(${trf.id})">Dispatch Stock</button>
                                ` : ''}
                                ${trf.status === 'DISPATCHED' ? `
                                    <button class="btn btn-success btn-sm" onclick="TC_App.receiveTransfer(${trf.id})">Receive into Stock</button>
                                ` : ''}
                            </td>
                        </tr>
                    `).join('');
                }
            }
        } catch (e) {
            this.toast('Failed to load transfers: ' + e.message, 'danger');
        }
    },

    async dispatchTransfer(transferId) {
        if (!confirm('Dispatch this inter-branch transfer? Stock will be deducted from the source branch.')) return;
        try {
            const res = await fetch('api/transfers.php?action=dispatch', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ transfer_id: transferId })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.loadTransfersView();
            } else {
                this.toast(json.error, 'danger');
            }
        } catch (e) {
            this.toast('Dispatch error: ' + e.message, 'danger');
        }
    },

    async receiveTransfer(transferId) {
        if (!confirm('Receive this transfer? Stock will be incremented in the destination branch.')) return;
        try {
            const res = await fetch('api/transfers.php?action=receive', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ transfer_id: transferId })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.loadTransfersView();
            } else {
                this.toast(json.error, 'danger');
            }
        } catch (e) {
            this.toast('Receive error: ' + e.message, 'danger');
        }
    },

    // 11. Reports & Analytics View — delegates to TC_Reports engine
    async loadSPReportsView() {
        if (window.SPReports) {
            SPReports.init();
        }
    },

    async loadReportsView() {
        if (window.TC_Reports) {
            // Sync branch to the reports module
            const branchSelect = document.getElementById('report-branch-select');
            if (branchSelect && branchSelect.value === 'current') {
                // already set, TC_Reports reads TC_App.currentBranchId at fetch time
            }
            TC_Reports.init();
        }
    },

    // Legacy tab switcher kept for backward compat (no-op, TC_Reports handles it now)
    async switchReportTab(tab) {},

    // 11b. Branch Usage & Records Monitor
    async loadBranchesMonitorView() {
        try {
            const res = await fetch('api/reports.php?action=branch_monitor');
            const json = await res.json();
            if (!json.success) {
                this.toast(json.error || 'Failed to load branch monitor.', 'danger');
                return;
            }
            const branches = json.data || [];
            const activeUsing = branches.filter(b => b.using_system).length;
            const totalStaff = branches.reduce((s, b) => s + parseInt(b.staff_count || 0, 10), 0);
            const totalSales = branches.reduce((s, b) => s + parseFloat(b.sales_revenue || 0), 0);
            const totalReceipts = branches.reduce((s, b) => s + parseInt(b.sales_count || 0, 10), 0);
            const totalMovements = branches.reduce((s, b) => s + parseInt(b.movement_count || 0, 10), 0);

            document.getElementById('bm-active-branches').innerText = `${activeUsing} / ${branches.length}`;
            document.getElementById('bm-total-staff').innerText = totalStaff.toLocaleString();
            document.getElementById('bm-total-sales').innerText = '$' + totalSales.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            document.getElementById('bm-total-receipts').innerText = totalReceipts.toLocaleString();
            document.getElementById('bm-total-movements').innerText = totalMovements.toLocaleString();

            const tbody = document.querySelector('#table-branch-monitor tbody');
            if (tbody) {
                tbody.innerHTML = branches.map(b => {
                    const statusBadge = b.using_system
                        ? '<span class="badge-tag success">ACTIVE IN USE</span>'
                        : (b.is_active ? '<span class="badge-tag warning">NO RECORDS YET</span>' : '<span class="badge-tag critical">INACTIVE</span>');
                    const lastAct = b.last_activity_at ? String(b.last_activity_at).slice(0, 16) : 'No activity yet';

                    return `
                        <tr>
                            <td>
                                <strong>${b.name}</strong><br>
                                <small class="text-muted">${b.code} | ${b.address || ''}</small>
                            </td>
                            <td>${statusBadge}</td>
                            <td><strong>${parseInt(b.staff_count || 0, 10)}</strong></td>
                            <td>${parseInt(b.sku_count || 0, 10)} SKUs<br><small class="text-muted">${parseFloat(b.total_units || 0).toFixed(1)} units</small></td>
                            <td><strong>$${parseFloat(b.stock_value || 0).toFixed(2)}</strong></td>
                            <td><strong>$${parseFloat(b.sales_revenue || 0).toFixed(2)}</strong><br><small class="text-muted">${parseInt(b.sales_count || 0, 10)} receipts</small></td>
                            <td>${parseInt(b.grn_count || 0, 10)} GRNs / ${parseInt(b.po_count || 0, 10)} POs</td>
                            <td><strong>${parseInt(b.movement_count || 0, 10)}</strong></td>
                            <td><small>${lastAct}</small></td>
                            <td>
                                <button class="btn btn-primary btn-sm" onclick="TC_App.loadBranchRecords(${b.id})">View Records</button>
                            </td>
                        </tr>
                    `;
                }).join('');
                if (window.lucide) lucide.createIcons();
            }

            if (branches.length > 0 && !this._selectedMonitorBranchId) {
                this.loadBranchRecords(branches[0].id);
            }
        } catch (e) {
            this.toast('Failed to load branch monitor: ' + e.message, 'danger');
        }
    },

    async loadBranchRecords(branchId) {
        this._selectedMonitorBranchId = branchId;
        const card = document.getElementById('branch-records-card');
        if (card) card.style.display = 'block';

        try {
            const res = await fetch(`api/reports.php?action=branch_records&target_branch_id=${branchId}`);
            const json = await res.json();
            if (!json.success) {
                this.toast(json.error || 'Failed to load branch records.', 'danger');
                return;
            }
            const d = json.data;
            const br = d.branch || {};
            document.getElementById('branch-records-title').innerText = `📋 ${br.name || 'Branch'} (${br.code || ''}) — Live Records`;
            document.getElementById('branch-records-meta').innerText = `${br.address || ''} ${br.phone ? '| ' + br.phone : ''}`;

            // Sales
            const salesBody = document.getElementById('br-tbody-sales');
            if (salesBody) {
                const rows = d.sales || [];
                salesBody.innerHTML = rows.length ? rows.map(s => `
                    <tr>
                        <td><strong>${s.receipt_number}</strong></td>
                        <td><small>${String(s.sale_time || '').slice(0, 16)}</small></td>
                        <td>${s.cashier_name}</td>
                        <td><span class="badge-tag info">${s.payment_method}</span></td>
                        <td><strong>$${parseFloat(s.total_amount || 0).toFixed(2)}</strong></td>
                        <td><span class="badge-tag ${s.status === 'COMPLETED' ? 'success' : 'critical'}">${s.status}</span></td>
                    </tr>
                `).join('') : '<tr><td colspan="6" style="text-align:center;padding:24px;color:var(--text-muted);">No sales records for this branch yet.</td></tr>';
            }

            // GRNs
            const grnBody = document.getElementById('br-tbody-grns');
            if (grnBody) {
                const rows = d.grns || [];
                grnBody.innerHTML = rows.length ? rows.map(g => `
                    <tr>
                        <td><strong>${g.grn_number}</strong></td>
                        <td><small>${String(g.received_date || '').slice(0, 16)}</small></td>
                        <td>${g.supplier_name}</td>
                        <td><code>${g.invoice_number || '-'}</code></td>
                        <td>${parseFloat(g.total_qty || 0).toFixed(1)}</td>
                        <td><strong>$${parseFloat(g.total_value || 0).toFixed(2)}</strong></td>
                        <td>${g.received_by}</td>
                    </tr>
                `).join('') : '<tr><td colspan="7" style="text-align:center;padding:24px;color:var(--text-muted);">No GRN receiving records for this branch yet.</td></tr>';
            }

            // Inventory
            const invBody = document.getElementById('br-tbody-inventory');
            if (invBody) {
                const rows = d.inventory || [];
                invBody.innerHTML = rows.length ? rows.map(i => `
                    <tr>
                        <td><strong>${i.product_name}</strong><br><small class="text-muted">${i.sku}</small></td>
                        <td>${i.category_name}</td>
                        <td><span class="badge-tag shelf">${parseFloat(i.shelf_qty || 0).toFixed(1)}</span></td>
                        <td><span class="badge-tag backroom">${parseFloat(i.backroom_qty || 0).toFixed(1)}</span></td>
                        <td><strong>${parseFloat(i.total_qty || 0).toFixed(1)} ${i.uom}</strong></td>
                        <td><strong>$${parseFloat(i.cost_value || 0).toFixed(2)}</strong></td>
                    </tr>
                `).join('') : '<tr><td colspan="6" style="text-align:center;padding:24px;color:var(--text-muted);">No inventory records for this branch yet.</td></tr>';
            }

            // Movements
            const movBody = document.getElementById('br-tbody-movements');
            if (movBody) {
                const rows = d.movements || [];
                movBody.innerHTML = rows.length ? rows.map(m => {
                    const chg = parseFloat(m.quantity_change || 0);
                    return `
                        <tr>
                            <td><small>${String(m.created_at || '').slice(0, 16)}</small></td>
                            <td><strong>${m.product_name}</strong><br><small class="text-muted">${m.sku}</small></td>
                            <td><span class="badge-tag ${m.location_type === 'SHELF' ? 'shelf' : 'backroom'}">${m.location_type}</span></td>
                            <td>${m.movement_type}</td>
                            <td><code>${m.reference_id || '-'}</code></td>
                            <td><span class="badge-tag ${chg >= 0 ? 'success' : 'critical'}">${chg >= 0 ? '+' : ''}${chg}</span></td>
                            <td><strong>${m.quantity_after}</strong></td>
                            <td>${m.user_name}</td>
                        </tr>
                    `;
                }).join('') : '<tr><td colspan="8" style="text-align:center;padding:24px;color:var(--text-muted);">No stock movement records for this branch yet.</td></tr>';
            }

            // Staff
            const staffBody = document.getElementById('br-tbody-staff');
            if (staffBody) {
                const rows = d.staff || [];
                staffBody.innerHTML = rows.length ? rows.map(u => `
                    <tr>
                        <td><strong>${u.full_name}</strong></td>
                        <td><code>@${u.username}</code></td>
                        <td><span class="badge-tag info">${String(u.role_name || '').toUpperCase()}</span></td>
                        <td>${u.email || '-'}</td>
                        <td><span class="badge-tag ${u.is_active ? 'success' : 'critical'}">${u.is_active ? 'ACTIVE' : 'INACTIVE'}</span></td>
                    </tr>
                `).join('') : '<tr><td colspan="5" style="text-align:center;padding:24px;color:var(--text-muted);">No staff directly assigned to this branch.</td></tr>';
            }
        } catch (e) {
            this.toast('Failed to load branch records: ' + e.message, 'danger');
        }
    },

    switchBranchRecordTab(tab) {
        document.querySelectorAll('[data-br-tab]').forEach(btn => {
            btn.classList.toggle('sp-tab-active', btn.getAttribute('data-br-tab') === tab);
        });
        document.querySelectorAll('.br-tab-panel').forEach(p => {
            p.style.display = p.id === `br-panel-${tab}` ? 'block' : 'none';
        });
    },


    async loadAuditView() {
        try {
            const res = await fetch(`api/audit.php?branch_id=${this.currentBranchId}&limit=50`);
            const json = await res.json();
            if (json.success) {
                const tbody = document.querySelector('#table-audit tbody');
                if (tbody) {
                    tbody.innerHTML = json.data.map(a => {
                        const change = parseFloat(a.quantity_change);
                        const changeBadge = change >= 0 
                            ? `<span class="badge-tag success">+${change}</span>` 
                            : `<span class="badge-tag critical">${change}</span>`;

                        return `
                            <tr>
                                <td><small>${a.created_at}</small></td>
                                <td><strong>${a.product_name}</strong><br><small class="text-muted">${a.sku} | ${a.batch_number || 'N/A'}</small></td>
                                <td><span class="badge-tag ${a.location_type === 'SHELF' ? 'shelf' : 'backroom'}">${a.location_type}</span></td>
                                <td><strong>${a.movement_type}</strong></td>
                                <td><code>${a.reference_id || '-'}</code></td>
                                <td>${a.quantity_before}</td>
                                <td>${changeBadge}</td>
                                <td><strong>${a.quantity_after}</strong></td>
                                <td>${a.user_name || 'System'}</td>
                                <td><small class="text-muted">${a.notes || ''}</small></td>
                            </tr>
                        `;
                    }).join('');
                }
            }
        } catch (e) {
            this.toast('Failed to load audit trail: ' + e.message, 'danger');
        }
    },

    // 13. Users Administration View (Add & Delete Users)
    async loadUsersView() {
        try {
            const res = await fetch('api/users.php');
            const json = await res.json();
            if (json.success) {
                const tbody = document.querySelector('#table-users tbody');
                if (tbody) {
                    const currentId = this.currentUser ? parseInt(this.currentUser.id) : 0;
                    tbody.innerHTML = json.data.map(u => {
                        const isSelf = parseInt(u.id) === currentId;
                        const isPrimaryAdmin = u.username === 'admin';

                        let actionBtn = '';
                        if (isPrimaryAdmin) {
                            actionBtn = `<span class="badge-tag info">Root Admin</span>`;
                        } else if (isSelf) {
                            actionBtn = `<span class="badge-tag success">Your Account</span>`;
                        } else {
                            actionBtn = `
                                <button class="btn btn-danger btn-sm" onclick="TC_App.deleteUser(${u.id}, '${u.username}', '${u.full_name.replace(/'/g, "\\'")}')">
                                    🗑️ Delete
                                </button>
                            `;
                        }

                        return `
                            <tr>
                                <td><strong>${u.full_name}</strong></td>
                                <td><code>@${u.username}</code></td>
                                <td><span class="badge-tag ${u.role_name === 'admin' ? 'critical' : (u.role_name === 'manager' ? 'warning' : 'info')}">${u.role_name.toUpperCase()}</span></td>
                                <td>${u.branch_name || 'All Branches (Floating)'}</td>
                                <td><code>${u.pin_code}</code></td>
                                <td><span class="badge-tag success">ACTIVE</span></td>
                                <td>${actionBtn}</td>
                            </tr>
                        `;
                    }).join('');
                }
            }
        } catch (e) {
            this.toast('Failed to load users: ' + e.message, 'danger');
        }
    },

    openAddUserModal() {
        const modal = document.getElementById('modal-add-user');
        if (modal) {
            document.getElementById('add-user-error').style.display = 'none';
            document.getElementById('new-user-fullname').value = '';
            document.getElementById('new-user-username').value = '';
            document.getElementById('new-user-email').value = '';
            document.getElementById('new-user-role').value = '4';
            document.getElementById('new-user-password').value = 'password123';
            document.getElementById('new-user-pin').value = '1234';
            modal.classList.add('active');
            document.getElementById('new-user-fullname').focus();
        }
    },

    closeAddUserModal() {
        const modal = document.getElementById('modal-add-user');
        if (modal) modal.classList.remove('active');
    },

    async submitAddUser() {
        const errEl = document.getElementById('add-user-error');
        errEl.style.display = 'none';

        const fullName = document.getElementById('new-user-fullname').value.trim();
        const username = document.getElementById('new-user-username').value.trim().toLowerCase();
        const email = document.getElementById('new-user-email').value.trim();
        const roleId = parseInt(document.getElementById('new-user-role').value);
        const branchVal = document.getElementById('new-user-branch').value;
        const branchId = branchVal ? parseInt(branchVal) : null;
        const password = document.getElementById('new-user-password').value.trim();
        const pin = document.getElementById('new-user-pin').value.trim();

        if (!fullName || !username || !password) {
            errEl.innerText = 'Full Name, Username, and Password are required.';
            errEl.style.display = 'block';
            return;
        }

        try {
            const res = await fetch('api/users.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    full_name: fullName,
                    username: username,
                    email: email,
                    role_id: roleId,
                    branch_id: branchId,
                    password: password,
                    pin_code: pin
                })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.closeAddUserModal();
                this.loadUsersView();
            } else {
                errEl.innerText = json.error || 'Failed to create user.';
                errEl.style.display = 'block';
            }
        } catch (e) {
            errEl.innerText = 'Network error: ' + e.message;
            errEl.style.display = 'block';
        }
    },

    async deleteUser(userId, username, fullName) {
        if (!confirm(`Are you sure you want to permanently delete user "${fullName}" (@${username}) from the system?\n\nThis will remove the login credentials while preserving historical audit records.`)) {
            return;
        }

        try {
            const res = await fetch('api/users.php?action=delete', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: userId })
            });
            const json = await res.json();
            if (json.success) {
                this.toast(json.message, 'success');
                this.loadUsersView();
            } else {
                this.toast(json.error, 'danger');
            }
        } catch (e) {
            this.toast('Delete user error: ' + e.message, 'danger');
        }
    },

    // Global Barcode Scan routing
    handleGlobalBarcodeScan(barcode) {
        if (this.currentView === 'stock' && this.hasMinRole('manager')) {
            this.handleStockMatrixQrScan(barcode);
            return;
        }
        this.toast(`Global scan detected: ${barcode}`, 'info');
        // If not in POS, open stock check modal
        this.openStockCheckModal(barcode);
    },

    async openStockCheckModal(barcode) {
        try {
            const res = await fetch(`api/products.php?action=lookup&code=${encodeURIComponent(barcode)}&branch_id=${this.currentBranchId}`);
            const json = await res.json();
            if (json.success && json.data) {
                const p = json.data;
                alert(`BARCODE LOOKUP:\nProduct: ${p.name}\nSelling Price: $${parseFloat(p.selling_price).toFixed(2)}\nShelf Stock: ${p.shelf_stock} ${p.uom}\nBackroom Stock: ${p.backroom_stock} ${p.uom}\nTotal Available: ${p.total_stock} ${p.uom}`);
            } else if (this.hasMinRole('manager')) {
                this.toast(`Barcode ${barcode} not found — opening Add New Product form.`, 'info');
                this.openAddStockModal(null, 'new', barcode);
            } else {
                this.toast('Product not found for barcode: ' + barcode, 'warning');
            }
        } catch (e) {
            this.toast('Scan error: ' + e.message, 'danger');
        }
    },

    toast(message, type = 'info') {
        const container = document.getElementById('toast-container');
        if (!container) return;

        const el = document.createElement('div');
        el.className = `toast ${type}`;
        el.innerHTML = `<span>${message}</span>`;
        container.appendChild(el);

        setTimeout(() => {
            el.style.opacity = '0';
            setTimeout(() => el.remove(), 300);
        }, 4000);
    },

    toggleMobileMenu() {
        const sidebar = document.getElementById('sidebar') || document.querySelector('.sidebar');
        const backdrop = document.getElementById('sidebar-backdrop');
        if (!sidebar) return;
        const isOpen = sidebar.classList.toggle('open');
        if (backdrop) backdrop.classList.toggle('active', isOpen);
        document.body.classList.toggle('menu-open', isOpen);
    },

    closeMobileMenu() {
        const sidebar = document.getElementById('sidebar') || document.querySelector('.sidebar');
        const backdrop = document.getElementById('sidebar-backdrop');
        if (sidebar) sidebar.classList.remove('open');
        if (backdrop) backdrop.classList.remove('active');
        document.body.classList.remove('menu-open');
    },

    async logout() {
        if (!confirm('Log out of TC Limited Grocery System?')) return;
        await fetch('api/auth.php?action=logout');
        window.location.href = 'login.php';
    }
};

window.TC_App = TC_App;
document.addEventListener('DOMContentLoaded', () => TC_App.init());
