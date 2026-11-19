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
            LEFT JOIN sales s ON si.sale_id = s.id AND $branchClause AND s.sale_time >= CURRENT_DATE - (INTERVAL '1 day' * ?)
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
            WHERE $branchClause AND w.logged_at >= CURRENT_DATE - (INTERVAL '1 day' * ?)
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
            WHERE $branchClause AND s.sale_time >= CURRENT_DATE - (INTERVAL '1 day' * ?)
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

    default:
        Auth::jsonError('Invalid report action.');
}
