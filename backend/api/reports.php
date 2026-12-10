<?php
// =====================================================================
// TC LIMITED - Reporting & Analytics API (ABC, FIFO/WAC, Margins, Forecast, Exports)
// =====================================================================

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/auth.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = Database::getConnection();
$action = $_GET['action'] ?? 'dashboard';

$branchParam = $_GET['branch_id'] ?? '';
$isAllBranches = ($branchParam === 'all' || $branchParam === '0');
$branchId = $isAllBranches ? 0 : (int)($branchParam ?: ($_SESSION['branch_id'] ?? 1));
$days = (int)($_GET['days'] ?? 30);
if ($days <= 0) $days = 30;

switch ($action) {
    // 1. Executive Dashboard KPIs
    case 'dashboard':
        $branchClause = $isAllBranches ? "1=1" : "i.branch_id = $branchId";
        $valStmt = $pdo->query("
            SELECT 
                COALESCE(SUM(i.quantity * pb.unit_cost), 0) as total_inventory_cost,
                COALESCE(SUM(i.quantity * p.selling_price), 0) as total_inventory_retail,
                COALESCE(SUM(i.quantity), 0) as total_physical_units
            FROM inventory i
            JOIN products p ON i.product_id = p.id
            JOIN product_batches pb ON i.batch_id = pb.id
            WHERE $branchClause
        ");
        $val = $valStmt->fetch();

        $lowBranchClause = $isAllBranches ? "1=1" : "i.branch_id = $branchId";
        $lowStmt = $pdo->query("
            SELECT COUNT(*) FROM (
                SELECT p.id
                FROM products p
                LEFT JOIN inventory i ON p.id = i.product_id AND $lowBranchClause
                WHERE p.is_active = TRUE
                GROUP BY p.id, p.reorder_point
                HAVING COALESCE(SUM(i.quantity), 0) <= p.reorder_point
            ) sub
        ");
        $lowStockCount = (int)$lowStmt->fetchColumn();

        $expBranchClause = $isAllBranches ? "1=1" : "i.branch_id = $branchId";
        $expStmt = $pdo->query("
            SELECT COUNT(DISTINCT pb.id)
            FROM product_batches pb
            JOIN inventory i ON pb.id = i.batch_id AND $expBranchClause
            WHERE i.quantity > 0 AND (pb.expiry_date - CURRENT_DATE) <= 7
        ");
        $expiringCount = (int)$expStmt->fetchColumn();

        $wasteBranchClause = $isAllBranches ? "1=1" : "branch_id = $branchId";
        $wasteStmt = $pdo->query("
            SELECT 
                COALESCE(SUM(cost_loss), 0) as total_loss,
                COALESCE(SUM(quantity), 0) as total_wasted_units
            FROM wastage_logs
            WHERE $wasteBranchClause AND logged_at >= DATE_TRUNC('month', CURRENT_DATE)
        ");
        $waste = $wasteStmt->fetch();

        $salesBranchClause = $isAllBranches ? "1=1" : "branch_id = $branchId";
        $salesStmt = $pdo->query("
            SELECT 
                COALESCE(SUM(total_amount), 0) as revenue_today,
                COUNT(id) as transactions_today
            FROM sales
            WHERE $salesBranchClause AND sale_time >= CURRENT_DATE AND status = 'COMPLETED'
        ");
        $todaySales = $salesStmt->fetch();

        $catBranchClause = $isAllBranches ? "1=1" : "i.branch_id = $branchId";
        $catStmt = $pdo->query("
            SELECT c.name as category_name, COALESCE(SUM(i.quantity * pb.unit_cost), 0) as category_value
            FROM categories c
            JOIN products p ON c.id = p.category_id
            JOIN inventory i ON p.id = i.product_id AND $catBranchClause
            JOIN product_batches pb ON i.batch_id = pb.id
            GROUP BY c.id, c.name
            ORDER BY category_value DESC
        ");
        $categoryBreakdown = $catStmt->fetchAll();

        Auth::jsonSuccess([
            'inventory_cost_value' => (float)$val['total_inventory_cost'],
            'inventory_retail_value' => (float)$val['total_inventory_retail'],
            'total_units' => (float)$val['total_physical_units'],
            'low_stock_items' => $lowStockCount,
            'expiring_batches_count' => $expiringCount,
            'monthly_wastage_cost' => (float)$waste['total_loss'],
            'today_revenue' => (float)$todaySales['revenue_today'],
            'today_transactions' => (int)$todaySales['transactions_today'],
            'category_breakdown' => $categoryBreakdown
        ]);
        break;

    // 2. ABC Inventory Analysis (Pareto Classification)
    case 'abc_analysis':
        $branchClause = $isAllBranches ? "1=1" : "i.branch_id = $branchId";
        $stmt = $pdo->query("
            SELECT 
                p.id as product_id, p.sku, p.name as product_name, c.name as category_name,
                COALESCE(SUM(si.quantity), 0) as units_sold,
                COALESCE(SUM(si.line_total), 0) as total_revenue,
                COALESCE(SUM(i.quantity * p.cost_price), 0) as holding_value
            FROM products p
            JOIN categories c ON p.category_id = c.id
            LEFT JOIN sale_items si ON p.id = si.product_id
            LEFT JOIN inventory i ON p.id = i.product_id AND $branchClause
            WHERE p.is_active = TRUE
            GROUP BY p.id, p.sku, p.name, c.name
            ORDER BY total_revenue DESC, holding_value DESC
        ");
        $products = $stmt->fetchAll();

        $totalRevenue = array_sum(array_column($products, 'total_revenue'));
        if ($totalRevenue == 0) $totalRevenue = 1;

        $runningRevenue = 0.0;
        foreach ($products as &$p) {
            $rev = (float)$p['total_revenue'];
            $runningRevenue += $rev;
            $cumPct = round(($runningRevenue / $totalRevenue) * 100, 2);
            $p['cumulative_percentage'] = $cumPct;

            if ($cumPct <= 80) {
                $p['abc_class'] = 'A';
                $p['management_priority'] = 'High Priority (Tight Daily Control & Strict FEFO)';
            } elseif ($cumPct <= 95) {
                $p['abc_class'] = 'B';
                $p['management_priority'] = 'Medium Priority (Weekly Review)';
            } else {
                $p['abc_class'] = 'C';
                $p['management_priority'] = 'Low Priority (Periodic Bulk Reorder)';
            }
        }

        Auth::jsonSuccess($products);
        break;

    // 3. Stock Valuation: FIFO vs Weighted Average Cost (WAC)
    case 'valuation':
        $branchClause = $isAllBranches ? "1=1" : "i.branch_id = $branchId";
        $stmt = $pdo->query("
            SELECT 
                p.id as product_id, p.sku, p.name, p.uom, c.name as category_name,
                COALESCE(SUM(i.quantity), 0) as total_stock,
                COALESCE(SUM(i.quantity * pb.unit_cost), 0) as fifo_valuation,
                CASE 
                    WHEN SUM(i.quantity) > 0 THEN SUM(i.quantity * pb.unit_cost) / SUM(i.quantity)
                    ELSE p.cost_price 
                END as weighted_avg_unit_cost,
                COALESCE(SUM(i.quantity * p.selling_price), 0) as retail_valuation
            FROM products p
            JOIN categories c ON p.category_id = c.id
            LEFT JOIN inventory i ON p.id = i.product_id AND $branchClause
            LEFT JOIN product_batches pb ON i.batch_id = pb.id
            WHERE p.is_active = TRUE
            GROUP BY p.id, p.sku, p.name, p.uom, c.name, p.cost_price, p.selling_price
            HAVING COALESCE(SUM(i.quantity), 0) > 0
            ORDER BY fifo_valuation DESC
        ");
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $stock = (float)$r['total_stock'];
            $fifo = (float)$r['fifo_valuation'];
            $wacUnit = (float)$r['weighted_avg_unit_cost'];
            $r['wac_valuation'] = round($stock * $wacUnit, 2);
            $r['potential_gross_profit'] = round((float)$r['retail_valuation'] - $fifo, 2);
        }

        Auth::jsonSuccess($rows);
        break;

    // 4. Fast & Slow Movers
    case 'movers':
        $branchClause = $isAllBranches ? "1=1" : "s.branch_id = $branchId";
        $invBranchClause = $isAllBranches ? "1=1" : "i.branch_id = $branchId";
        $stmt = $pdo->prepare("
            SELECT 
                p.id as product_id, p.sku, p.name, c.name as category_name,
                COALESCE(SUM(si.quantity), 0) as units_sold,
                COALESCE(SUM(si.line_total), 0) as revenue_generated,
                COUNT(DISTINCT si.sale_id) as transaction_frequency,
                COALESCE(SUM(i.quantity), 0) as current_stock
            FROM products p
            JOIN categories c ON p.category_id = c.id
            LEFT JOIN sale_items si ON p.id = si.product_id
            LEFT JOIN sales s ON si.sale_id = s.id AND $branchClause AND s.sale_time >= CURRENT_DATE - (INTERVAL '1 day' * CAST(? AS INTEGER))
            LEFT JOIN inventory i ON p.id = i.product_id AND $invBranchClause
            WHERE p.is_active = TRUE
            GROUP BY p.id, p.sku, p.name, c.name
            ORDER BY units_sold DESC
        ");
        $stmt->execute([$days]);
        $all = $stmt->fetchAll();

        $fastMovers = array_slice($all, 0, 10);
        $slowMovers = array_reverse(array_slice($all, -10));

        Auth::jsonSuccess([
            'all' => $all,
            'fast_movers' => $fastMovers,
            'slow_movers' => $slowMovers
        ]);
        break;

    // 5. Demand Forecasting & Seasonality Trends
    case 'forecasting':
        $invBranchClause = $isAllBranches ? "1=1" : "i.branch_id = $branchId";
        $salesBranchClause = $isAllBranches ? "1=1" : "s.branch_id = $branchId";
        $stmt = $pdo->query("
            SELECT 
                p.id as product_id, p.sku, p.name, p.reorder_point, p.max_stock_level,
                c.name as category_name,
                COALESCE(SUM(i.quantity), 0) as current_stock,
                COALESCE(sales_summary.units_sold_30d, 0) as units_sold_30d,
                ROUND(COALESCE(sales_summary.units_sold_30d, 0) / 30.0, 2) as daily_burn_rate
            FROM products p
            JOIN categories c ON p.category_id = c.id
            LEFT JOIN inventory i ON p.id = i.product_id AND $invBranchClause
            LEFT JOIN (
                SELECT si.product_id, SUM(si.quantity) as units_sold_30d
                FROM sale_items si
                JOIN sales s ON si.sale_id = s.id
                WHERE $salesBranchClause AND s.sale_time >= CURRENT_DATE - INTERVAL '30 days'
                GROUP BY si.product_id
            ) sales_summary ON p.id = sales_summary.product_id
            WHERE p.is_active = TRUE
            GROUP BY p.id, p.sku, p.name, p.reorder_point, p.max_stock_level, c.name, sales_summary.units_sold_30d
            ORDER BY daily_burn_rate DESC
        ");
        $forecasts = $stmt->fetchAll();

        foreach ($forecasts as &$f) {
            $burn = (float)$f['daily_burn_rate'];
            $stock = (float)$f['current_stock'];
            if ($burn > 0) {
                $doi = round($stock / $burn, 1);
                $f['days_of_inventory'] = $doi;
                $f['projected_runout_date'] = date('Y-m-d', strtotime("+{$doi} days"));
                if ($doi <= 3) {
                    $f['stockout_risk'] = 'CRITICAL (Immediate Stockout Risk)';
                } elseif ($doi <= 7) {
                    $f['stockout_risk'] = 'WARNING (Reorder Needed)';
                } else {
                    $f['stockout_risk'] = 'HEALTHY';
                }
            } else {
                $f['days_of_inventory'] = 999;
                $f['projected_runout_date'] = 'No sales trend';
                $f['stockout_risk'] = 'DORMANT (Slow or No Sales)';
            }
        }

        Auth::jsonSuccess($forecasts);
        break;

    // 6. Gross Margin by Product & Category
    case 'margins':
        $branchClause = $isAllBranches ? "1=1" : "s.branch_id = $branchId";
        $stmt = $pdo->query("
            SELECT 
                c.name as category_name,
                p.id as product_id, p.sku, p.name as product_name,
                COALESCE(SUM(si.quantity), 0) as units_sold,
                COALESCE(SUM(si.line_total), 0) as total_revenue,
                COALESCE(SUM(si.quantity * si.unit_cost), 0) as total_cogs,
                COALESCE(SUM(si.line_total - (si.quantity * si.unit_cost)), 0) as gross_profit,
                CASE 
                    WHEN SUM(si.line_total) > 0 
                    THEN ROUND((SUM(si.line_total - (si.quantity * si.unit_cost)) / SUM(si.line_total)) * 100, 2)
                    ELSE 0 
                END as gross_margin_percentage
            FROM products p
            JOIN categories c ON p.category_id = c.id
            LEFT JOIN sale_items si ON p.id = si.product_id
            LEFT JOIN sales s ON si.sale_id = s.id AND $branchClause
            WHERE p.is_active = TRUE
            GROUP BY c.name, p.id, p.sku, p.name
            HAVING COALESCE(SUM(si.quantity), 0) > 0
            ORDER BY gross_profit DESC
        ");
        Auth::jsonSuccess($stmt->fetchAll());
        break;

    // 7. Live Stock Matrix (Shelf vs Backroom)
    case 'stock_matrix':
        $branchClause = $isAllBranches ? "1=1" : "i.branch_id = $branchId";
        $stmt = $pdo->query("
            SELECT 
                p.id as product_id, p.sku, p.barcode, p.name as product_name, c.name as category_name, p.uom,
                p.cost_price, p.selling_price, p.reorder_point, p.min_stock_level, p.max_stock_level,
                COALESCE(SUM(CASE WHEN i.location_type = 'SHELF' THEN i.quantity ELSE 0 END), 0) as shelf_quantity,
                COALESCE(SUM(CASE WHEN i.location_type = 'BACKROOM' THEN i.quantity ELSE 0 END), 0) as backroom_quantity,
                COALESCE(SUM(i.quantity), 0) as total_quantity,
                COALESCE(SUM(i.quantity * p.cost_price), 0) as total_cost_value,
                COALESCE(SUM(i.quantity * p.selling_price), 0) as total_retail_value,
                CASE 
                    WHEN COALESCE(SUM(i.quantity), 0) = 0 THEN 'OUT_OF_STOCK'
                    WHEN COALESCE(SUM(i.quantity), 0) <= p.min_stock_level THEN 'CRITICAL_LOW'
                    WHEN COALESCE(SUM(i.quantity), 0) <= p.reorder_point THEN 'REORDER_POINT'
                    WHEN COALESCE(SUM(i.quantity), 0) >= p.max_stock_level THEN 'OVERSTOCKED'
                    ELSE 'OPTIMAL'
                END as stock_status
            FROM products p
            JOIN categories c ON p.category_id = c.id
            LEFT JOIN inventory i ON p.id = i.product_id AND $branchClause
            WHERE p.is_active = TRUE
            GROUP BY p.id, p.sku, p.barcode, p.name, c.name, p.uom, p.cost_price, p.selling_price, p.reorder_point, p.min_stock_level, p.max_stock_level
            ORDER BY total_cost_value DESC
        ");
        Auth::jsonSuccess($stmt->fetchAll());
        break;

    // 8. Perishables & Expiry Risk Tracker
    case 'perishables':
        $branchClause = $isAllBranches ? "1=1" : "i.branch_id = $branchId";
        $stmt = $pdo->query("
            SELECT 
                pb.id as batch_id, pb.batch_number, pb.manufacture_date, pb.expiry_date,
                (pb.expiry_date - CURRENT_DATE) as days_to_expiry,
                p.sku, p.name as product_name, c.name as category_name, p.uom,
                pb.unit_cost, p.selling_price,
                COALESCE(SUM(CASE WHEN i.location_type = 'SHELF' THEN i.quantity ELSE 0 END), 0) as shelf_qty,
                COALESCE(SUM(CASE WHEN i.location_type = 'BACKROOM' THEN i.quantity ELSE 0 END), 0) as backroom_qty,
                COALESCE(SUM(i.quantity), 0) as total_qty,
                COALESCE(SUM(i.quantity * pb.unit_cost), 0) as at_risk_cost_value,
                CASE 
                    WHEN (pb.expiry_date - CURRENT_DATE) < 0 THEN 'EXPIRED'
                    WHEN (pb.expiry_date - CURRENT_DATE) <= 2 THEN 'CRITICAL'
                    WHEN (pb.expiry_date - CURRENT_DATE) <= 5 THEN 'WARNING'
                    ELSE 'FRESH'
                END as risk_tier,
                COALESCE(prom.discount_percent, 0) as active_markdown_pct
            FROM product_batches pb
            JOIN products p ON pb.product_id = p.id
            JOIN categories c ON p.category_id = c.id
            JOIN inventory i ON pb.id = i.batch_id AND $branchClause
            LEFT JOIN promotions prom ON p.id = prom.product_id AND CURRENT_DATE BETWEEN prom.start_date AND prom.end_date
            WHERE i.quantity > 0 AND p.is_perishable = TRUE
            GROUP BY pb.id, pb.batch_number, pb.manufacture_date, pb.expiry_date, p.sku, p.name, c.name, p.uom, pb.unit_cost, p.selling_price, prom.discount_percent
            ORDER BY pb.expiry_date ASC, total_qty DESC
        ");
        Auth::jsonSuccess($stmt->fetchAll());
        break;

    // 9. Wastage & Spoilage Write-Off Summary
    case 'wastage':
        $branchClause = $isAllBranches ? "1=1" : "w.branch_id = $branchId";
        $stmt = $pdo->prepare("
            SELECT 
                w.id, w.logged_at, w.quantity, w.cost_loss, w.reason_code, w.location_type, w.notes,
                p.sku, p.name as product_name, c.name as category_name, pb.batch_number,
                COALESCE(u.full_name, 'System') as logged_by_user, b.name as branch_name
            FROM wastage_logs w
            JOIN products p ON w.product_id = p.id
            JOIN categories c ON p.category_id = c.id
            JOIN product_batches pb ON w.batch_id = pb.id
            LEFT JOIN users u ON w.logged_by = u.id
            JOIN branches b ON w.branch_id = b.id
            WHERE $branchClause AND w.logged_at >= CURRENT_DATE - (INTERVAL '1 day' * CAST(? AS INTEGER))
            ORDER BY w.logged_at DESC
        ");
        $stmt->execute([$days]);
        Auth::jsonSuccess($stmt->fetchAll());
        break;

    // 10. Sales Transactions & Cashier Reconciliation
    case 'sales_reconciliation':
        $branchClause = $isAllBranches ? "1=1" : "s.branch_id = $branchId";
        $stmt = $pdo->prepare("
            SELECT 
                s.id, s.receipt_number, s.sale_time, s.payment_method,
                s.subtotal, s.discount_amount, s.tax_amount, s.total_amount, s.status,
                u.full_name as cashier_name, b.name as branch_name,
                COUNT(si.id) as line_items_count,
                COALESCE(SUM(si.quantity), 0) as total_units_sold
            FROM sales s
            JOIN users u ON s.cashier_id = u.id
            JOIN branches b ON s.branch_id = b.id
            LEFT JOIN sale_items si ON s.id = si.sale_id
            WHERE $branchClause AND s.sale_time >= CURRENT_DATE - (INTERVAL '1 day' * CAST(? AS INTEGER))
            GROUP BY s.id, s.receipt_number, s.sale_time, s.payment_method, s.subtotal, s.discount_amount, s.tax_amount, s.total_amount, s.status, u.full_name, b.name
            ORDER BY s.sale_time DESC
        ");
        $stmt->execute([$days]);
        Auth::jsonSuccess($stmt->fetchAll());
        break;

    // 11. Stocktake Audit & Variance Reconciliation
    case 'stocktake_variance':
        $branchClause = $isAllBranches ? "1=1" : "st.branch_id = $branchId";
        $stmt = $pdo->query("
            SELECT 
                st.count_number, st.count_type, st.status as audit_status, st.started_at,
                p.sku, p.name as product_name, pb.batch_number, sti.location_type,
                sti.system_quantity, sti.counted_quantity, sti.variance_quantity,
                sti.unit_cost, sti.variance_cost, COALESCE(sti.reason_code, 'UNRECONCILED') as reason_code,
                b.name as branch_name
            FROM stocktake_items sti
            JOIN stocktakes st ON sti.stocktake_id = st.id
            JOIN products p ON sti.product_id = p.id
            JOIN product_batches pb ON sti.batch_id = pb.id
            JOIN branches b ON st.branch_id = b.id
            WHERE $branchClause
            ORDER BY st.started_at DESC, sti.id ASC
        ");
        Auth::jsonSuccess($stmt->fetchAll());
        break;

    // 12. Sales Report — summary, daily breakdown, product breakdown, receipts & payment split
    case 'sales_report':
        $branchClause = $isAllBranches ? "1=1" : "s.branch_id = $branchId";
        $dateFrom = $_GET['date_from'] ?? date('Y-m-d', strtotime("-{$days} days"));
        $dateTo   = $_GET['date_to']   ?? date('Y-m-d');

        // Summary row (compute header sums and item profit separately to avoid fan-out)
        $sumHeaderStmt = $pdo->prepare("
            SELECT
                COUNT(s.id)                      AS total_transactions,
                COALESCE(SUM(s.total_amount),0)  AS total_revenue,
                COALESCE(SUM(s.discount_amount),0) AS total_discounts,
                COALESCE(SUM(s.tax_amount),0)    AS total_tax,
                COALESCE(SUM(s.subtotal),0)      AS total_subtotal
            FROM sales s
            WHERE $branchClause
              AND DATE(s.sale_time) BETWEEN ? AND ?
              AND s.status = 'COMPLETED'
        ");
        $sumHeaderStmt->execute([$dateFrom, $dateTo]);
        $summaryHeader = $sumHeaderStmt->fetch();

        $sumItemsStmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(si.quantity),0) AS total_units_sold,
                COALESCE(SUM(si.line_total - (si.quantity * si.unit_cost)),0) AS total_gross_profit
            FROM sale_items si
            JOIN sales s ON si.sale_id = s.id
            WHERE $branchClause
              AND DATE(s.sale_time) BETWEEN ? AND ?
              AND s.status = 'COMPLETED'
        ");
        $sumItemsStmt->execute([$dateFrom, $dateTo]);
        $summaryItems = $sumItemsStmt->fetch();
        $summary = array_merge($summaryHeader, $summaryItems);

        // Daily breakdown (aggregate sales & items separately so revenue isn't multiplied by item lines)
        $dailyStmt = $pdo->prepare("
            SELECT
                d.sale_date,
                d.transactions,
                d.revenue,
                COALESCE(i.units_sold, 0)   AS units_sold,
                COALESCE(i.gross_profit, 0) AS gross_profit
            FROM (
                SELECT
                    DATE(s.sale_time) AS sale_date,
                    COUNT(s.id) AS transactions,
                    COALESCE(SUM(s.total_amount),0) AS revenue
                FROM sales s
                WHERE $branchClause
                  AND DATE(s.sale_time) BETWEEN ? AND ?
                  AND s.status = 'COMPLETED'
                GROUP BY DATE(s.sale_time)
            ) d
            LEFT JOIN (
                SELECT
                    DATE(s.sale_time) AS sale_date,
                    COALESCE(SUM(si.quantity),0) AS units_sold,
                    COALESCE(SUM(si.line_total - (si.quantity * si.unit_cost)),0) AS gross_profit
                FROM sale_items si
                JOIN sales s ON si.sale_id = s.id
                WHERE $branchClause
                  AND DATE(s.sale_time) BETWEEN ? AND ?
                  AND s.status = 'COMPLETED'
                GROUP BY DATE(s.sale_time)
            ) i ON d.sale_date = i.sale_date
            ORDER BY d.sale_date DESC
        ");
        $dailyStmt->execute([$dateFrom, $dateTo, $dateFrom, $dateTo]);
        $daily = $dailyStmt->fetchAll();

        // Per-product breakdown
        $prodStmt = $pdo->prepare("
            SELECT
                p.sku, p.name AS product_name, c.name AS category_name,
                COALESCE(SUM(si.quantity),0)                AS units_sold,
                COALESCE(SUM(si.line_total),0)              AS revenue,
                COALESCE(SUM(si.quantity * si.unit_cost),0) AS cost_of_goods,
                COALESCE(SUM(si.line_total - (si.quantity * si.unit_cost)),0) AS gross_profit,
                CASE WHEN SUM(si.line_total) > 0
                     THEN ROUND((SUM(si.line_total - (si.quantity * si.unit_cost)) / SUM(si.line_total)) * 100, 2)
                     ELSE 0 END AS margin_pct,
                s.payment_method
            FROM sale_items si
            JOIN sales s      ON si.sale_id = s.id
            JOIN products p   ON si.product_id = p.id
            JOIN categories c ON p.category_id = c.id
            WHERE $branchClause
              AND DATE(s.sale_time) BETWEEN ? AND ?
              AND s.status = 'COMPLETED'
            GROUP BY p.sku, p.name, c.name, s.payment_method
            ORDER BY revenue DESC
        ");
        $prodStmt->execute([$dateFrom, $dateTo]);
        $products = $prodStmt->fetchAll();

        // Payment method split
        $payStmt = $pdo->prepare("
            SELECT s.payment_method,
                   COUNT(*)                        AS transactions,
                   COALESCE(SUM(s.total_amount),0) AS total
            FROM sales s
            WHERE $branchClause
              AND DATE(s.sale_time) BETWEEN ? AND ?
              AND s.status = 'COMPLETED'
            GROUP BY s.payment_method
            ORDER BY total DESC
        ");
        $payStmt->execute([$dateFrom, $dateTo]);
        $paymentMethods = $payStmt->fetchAll();

        Auth::jsonSuccess([
            'summary'         => $summary,
            'daily'           => $daily,
            'products'        => $products,
            'payment_methods' => $paymentMethods,
            'date_from'       => $dateFrom,
            'date_to'         => $dateTo
        ]);
        break;

    // 13. Purchases Report — Goods Received Notes (GRNs), Purchase Orders, Products & Suppliers
    case 'purchases_report':
        $branchClause = $isAllBranches ? "1=1" : "g.branch_id = $branchId";
        $dateFrom = $_GET['date_from'] ?? date('Y-m-d', strtotime("-{$days} days"));
        $dateTo   = $_GET['date_to']   ?? date('Y-m-d');

        // Summary
        $sumStmt = $pdo->prepare("
            SELECT
                COUNT(DISTINCT g.id)                                   AS total_grns,
                COALESCE(SUM(gi.quantity_received),0)                  AS total_units_received,
                COALESCE(SUM(gi.quantity_received * gi.unit_cost),0)   AS total_purchase_value
            FROM goods_received_notes g
            JOIN goods_received_items gi ON g.id = gi.grn_id
            WHERE $branchClause
              AND DATE(g.received_date) BETWEEN ? AND ?
        ");
        $sumStmt->execute([$dateFrom, $dateTo]);
        $summary = $sumStmt->fetch();

        // Per-GRN list
        $grnStmt = $pdo->prepare("
            SELECT
                g.id AS grn_id, g.grn_number, g.received_date AS received_at,
                g.invoice_number, g.notes,
                COALESCE(po.status, 'RECEIVED') AS status,
                COALESCE(po.po_number, 'Direct GRN') AS po_number,
                s.name AS supplier_name, b.name AS branch_name,
                COALESCE(u.full_name, 'System') AS received_by,
                COUNT(gi.id)                                         AS line_items,
                COALESCE(SUM(gi.quantity_received),0)                AS total_qty,
                COALESCE(SUM(gi.quantity_received * gi.unit_cost),0) AS total_value
            FROM goods_received_notes g
            JOIN suppliers s         ON g.supplier_id = s.id
            JOIN branches b          ON g.branch_id   = b.id
            LEFT JOIN users u        ON g.received_by = u.id
            LEFT JOIN purchase_orders po ON g.purchase_order_id = po.id
            JOIN goods_received_items gi ON g.id = gi.grn_id
            WHERE $branchClause
              AND DATE(g.received_date) BETWEEN ? AND ?
            GROUP BY g.id, g.grn_number, g.received_date, g.invoice_number, g.notes,
                     po.status, po.po_number, s.name, b.name, u.full_name
            ORDER BY g.received_date DESC
        ");
        $grnStmt->execute([$dateFrom, $dateTo]);
        $grns = $grnStmt->fetchAll();

        // Per-product received
        $prodStmt = $pdo->prepare("
            SELECT
                p.sku, p.name AS product_name, c.name AS category_name,
                s.name AS supplier_name,
                COALESCE(SUM(gi.quantity_received),0)                AS total_received,
                COALESCE(MIN(gi.unit_cost),0)                        AS min_unit_cost,
                COALESCE(MAX(gi.unit_cost),0)                        AS max_unit_cost,
                COALESCE(AVG(gi.unit_cost),0)                        AS avg_unit_cost,
                COALESCE(SUM(gi.quantity_received * gi.unit_cost),0) AS total_cost
            FROM goods_received_items gi
            JOIN goods_received_notes g ON gi.grn_id     = g.id
            JOIN products p             ON gi.product_id = p.id
            JOIN categories c           ON p.category_id = c.id
            JOIN suppliers s            ON g.supplier_id = s.id
            WHERE $branchClause
              AND DATE(g.received_date) BETWEEN ? AND ?
            GROUP BY p.sku, p.name, c.name, s.name
            ORDER BY total_cost DESC
        ");
        $prodStmt->execute([$dateFrom, $dateTo]);
        $products = $prodStmt->fetchAll();

        // Per-supplier summary
        $suppStmt = $pdo->prepare("
            SELECT
                s.name AS supplier_name,
                COUNT(DISTINCT g.id)                                 AS grn_count,
                COALESCE(SUM(gi.quantity_received),0)                AS total_units,
                COALESCE(SUM(gi.quantity_received * gi.unit_cost),0) AS total_spend
            FROM goods_received_notes g
            JOIN suppliers s             ON g.supplier_id = s.id
            JOIN goods_received_items gi ON g.id = gi.grn_id
            WHERE $branchClause
              AND DATE(g.received_date) BETWEEN ? AND ?
            GROUP BY s.name
            ORDER BY total_spend DESC
        ");
        $suppStmt->execute([$dateFrom, $dateTo]);
        $suppliers = $suppStmt->fetchAll();

        Auth::jsonSuccess([
            'summary'   => $summary,
            'grns'      => $grns,
            'products'  => $products,
            'suppliers' => $suppliers,
            'date_from' => $dateFrom,
            'date_to'   => $dateTo
        ]);
        break;

    // 14. Branch Monitor — overview of all branches using the system & their activity counts
    case 'branch_monitor':
        Auth::requireRole(Auth::ROLE_ADMIN, Auth::ROLE_MANAGER);
        $stmt = $pdo->query("
            SELECT
                b.id, b.code, b.name, b.address, b.phone, b.is_active, b.created_at,
                COALESCE(u_agg.staff_count, 0)         AS staff_count,
                COALESCE(inv_agg.sku_count, 0)         AS sku_count,
                COALESCE(inv_agg.total_units, 0)       AS total_units,
                COALESCE(inv_agg.stock_value, 0)       AS stock_value,
                COALESCE(s_agg.sales_count, 0)         AS sales_count,
                COALESCE(s_agg.sales_revenue, 0)       AS sales_revenue,
                s_agg.last_sale_at,
                COALESCE(g_agg.grn_count, 0)           AS grn_count,
                g_agg.last_grn_at,
                COALESCE(po_agg.po_count, 0)           AS po_count,
                COALESCE(sm_agg.movement_count, 0)     AS movement_count,
                sm_agg.last_movement_at
            FROM branches b
            LEFT JOIN (
                SELECT branch_id, COUNT(*) AS staff_count
                FROM users
                WHERE is_active = TRUE AND branch_id IS NOT NULL
                GROUP BY branch_id
            ) u_agg ON b.id = u_agg.branch_id
            LEFT JOIN (
                SELECT i.branch_id,
                       COUNT(DISTINCT CASE WHEN i.quantity > 0 THEN i.product_id END) AS sku_count,
                       COALESCE(SUM(i.quantity), 0) AS total_units,
                       COALESCE(SUM(i.quantity * pb.unit_cost), 0) AS stock_value
                FROM inventory i
                JOIN product_batches pb ON i.batch_id = pb.id
                GROUP BY i.branch_id
            ) inv_agg ON b.id = inv_agg.branch_id
            LEFT JOIN (
                SELECT branch_id,
                       COUNT(*) AS sales_count,
                       COALESCE(SUM(total_amount), 0) AS sales_revenue,
                       MAX(sale_time) AS last_sale_at
                FROM sales
                WHERE status = 'COMPLETED'
                GROUP BY branch_id
            ) s_agg ON b.id = s_agg.branch_id
            LEFT JOIN (
                SELECT branch_id,
                       COUNT(*) AS grn_count,
                       MAX(received_date) AS last_grn_at
                FROM goods_received_notes
                GROUP BY branch_id
            ) g_agg ON b.id = g_agg.branch_id
            LEFT JOIN (
                SELECT branch_id, COUNT(*) AS po_count
                FROM purchase_orders
                GROUP BY branch_id
            ) po_agg ON b.id = po_agg.branch_id
            LEFT JOIN (
                SELECT branch_id,
                       COUNT(*) AS movement_count,
                       MAX(created_at) AS last_movement_at
                FROM stock_movements
                GROUP BY branch_id
            ) sm_agg ON b.id = sm_agg.branch_id
            ORDER BY b.id ASC
        ");
        $branches = $stmt->fetchAll();

        foreach ($branches as &$br) {
            $dates = array_filter([$br['last_sale_at'], $br['last_grn_at'], $br['last_movement_at']]);
            $br['last_activity_at'] = !empty($dates) ? max($dates) : null;
            $hasRecords = ((int)$br['sales_count'] > 0) || ((int)$br['grn_count'] > 0) || ((int)$br['movement_count'] > 0) || ((float)$br['total_units'] > 0);
            $br['using_system'] = ((bool)$br['is_active']) && ($hasRecords || (int)$br['staff_count'] > 0);
        }

        Auth::jsonSuccess($branches);
        break;

    // 15. Branch Records Drilldown — detailed records for a specific branch
    case 'branch_records':
        Auth::requireRole(Auth::ROLE_ADMIN, Auth::ROLE_MANAGER);
        $targetBranchId = (int)($_GET['target_branch_id'] ?? $branchId);
        if ($targetBranchId <= 0) {
            Auth::jsonError('Valid branch ID is required.');
        }

        $bStmt = $pdo->prepare("SELECT id, code, name, address, phone, is_active FROM branches WHERE id = ?");
        $bStmt->execute([$targetBranchId]);
        $branchInfo = $bStmt->fetch();
        if (!$branchInfo) {
            Auth::jsonError('Branch not found.', 404);
        }

        // Recent Sales
        $salesStmt = $pdo->prepare("
            SELECT s.id, s.receipt_number, s.sale_time, s.total_amount, s.payment_method, s.status,
                   COALESCE(u.full_name, 'System') AS cashier_name
            FROM sales s
            LEFT JOIN users u ON s.cashier_id = u.id
            WHERE s.branch_id = ?
            ORDER BY s.sale_time DESC
            LIMIT 50
        ");
        $salesStmt->execute([$targetBranchId]);

        // Recent GRNs / Purchases
        $grnStmt = $pdo->prepare("
            SELECT g.id, g.grn_number, g.received_date, g.invoice_number,
                   s.name AS supplier_name,
                   COALESCE(u.full_name, 'System') AS received_by,
                   COALESCE(SUM(gi.quantity_received), 0) AS total_qty,
                   COALESCE(SUM(gi.quantity_received * gi.unit_cost), 0) AS total_value
            FROM goods_received_notes g
            JOIN suppliers s ON g.supplier_id = s.id
            LEFT JOIN users u ON g.received_by = u.id
            LEFT JOIN goods_received_items gi ON g.id = gi.grn_id
            WHERE g.branch_id = ?
            GROUP BY g.id, g.grn_number, g.received_date, g.invoice_number, s.name, u.full_name
            ORDER BY g.received_date DESC
            LIMIT 50
        ");
        $grnStmt->execute([$targetBranchId]);

        // Current Inventory
        $invStmt = $pdo->prepare("
            SELECT p.sku, p.name AS product_name, p.uom, c.name AS category_name,
                   COALESCE(SUM(CASE WHEN i.location_type = 'SHELF' THEN i.quantity ELSE 0 END), 0) AS shelf_qty,
                   COALESCE(SUM(CASE WHEN i.location_type = 'BACKROOM' THEN i.quantity ELSE 0 END), 0) AS backroom_qty,
                   COALESCE(SUM(i.quantity), 0) AS total_qty,
                   COALESCE(SUM(i.quantity * pb.unit_cost), 0) AS cost_value
            FROM inventory i
            JOIN products p ON i.product_id = p.id
            JOIN categories c ON p.category_id = c.id
            JOIN product_batches pb ON i.batch_id = pb.id
            WHERE i.branch_id = ? AND i.quantity > 0
            GROUP BY p.id, p.sku, p.name, p.uom, c.name
            ORDER BY cost_value DESC
        ");
        $invStmt->execute([$targetBranchId]);

        // Recent Stock Movements
        $movStmt = $pdo->prepare("
            SELECT sm.created_at, p.name AS product_name, p.sku, sm.location_type,
                   sm.movement_type, sm.reference_id, sm.quantity_before, sm.quantity_change, sm.quantity_after,
                   COALESCE(u.full_name, 'System') AS user_name
            FROM stock_movements sm
            JOIN products p ON sm.product_id = p.id
            LEFT JOIN users u ON sm.user_id = u.id
            WHERE sm.branch_id = ?
            ORDER BY sm.created_at DESC
            LIMIT 50
        ");
        $movStmt->execute([$targetBranchId]);

        // Assigned Staff
        $staffStmt = $pdo->prepare("
            SELECT u.id, u.full_name, u.username, u.email, r.name AS role_name, u.is_active
            FROM users u
            JOIN roles r ON u.role_id = r.id
            WHERE u.branch_id = ?
            ORDER BY r.id ASC, u.full_name ASC
        ");
        $staffStmt->execute([$targetBranchId]);

        Auth::jsonSuccess([
            'branch'    => $branchInfo,
            'sales'     => $salesStmt->fetchAll(),
            'grns'      => $grnStmt->fetchAll(),
            'inventory' => $invStmt->fetchAll(),
            'movements' => $movStmt->fetchAll(),
            'staff'     => $staffStmt->fetchAll()
        ]);
        break;

    default:
        Auth::jsonError('Invalid report action.');
}
