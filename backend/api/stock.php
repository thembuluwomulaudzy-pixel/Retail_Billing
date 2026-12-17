<?php
// =====================================================================
// TC LIMITED - Real-Time Stock Tracking & Shelf Replenishment API
// =====================================================================

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/firebase.php';
require_once dirname(__DIR__, 2) . '/config/auth.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = Database::getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// Helper: ensure products.image_url supports Data URLs (TEXT) on existing databases
function ensureImageColumnText(PDO $pdo): void {
    try {
        $maxLen = $pdo->query("
            SELECT character_maximum_length
            FROM information_schema.columns
            WHERE table_schema = 'public' AND table_name = 'products' AND column_name = 'image_url'
        ")->fetchColumn();
        if ($maxLen !== false && $maxLen !== null) {
            $pdo->exec("ALTER TABLE products ALTER COLUMN image_url TYPE TEXT");
        }
    } catch (Throwable $e) {
        // Ignore if already altered or lacking privileges
    }
}

function sanitizeImageUrl(?string $raw): ?string {
    $val = trim((string)$raw);
    if ($val === '') return null;
    if (preg_match('/^data:image\/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+\/=]+$/i', $val)) {
        return $val;
    }
    if (preg_match('/^https?:\/\/\S+$/i', $val)) {
        return $val;
    }
    return null;
}

// 1. Multi-branch comparison matrix
if ($action === 'matrix') {
    $eanFile = dirname(__DIR__, 2) . '/database/add_ean13_catalog.php';
    if (file_exists($eanFile)) {
        require_once $eanFile;
        if (function_exists('seedEan13CatalogProducts')) {
            seedEan13CatalogProducts($pdo);
        }
    }
    $stmt = $pdo->query("
        SELECT 
            p.id as product_id, p.sku, p.barcode, p.name, p.uom, p.reorder_point, p.selling_price, p.cost_price, p.image_url,
            c.name as category_name,
            COALESCE(SUM(CASE WHEN i.branch_id = 1 AND i.location_type = 'SHELF' THEN i.quantity ELSE 0 END), 0) as br1_shelf,
            COALESCE(SUM(CASE WHEN i.branch_id = 1 AND i.location_type = 'BACKROOM' THEN i.quantity ELSE 0 END), 0) as br1_backroom,
            COALESCE(SUM(CASE WHEN i.branch_id = 1 THEN i.quantity ELSE 0 END), 0) as br1_total,
            COALESCE(SUM(CASE WHEN i.branch_id = 2 AND i.location_type = 'SHELF' THEN i.quantity ELSE 0 END), 0) as br2_shelf,
            COALESCE(SUM(CASE WHEN i.branch_id = 2 AND i.location_type = 'BACKROOM' THEN i.quantity ELSE 0 END), 0) as br2_backroom,
            COALESCE(SUM(CASE WHEN i.branch_id = 2 THEN i.quantity ELSE 0 END), 0) as br2_total,
            COALESCE(SUM(CASE WHEN i.branch_id = 3 THEN i.quantity ELSE 0 END), 0) as br3_total,
            COALESCE(SUM(i.quantity), 0) as company_total
        FROM products p
        JOIN categories c ON p.category_id = c.id
        LEFT JOIN inventory i ON p.id = i.product_id
        WHERE p.is_active = TRUE
        GROUP BY p.id, p.sku, p.barcode, p.name, p.uom, p.reorder_point, p.selling_price, p.cost_price, p.image_url, c.name
        ORDER BY p.name ASC
    ");
    Auth::jsonSuccess($stmt->fetchAll());
}

// 2. Batch Breakdown for a specific product
if ($action === 'batches') {
    $productId = (int)($_GET['product_id'] ?? 0);
    $branchId = (int)($_GET['branch_id'] ?? $_SESSION['branch_id'] ?? 1);

    if (!$productId) {
        Auth::jsonError('Product ID is required.');
    }

    $stmt = $pdo->prepare("
        SELECT 
            pb.id as batch_id, pb.batch_number, pb.manufacture_date, pb.expiry_date,
            pb.unit_cost, pb.status as batch_status,
            s.name as supplier_name,
            COALESCE(SUM(CASE WHEN i.location_type = 'SHELF' THEN i.quantity ELSE 0 END), 0) as shelf_quantity,
            COALESCE(SUM(CASE WHEN i.location_type = 'BACKROOM' THEN i.quantity ELSE 0 END), 0) as backroom_quantity,
            COALESCE(SUM(i.quantity), 0) as total_quantity,
            (pb.expiry_date - CURRENT_DATE) as days_to_expiry
        FROM product_batches pb
        LEFT JOIN suppliers s ON pb.supplier_id = s.id
        LEFT JOIN inventory i ON pb.id = i.batch_id AND i.branch_id = ?
        WHERE pb.product_id = ?
        GROUP BY pb.id, pb.batch_number, pb.manufacture_date, pb.expiry_date, pb.unit_cost, pb.status, s.name
        ORDER BY pb.expiry_date ASC
    ");
    $stmt->execute([$branchId, $productId]);
    Auth::jsonSuccess($stmt->fetchAll());
}

// 3. Shelf Replenishment (Move stock from Backroom to Shelf)
if ($action === 'replenish') {
    Auth::requireRole(Auth::ROLE_ADMIN, Auth::ROLE_MANAGER, Auth::ROLE_STOREKEEPER);
    $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;

    $branchId = (int)($data['branch_id'] ?? $_SESSION['branch_id'] ?? 1);
    $productId = (int)($data['product_id'] ?? 0);
    $batchId = (int)($data['batch_id'] ?? 0);
    $qty = (float)($data['quantity'] ?? 0);
    $userId = Auth::user()['id'] ?? 1;

    if (!$productId || !$batchId || $qty <= 0) {
        Auth::jsonError('Invalid replenishment details. Product, Batch, and positive Quantity are required.');
    }

    $pdo->beginTransaction();
    try {
        // Check backroom inventory
        $stmtChk = $pdo->prepare("
            SELECT quantity FROM inventory 
            WHERE branch_id = ? AND product_id = ? AND batch_id = ? AND location_type = 'BACKROOM'
            FOR UPDATE
        ");
        $stmtChk->execute([$branchId, $productId, $batchId]);
        $currentBackroom = (float)($stmtChk->fetchColumn() ?: 0);

        if ($currentBackroom < $qty) {
            $pdo->rollBack();
            Auth::jsonError("Insufficient backroom stock. Available: {$currentBackroom}, Requested: {$qty}");
        }

        // Deduct from BACKROOM
        $stmtDec = $pdo->prepare("
            UPDATE inventory 
            SET quantity = quantity - ?, updated_at = CURRENT_TIMESTAMP
            WHERE branch_id = ? AND product_id = ? AND batch_id = ? AND location_type = 'BACKROOM'
        ");
        $stmtDec->execute([$qty, $branchId, $productId, $batchId]);

        // Add to SHELF (UPSERT)
        $stmtInc = $pdo->prepare("
            INSERT INTO inventory (branch_id, location_type, product_id, batch_id, quantity, updated_at)
            VALUES (?, 'SHELF', ?, ?, ?, CURRENT_TIMESTAMP)
            ON CONFLICT (branch_id, location_type, product_id, batch_id)
            DO UPDATE SET quantity = inventory.quantity + EXCLUDED.quantity, updated_at = CURRENT_TIMESTAMP
        ");
        $stmtInc->execute([$branchId, $productId, $batchId, $qty]);

        // Get unit cost for audit
        $costStmt = $pdo->prepare("SELECT unit_cost FROM product_batches WHERE id = ?");
        $costStmt->execute([$batchId]);
        $unitCost = (float)$costStmt->fetchColumn();

        // Audit Trail
        Database::logStockMovement(
            $pdo, $branchId, $productId, $batchId, 'BACKROOM', 'SHELF_REPLENISH',
            'REPLENISH', $currentBackroom, -$qty, $currentBackroom - $qty, $unitCost, $userId,
            "Replenished {$qty} units from Backroom to Sales Shelf"
        );

        $pdo->commit();

        // Broadcast to Firebase
        FirebaseService::broadcast('STOCK_UPDATE', [
            'action' => 'SHELF_REPLENISH',
            'product_id' => $productId,
            'batch_id' => $batchId,
            'branch_id' => $branchId,
            'quantity' => $qty
        ]);

        Auth::jsonSuccess(null, "Successfully replenished {$qty} units to the sales shelf!");
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        Auth::jsonError('Replenishment failed: ' . $e->getMessage());
    }
}

// 3b. Add Stock to Existing Product (Managers & Admins)
if ($action === 'add_stock') {
    Auth::requireRole(Auth::ROLE_ADMIN, Auth::ROLE_MANAGER);
    $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;

    $branchId = (int)($data['branch_id'] ?? $_SESSION['branch_id'] ?? 1);
    $productId = (int)($data['product_id'] ?? 0);
    $locationType = strtoupper(trim($data['location_type'] ?? 'SHELF'));
    if (!in_array($locationType, ['SHELF', 'BACKROOM'], true)) {
        $locationType = 'SHELF';
    }
    $qty = (float)($data['quantity'] ?? 0);
    $batchNumber = trim($data['batch_number'] ?? '');
    $expiryDate = trim($data['expiry_date'] ?? '');
    $notes = trim($data['notes'] ?? 'Manager manual stock addition');
    $imageUrl = sanitizeImageUrl($data['image_url'] ?? null);
    $currentUser = Auth::user();
    $userId = !empty($currentUser['id']) ? (int)$currentUser['id'] : null;

    if (!$productId || $qty <= 0) {
        Auth::jsonError('Please select a product and enter a positive quantity.');
    }

    if ($imageUrl !== null) {
        ensureImageColumnText($pdo);
    }

    $pdo->beginTransaction();
    try {
        $pStmt = $pdo->prepare("SELECT id, name, cost_price, shelf_life_days FROM products WHERE id = ? AND is_active = TRUE");
        $pStmt->execute([$productId]);
        $product = $pStmt->fetch();
        if (!$product) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            Auth::jsonError('Selected product was not found.');
        }

        if ($imageUrl !== null) {
            $imgStmt = $pdo->prepare("UPDATE products SET image_url = ? WHERE id = ?");
            $imgStmt->execute([$imageUrl, $productId]);
        }

        if (isset($data['selling_price']) && $data['selling_price'] !== '' && (float)$data['selling_price'] > 0) {
            $spStmt = $pdo->prepare("UPDATE products SET selling_price = ? WHERE id = ?");
            $spStmt->execute([(float)$data['selling_price'], $productId]);
        }

        $unitCost = isset($data['unit_cost']) && $data['unit_cost'] !== ''
            ? (float)$data['unit_cost']
            : (float)$product['cost_price'];
        if (!$batchNumber) {
            $batchNumber = 'LOT-' . date('Ymd') . '-P' . $productId . '-' . strtoupper(substr(uniqid(), -3));
        }
        if (!$expiryDate) {
            $days = max(1, (int)($product['shelf_life_days'] ?: 30));
            $expiryDate = date('Y-m-d', strtotime("+{$days} days"));
        }

        // Create or update batch
        $stmtBatch = $pdo->prepare("
            INSERT INTO product_batches (product_id, batch_number, manufacture_date, expiry_date, unit_cost, status)
            VALUES (?, ?, CURRENT_DATE, ?, ?, 'ACTIVE')
            ON CONFLICT (product_id, batch_number)
            DO UPDATE SET expiry_date = EXCLUDED.expiry_date, unit_cost = EXCLUDED.unit_cost
            RETURNING id
        ");
        $stmtBatch->execute([$productId, $batchNumber, $expiryDate, $unitCost]);
        $batchId = (int)$stmtBatch->fetchColumn();

        // Check existing inventory qty for audit log
        $chkInv = $pdo->prepare("
            SELECT quantity FROM inventory
            WHERE branch_id = ? AND location_type = ? AND product_id = ? AND batch_id = ?
            FOR UPDATE
        ");
        $chkInv->execute([$branchId, $locationType, $productId, $batchId]);
        $qtyBefore = (float)($chkInv->fetchColumn() ?: 0);

        // Upsert inventory
        $stmtInv = $pdo->prepare("
            INSERT INTO inventory (branch_id, location_type, product_id, batch_id, quantity, updated_at)
            VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
            ON CONFLICT (branch_id, location_type, product_id, batch_id)
            DO UPDATE SET quantity = inventory.quantity + EXCLUDED.quantity, updated_at = CURRENT_TIMESTAMP
        ");
        $stmtInv->execute([$branchId, $locationType, $productId, $batchId, $qty]);

        Database::logStockMovement(
            $pdo, $branchId, $productId, $batchId, $locationType, 'STOCK_ADD',
            $batchNumber, $qtyBefore, $qty, $qtyBefore + $qty, $unitCost, $userId,
            $notes
        );

        $pdo->commit();

        FirebaseService::broadcast('STOCK_UPDATE', [
            'action' => 'STOCK_ADD',
            'product_id' => $productId,
            'batch_id' => $batchId,
            'branch_id' => $branchId,
            'quantity' => $qty
        ]);

        Auth::jsonSuccess([
            'product_id' => $productId,
            'batch_id' => $batchId,
            'batch_number' => $batchNumber,
            'quantity_added' => $qty
        ], "Added {$qty} units of {$product['name']} to {$locationType} (Batch {$batchNumber}).");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            try { $pdo->rollBack(); } catch (Throwable $ignored) {}
        }
        Auth::jsonError('Failed to add stock: ' . $e->getMessage());
    }
}

// 3c. Create Brand-New Product with Initial Stock (Managers & Admins)
if ($action === 'add_new_product_stock') {
    Auth::requireRole(Auth::ROLE_ADMIN, Auth::ROLE_MANAGER);
    $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;

    $branchId = (int)($data['branch_id'] ?? $_SESSION['branch_id'] ?? 1);
    $categoryId = (int)($data['category_id'] ?? 0);
    $sku = strtoupper(trim($data['sku'] ?? ''));
    $barcode = trim($data['barcode'] ?? '');
    $name = trim($data['name'] ?? '');
    if (!$sku) {
        $sku = 'SKU-' . strtoupper(substr(uniqid(), -6));
    }
    $uom = trim($data['uom'] ?? 'unit') ?: 'unit';
    $isPerish = !empty($data['is_perishable']) ? 'true' : 'false';
    $costPrice = (float)($data['cost_price'] ?? 0);
    $sellingPrice = (float)($data['selling_price'] ?? 0);
    $reorderPoint = (int)($data['reorder_point'] ?? 10);

    $initialQty = (float)($data['quantity'] ?? 0);
    $locationType = strtoupper(trim($data['location_type'] ?? 'SHELF'));
    if (!in_array($locationType, ['SHELF', 'BACKROOM'], true)) {
        $locationType = 'SHELF';
    }
    $batchNumber = trim($data['batch_number'] ?? '');
    $expiryDate = trim($data['expiry_date'] ?? '');
    $imageUrl = sanitizeImageUrl($data['image_url'] ?? null);

    $currentUser = Auth::user();
    $userId = !empty($currentUser['id']) ? (int)$currentUser['id'] : null;

    if (!$categoryId || !$barcode || !$name) {
        Auth::jsonError('Category, Barcode, and Product Name are required.');
    }
    if ($sellingPrice <= 0) {
        Auth::jsonError('Selling price must be greater than 0.');
    }

    if ($imageUrl !== null) {
        ensureImageColumnText($pdo);
    }

    $pdo->beginTransaction();
    try {
        $chk = $pdo->prepare("SELECT id FROM products WHERE sku = ? OR barcode = ?");
        $chk->execute([$sku, $barcode]);
        if ($chk->fetch()) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            Auth::jsonError('A product with this SKU or Barcode already exists.');
        }

        $shelfLife = $isPerish === 'true' ? 14 : 365;
        $stmtProd = $pdo->prepare("
            INSERT INTO products
            (category_id, sku, barcode, name, uom, is_perishable, cost_price, selling_price, reorder_point, min_stock_level, max_stock_level, shelf_life_days, alert_before_expiry_days, image_url)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            RETURNING id
        ");
        $stmtProd->execute([
            $categoryId, $sku, $barcode, $name, $uom, $isPerish,
            $costPrice, $sellingPrice, $reorderPoint, max(1, intdiv($reorderPoint, 2)), max(50, $reorderPoint * 4),
            $shelfLife, $isPerish === 'true' ? 3 : 30, $imageUrl
        ]);
        $productId = (int)$stmtProd->fetchColumn();

        if ($initialQty > 0) {
            if (!$batchNumber) {
                $batchNumber = 'LOT-' . date('Ymd') . '-P' . $productId;
            }
            if (!$expiryDate) {
                $expiryDate = date('Y-m-d', strtotime("+{$shelfLife} days"));
            }

            $stmtBatch = $pdo->prepare("
                INSERT INTO product_batches (product_id, batch_number, manufacture_date, expiry_date, unit_cost, status)
                VALUES (?, ?, CURRENT_DATE, ?, ?, 'ACTIVE')
                RETURNING id
            ");
            $stmtBatch->execute([$productId, $batchNumber, $expiryDate, $costPrice]);
            $batchId = (int)$stmtBatch->fetchColumn();

            $stmtInv = $pdo->prepare("
                INSERT INTO inventory (branch_id, location_type, product_id, batch_id, quantity, updated_at)
                VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
            ");
            $stmtInv->execute([$branchId, $locationType, $productId, $batchId, $initialQty]);

            Database::logStockMovement(
                $pdo, $branchId, $productId, $batchId, $locationType, 'STOCK_ADD',
                $batchNumber, 0, $initialQty, $initialQty, $costPrice, $userId,
                "Initial stock added with new product {$name}"
            );
        }

        $pdo->commit();

        FirebaseService::broadcast('STOCK_UPDATE', [
            'action' => 'NEW_PRODUCT_STOCK',
            'product_id' => $productId,
            'branch_id' => $branchId,
            'quantity' => $initialQty
        ]);

        Auth::jsonSuccess([
            'product_id' => $productId,
            'name' => $name,
            'sku' => $sku,
            'quantity_added' => $initialQty
        ], "Created product '{$name}' and added {$initialQty} {$uom} to {$locationType}.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            try { $pdo->rollBack(); } catch (Throwable $ignored) {}
        }
        Auth::jsonError('Failed to create product & stock: ' . $e->getMessage());
    }
}

// 3d. Delete Stock / Archive Product from Stock Matrix (Managers & Admins)
if ($action === 'delete_stock') {
    Auth::requireRole(Auth::ROLE_ADMIN, Auth::ROLE_MANAGER);
    $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;

    $productId = (int)($data['product_id'] ?? $_GET['product_id'] ?? 0);
    $currentUser = Auth::user();
    $userId = !empty($currentUser['id']) ? (int)$currentUser['id'] : null;

    if (!$productId) {
        Auth::jsonError('Product ID is required.');
    }

    $pdo->beginTransaction();
    try {
        $pStmt = $pdo->prepare("SELECT id, name, cost_price FROM products WHERE id = ? AND is_active = TRUE FOR UPDATE");
        $pStmt->execute([$productId]);
        $product = $pStmt->fetch();
        if (!$product) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            Auth::jsonError('Product not found or already deleted.', 404);
        }

        // Log audit movement for any remaining stock before clearing inventory
        $invStmt = $pdo->prepare("
            SELECT i.branch_id, i.batch_id, i.location_type, i.quantity, COALESCE(pb.unit_cost, ?) as unit_cost
            FROM inventory i
            LEFT JOIN product_batches pb ON i.batch_id = pb.id
            WHERE i.product_id = ? AND i.quantity > 0
            FOR UPDATE OF i
        ");
        $invStmt->execute([(float)$product['cost_price'], $productId]);
        $invRows = $invStmt->fetchAll();

        foreach ($invRows as $row) {
            $qty = (float)$row['quantity'];
            Database::logStockMovement(
                $pdo,
                (int)$row['branch_id'],
                $productId,
                (int)$row['batch_id'],
                $row['location_type'],
                'STOCK_DELETE',
                'MATRIX-DEL',
                $qty,
                -$qty,
                0,
                (float)$row['unit_cost'],
                $userId,
                "Stock deleted from Stock Matrix for {$product['name']}"
            );
        }

        // Clear inventory rows and deactivate product so historical sales/GRN foreign keys stay intact
        $delInv = $pdo->prepare("DELETE FROM inventory WHERE product_id = ?");
        $delInv->execute([$productId]);

        $archProd = $pdo->prepare("UPDATE products SET is_active = FALSE WHERE id = ?");
        $archProd->execute([$productId]);

        $pdo->commit();

        FirebaseService::broadcast('STOCK_UPDATE', [
            'action' => 'STOCK_DELETE',
            'product_id' => $productId
        ]);

        Auth::jsonSuccess(['product_id' => $productId], "Deleted '{$product['name']}' from Stock Matrix.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            try { $pdo->rollBack(); } catch (Throwable $ignored) {}
        }
        Auth::jsonError('Failed to delete stock: ' . $e->getMessage());
    }
}

// 3e. Update Selling Price of an Existing Product from Stock Matrix (Managers & Admins)
if ($action === 'update_price') {
    Auth::requireRole(Auth::ROLE_ADMIN, Auth::ROLE_MANAGER);
    $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;

    $productId = (int)($data['product_id'] ?? 0);
    $sellingPrice = (float)($data['selling_price'] ?? 0);

    if (!$productId || $sellingPrice <= 0) {
        Auth::jsonError('Valid product ID and selling price (> 0) are required.');
    }

    $stmt = $pdo->prepare("UPDATE products SET selling_price = ? WHERE id = ? AND is_active = TRUE RETURNING name");
    $stmt->execute([$sellingPrice, $productId]);
    $name = $stmt->fetchColumn();
    if (!$name) {
        Auth::jsonError('Product not found.', 404);
    }

    Auth::jsonSuccess([
        'product_id' => $productId,
        'selling_price' => $sellingPrice
    ], "Updated selling price for '{$name}' to $" . number_format($sellingPrice, 2) . ".");
}

// 4. Default: Real-time stock summary for active branch
$branchId = (int)($_GET['branch_id'] ?? $_SESSION['branch_id'] ?? 1);
$categoryId = !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null;

$sql = "
    SELECT 
        p.id as product_id, p.sku, p.barcode, p.name, p.uom, p.cost_price, p.selling_price,
        p.reorder_point, p.min_stock_level, p.max_stock_level, p.is_perishable,
        c.name as category_name,
        COALESCE(SUM(CASE WHEN i.location_type = 'SHELF' THEN i.quantity ELSE 0 END), 0) as shelf_quantity,
        COALESCE(SUM(CASE WHEN i.location_type = 'BACKROOM' THEN i.quantity ELSE 0 END), 0) as backroom_quantity,
        COALESCE(SUM(i.quantity), 0) as total_quantity,
        COUNT(DISTINCT pb.id) as batch_count,
        MIN(pb.expiry_date) as earliest_expiry
    FROM products p
    JOIN categories c ON p.category_id = c.id
    LEFT JOIN inventory i ON p.id = i.product_id AND i.branch_id = ?
    LEFT JOIN product_batches pb ON i.batch_id = pb.id AND i.quantity > 0
    WHERE p.is_active = TRUE
";
$params = [$branchId];

if ($categoryId) {
    $sql .= " AND p.category_id = ?";
    $params[] = $categoryId;
}

$sql .= " GROUP BY p.id, c.name ORDER BY p.name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

Auth::jsonSuccess($rows);
