<?php
// =====================================================================
// TC LIMITED - Zimbabwe / Southern Africa EAN-13 Product Catalog Extension
// Idempotent: safe to run on existing local & Vercel/Neon databases.
// =====================================================================

function seedEan13CatalogProducts(PDO $pdo): int {
    // Fast check: if the last product already exists, skip immediately
    $exists = $pdo->query("SELECT 1 FROM products WHERE barcode = '5000267014203' LIMIT 1")->fetchColumn();
    if ($exists) {
        return 0;
    }

    // Ensure Alcohol & Spirits category exists
    $pdo->exec("
        INSERT INTO categories (name, code, default_tax_rate, shelf_life_days_default)
        VALUES ('Alcohol & Spirits', 'ALC', 15.00, 365)
        ON CONFLICT (code) DO NOTHING
    ");

    // Fetch category IDs by code
    $catRows = $pdo->query("SELECT code, id FROM categories")->fetchAll(PDO::FETCH_KEY_PAIR);
    $pantryId = (int)($catRows['PANT'] ?? 5);
    $bevId    = (int)($catRows['BEV']  ?? 6);
    $bakeryId = (int)($catRows['BAKE'] ?? 3);
    $alcId    = (int)($catRows['ALC']  ?? $bevId);

    // [category_id, sku, barcode, name, uom, is_perishable, cost_price, selling_price, reorder_point, shelf_life_days]
    $items = [
        // Section 1: Confectionery, Drinks, Bread & Pantry
        [$pantryId, 'ZIM-001', '6009880571761', 'Golf Biscuits (Confectionery)', 'pack', false, 0.85, 1.30, 25, 180],
        [$bevId,    'ZIM-002', '5449000262417', 'Mazoe Orange Crush (2 L)', 'unit', false, 2.60, 3.60, 20, 180],
        [$bevId,    'ZIM-003', '6009880793709', 'Aquaclear Still Water (500 ml)', 'unit', false, 0.30, 0.55, 40, 365],
        [$bevId,    'ZIM-004', '5449000664723', 'Fanta Grape Soft Drink (440 ml)', 'can', false, 0.65, 1.00, 30, 180],
        [$bakeryId, 'ZIM-005', '6454267038988', 'Mr. Sinkwa Whole Grain Bread', 'unit', true, 0.95, 1.35, 20, 5],
        [$bevId,    'ZIM-006', '6009694633116', 'Dragon Energy Drink Red (500 ml)', 'can', false, 0.90, 1.40, 25, 180],
        [$pantryId, 'ZIM-007', '6009711463580', "Monty's Baked Beans (410 g)", 'can', false, 0.80, 1.25, 25, 730],

        // Section 2: Mealie Meal (Maize Meal) & Roller Meal
        [$pantryId, 'ZIM-008', '6009650901013', 'Pearlenta Roller Meal (10 kg)', 'pack', false, 5.80, 7.50, 15, 180],
        [$pantryId, 'ZIM-009', '6009650901020', 'Pearlenta Roller Meal (5 kg)', 'pack', false, 3.10, 4.20, 20, 180],
        [$pantryId, 'ZIM-010', '6009650901037', 'Pearlenta Super Refined Meal (10 kg)', 'pack', false, 6.40, 8.20, 15, 180],
        [$pantryId, 'ZIM-011', '6009650901051', 'Red Seal Roller Meal (10 kg)', 'pack', false, 5.70, 7.40, 15, 180],
        [$pantryId, 'ZIM-012', '6009650901068', 'Red Seal Roller Meal (20 kg)', 'pack', false, 10.80, 13.90, 10, 180],
        [$pantryId, 'ZIM-013', '6009684101019', 'Mega Roller Meal (10 kg)', 'pack', false, 5.50, 7.10, 15, 180],
        [$pantryId, 'ZIM-014', '6009684101026', 'Mega Super Refined Mealie Meal (10 kg)', 'pack', false, 6.10, 7.90, 15, 180],
        [$pantryId, 'ZIM-015', '6009675201016', 'Chibataura Roller Meal (10 kg)', 'pack', false, 5.60, 7.25, 15, 180],

        // Section 3: Non-Alcoholic Drinks, Sodas, Juices, Water
        [$bevId,    'ZIM-020', '5449000000996', 'Coca-Cola Original Taste (330 ml Can)', 'can', false, 0.55, 0.85, 40, 180],
        [$bevId,    'ZIM-021', '5449000054227', 'Coca-Cola Original Taste (2 L PET)', 'unit', false, 1.45, 2.15, 30, 180],
        [$bevId,    'ZIM-022', '5449000011527', 'Sprite Lemon-Lime Soda (440 ml)', 'can', false, 0.65, 1.00, 30, 180],
        [$bevId,    'ZIM-023', '5449000017888', 'Fanta Orange Soft Drink (440 ml)', 'can', false, 0.65, 1.00, 30, 180],
        [$bevId,    'ZIM-024', '6009880791019', 'Pepsi Cola (500 ml PET)', 'unit', false, 0.60, 0.95, 30, 180],
        [$bevId,    'ZIM-025', '6009880791149', 'Mirinda Orange / Fruity (500 ml PET)', 'unit', false, 0.60, 0.95, 25, 180],
        [$bevId,    'ZIM-026', '6009880791286', '7UP Lemon-Lime (500 ml PET)', 'unit', false, 0.60, 0.95, 25, 180],
        [$bevId,    'ZIM-027', '5449000262554', 'Mazoe Blackberry Syrup (2 L)', 'unit', false, 2.65, 3.65, 15, 180],
        [$bevId,    'ZIM-028', '5449000262691', 'Mazoe Cream Soda Syrup (2 L)', 'unit', false, 2.65, 3.65, 15, 180],
        [$bevId,    'ZIM-029', '5449000180117', 'Minute Maid Pulpy Orange (400 ml)', 'unit', false, 0.75, 1.15, 25, 120],
        [$bevId,    'ZIM-030', '6001240200018', 'Ceres 100% Apple Fruit Juice (1 L)', 'unit', false, 1.50, 2.25, 20, 180],
        [$bevId,    'ZIM-031', '6001240200148', 'Liqui-Fruit Red Grape Juice (1 L)', 'unit', false, 1.55, 2.30, 20, 180],
        [$bevId,    'ZIM-032', '6009608495113', 'Dairibord Pfuko Udiwo Maheu (500 ml)', 'unit', true, 0.60, 0.95, 25, 14],
        [$bevId,    'ZIM-033', '6009608495243', 'Dairibord Cascade Fruit Drink (500 ml)', 'unit', false, 0.55, 0.90, 25, 60],
        [$bevId,    'ZIM-034', '6009694633246', 'Switch Energy Drink Original (440 ml)', 'can', false, 0.85, 1.30, 25, 180],
        [$bevId,    'ZIM-035', '9002490100070', 'Red Bull Energy Drink (250 ml Can)', 'can', false, 1.30, 1.95, 25, 365],
        [$bevId,    'ZIM-036', '5449000131805', 'Powerade Mountain Blast (500 ml)', 'unit', false, 0.95, 1.45, 20, 180],
        [$bevId,    'ZIM-037', '5449000046512', 'Bonaqua Still Mineral Water (500 ml)', 'unit', false, 0.35, 0.60, 40, 365],

        // Section 4: Alcohol Products
        [$alcId,    'ZIM-061', '6009601100113', 'Castle Lager (340 ml Can / 375 ml)', 'can', false, 0.90, 1.35, 30, 270],
        [$alcId,    'ZIM-062', '6009601100229', 'Zambezi Lager (340 ml / 750 ml)', 'unit', false, 0.95, 1.45, 30, 270],
        [$alcId,    'ZIM-063', '6009601100359', "Bohlinger's Lager (340 ml Can)", 'can', false, 0.90, 1.35, 25, 270],
        [$alcId,    'ZIM-064', '6009601100489', 'Black Label Carling Beer (340 ml Can)', 'can', false, 0.95, 1.45, 30, 270],
        [$alcId,    'ZIM-065', '6009601102100', 'Chibuku Super Shake-Shake (1.25 L)', 'unit', true, 0.90, 1.40, 25, 14],
        [$alcId,    'ZIM-066', '6001108001421', 'Savanna Dry Premium Cider (330 ml)', 'unit', false, 1.30, 1.95, 24, 365],
        [$alcId,    'ZIM-067', '6001108002558', 'Hunters Gold Cider (330 ml Bottle)', 'unit', false, 1.25, 1.90, 24, 365],
        [$alcId,    'ZIM-068', '6001108011901', 'Nederburg Baronne Red Wine (750 ml)', 'unit', false, 7.50, 10.90, 10, 1095],
        [$alcId,    'ZIM-069', '6001108014223', 'Four Cousins Natural Sweet Rosé (750 ml)', 'unit', false, 5.20, 7.80, 12, 730],
        [$alcId,    'ZIM-070', '6009612400110', 'Viceroys 5-Year Old Brandy (750 ml)', 'unit', false, 9.50, 13.50, 8, 1825],
        [$alcId,    'ZIM-071', '6009612400349', "Gilbey's London Dry Gin (750 ml)", 'unit', false, 9.00, 12.90, 8, 1825],
        [$alcId,    'ZIM-072', '5000267014203', 'Johnnie Walker Red Label Whisky (750 ml)', 'unit', false, 16.50, 22.90, 6, 1825],
    ];

    $stmtProd = $pdo->prepare("
        INSERT INTO products
        (category_id, sku, barcode, name, uom, is_perishable, cost_price, selling_price, reorder_point, min_stock_level, max_stock_level, shelf_life_days, alert_before_expiry_days)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT (barcode) DO NOTHING
        RETURNING id
    ");

    $stmtFindByBarcode = $pdo->prepare("SELECT id FROM products WHERE barcode = ? LIMIT 1");

    $stmtBatch = $pdo->prepare("
        INSERT INTO product_batches (product_id, batch_number, manufacture_date, expiry_date, unit_cost, status)
        VALUES (?, ?, CURRENT_DATE, ?, ?, 'ACTIVE')
        ON CONFLICT (product_id, batch_number) DO NOTHING
        RETURNING id
    ");

    $stmtInv = $pdo->prepare("
        INSERT INTO inventory (branch_id, location_type, product_id, batch_id, quantity, updated_at)
        VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
        ON CONFLICT (branch_id, location_type, product_id, batch_id) DO NOTHING
    ");

    $insertedCount = 0;
    foreach ($items as $it) {
        [$catId, $sku, $barcode, $name, $uom, $isPerish, $cost, $price, $reorder, $shelfLife] = $it;
        $stmtProd->execute([
            $catId,
            $sku,
            $barcode,
            $name,
            $uom,
            $isPerish ? 'true' : 'false',
            $cost,
            $price,
            $reorder,
            max(2, intdiv($reorder, 2)),
            max(60, $reorder * 4),
            $shelfLife,
            $isPerish ? 3 : 30
        ]);
        $prodId = $stmtProd->fetchColumn();
        if (!$prodId) {
            continue; // Already existed
        }
        $prodId = (int)$prodId;
        $insertedCount++;

        $batchNo = 'LOT-CAT-' . $sku;
        $expDate = date('Y-m-d', strtotime("+{$shelfLife} days"));
        $stmtBatch->execute([$prodId, $batchNo, $expDate, $cost]);
        $batchId = (int)$stmtBatch->fetchColumn();
        if ($batchId > 0) {
            // Seed initial stock on Branch 1 & Branch 2 so products are immediately ready at POS & Stock Matrix
            $stmtInv->execute([1, 'SHELF', $prodId, $batchId, 24]);
            $stmtInv->execute([1, 'BACKROOM', $prodId, $batchId, 30]);
            $stmtInv->execute([2, 'SHELF', $prodId, $batchId, 16]);
            $stmtInv->execute([2, 'BACKROOM', $prodId, $batchId, 20]);
        }
    }

    return $insertedCount;
}
