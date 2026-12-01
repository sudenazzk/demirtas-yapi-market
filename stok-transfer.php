<?php

declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
requirePermission($pdo, 'warehouses.view');
requirePermission($pdo, 'stock.view');
requirePermission($pdo, 'stock.manage');

$user = currentUser();
$userId = (int)($user['user_id'] ?? 0);

$message = '';
$error = '';

// Aktif depoları getir.
$warehouses = $pdo->query("
    SELECT warehouse_id, warehouse_name
    FROM warehouses
    WHERE is_active = 1
    ORDER BY warehouse_name
")->fetchAll(PDO::FETCH_ASSOC);

// Aktif ürünleri getir.
$products = $pdo->query("
    SELECT product_id, product_code, product_name
    FROM products
    WHERE is_active = 1
    ORDER BY product_name
")->fetchAll(PDO::FETCH_ASSOC);

// Depo bazında mevcut stokları hesapla.
$stockSql = "
    SELECT
        sm.warehouse_id,
        sm.product_id,
        SUM(
            CASE
                WHEN sm.movement_type IN ('opening', 'receipt', 'transfer_in')
                    THEN sm.quantity
                WHEN sm.movement_type IN ('issue', 'transfer_out')
                    THEN -sm.quantity
                ELSE 0
            END
        ) AS current_stock
    FROM stock_movements sm
    GROUP BY sm.warehouse_id, sm.product_id
";

$stockRows = $pdo->query($stockSql)->fetchAll(PDO::FETCH_ASSOC);

$stockMap = [];

foreach ($stockRows as $stock) {
    $stockMap[$stock['warehouse_id'] . '_' . $stock['product_id']] = (float)$stock['current_stock'];
}

// Transfer kaydetme işlemi.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            throw new RuntimeException('Güvenlik doğrulaması başarısız.');
        }

        $sourceWarehouse = (int)($_POST['source_warehouse'] ?? 0);
        $targetWarehouse = (int)($_POST['target_warehouse'] ?? 0);
        $productId = (int)($_POST['product_id'] ?? 0);
        $quantity = (float)str_replace(',', '.', trim($_POST['quantity'] ?? '0'));
        $movementDate = trim($_POST['movement_date'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if (
            $sourceWarehouse <= 0 ||
            $targetWarehouse <= 0 ||
            $productId <= 0
        ) {
            throw new RuntimeException('Lütfen depo ve ürün seçiniz.');
        }

        if ($sourceWarehouse === $targetWarehouse) {
            throw new RuntimeException('Kaynak ve hedef depo aynı olamaz.');
        }

        if (!is_finite($quantity) || $quantity <= 0) {
            throw new RuntimeException('Transfer miktarı sıfırdan büyük olmalıdır.');
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $movementDate)) {
            throw new RuntimeException('Geçerli bir işlem tarihi giriniz.');
        }

        $dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $movementDate);

        if (!$dateObject || $dateObject->format('Y-m-d') !== $movementDate) {
            throw new RuntimeException('İşlem tarihi geçersiz.');
        }

        if (mb_strlen($description) > 255) {
            throw new RuntimeException('Açıklama en fazla 255 karakter olabilir.');
        }

        // Seçilen depo ve ürünlerin aktif olduğunu doğrula.
        $check = $pdo->prepare("
            SELECT COUNT(*)
            FROM warehouses
            WHERE warehouse_id IN (?, ?)
              AND is_active = 1
        ");
        $check->execute([$sourceWarehouse, $targetWarehouse]);

        if ((int)$check->fetchColumn() !== 2) {
            throw new RuntimeException('Seçilen depolardan biri geçersiz.');
        }

        $productCheck = $pdo->prepare("
            SELECT COUNT(*)
            FROM products
            WHERE product_id = ?
              AND is_active = 1
        ");
        $productCheck->execute([$productId]);

        if ((int)$productCheck->fetchColumn() !== 1) {
            throw new RuntimeException('Seçilen ürün bulunamadı veya pasif.');
        }

        // Miktarı üç ondalık basamakla sınırla.
        $quantity = round($quantity, 3);

        if ($quantity <= 0) {
            throw new RuntimeException('Transfer miktarı geçersiz.');
        }

        $pdo->beginTransaction();

        // Aynı ürün için eş zamanlı transferleri sıraya al.
        $lock = $pdo->prepare("
            SELECT product_id
            FROM products
            WHERE product_id = ?
            FOR UPDATE
        ");
        $lock->execute([$productId]);

        // Kaynak depodaki güncel stoku yeniden hesapla.
        $stockCheck = $pdo->prepare("
            SELECT COALESCE(SUM(
                CASE
                    WHEN movement_type IN ('opening', 'receipt', 'transfer_in')
                        THEN quantity
                    WHEN movement_type IN ('issue', 'transfer_out')
                        THEN -quantity
                    ELSE 0
                END
            ), 0)
            FROM stock_movements
            WHERE warehouse_id = ?
              AND product_id = ?
        ");

        $stockCheck->execute([$sourceWarehouse, $productId]);
        $availableStock = (float)$stockCheck->fetchColumn();

        if ($availableStock + 0.000001 < $quantity) {
            throw new RuntimeException(
                'Yetersiz stok! Kaynak depoda mevcut miktar: ' .
                    number_format($availableStock, 3, ',', '.')
            );
        }

        $productStmt = $pdo->prepare("
            SELECT product_name
            FROM products
            WHERE product_id = ?
        ");
        $productStmt->execute([$productId]);
        $productName = $productStmt->fetchColumn();

        $sourceStmt = $pdo->prepare("
            SELECT warehouse_name
            FROM warehouses
            WHERE warehouse_id = ?
        ");
        $sourceStmt->execute([$sourceWarehouse]);
        $sourceName = $sourceStmt->fetchColumn();

        $targetStmt = $pdo->prepare("
            SELECT warehouse_name
            FROM warehouses
            WHERE warehouse_id = ?
        ");
        $targetStmt->execute([$targetWarehouse]);
        $targetName = $targetStmt->fetchColumn();

        $transferDescription = $description !== ''
            ? $description
            : 'Depolar arası stok transferi';

        // Aynı transferin iki hareketini ilişkilendiren ortak kod.
        $transferCode = 'TRF-' . bin2hex(random_bytes(12));

        $movementDescription =
            $transferDescription . ' [' . $transferCode . ']';

        $insert = $pdo->prepare("
            INSERT INTO stock_movements (
                product_id,
                warehouse_id,
                movement_type,
                quantity,
                movement_date,
                description,
                source_key,
                created_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        // Kaynak depodan çıkış.
        $insert->execute([
            $productId,
            $sourceWarehouse,
            'transfer_out',
            $quantity,
            $movementDate,
            $movementDescription . ' | Hedef: ' . $targetName,
            $transferCode . '-OUT',
            $userId
        ]);

        // Hedef depoya giriş.
        $insert->execute([
            $productId,
            $targetWarehouse,
            'transfer_in',
            $quantity,
            $movementDate,
            $movementDescription . ' | Kaynak: ' . $sourceName,
            $transferCode . '-IN',
            $userId
        ]);

        // Denetim kaydı.
        $audit = $pdo->prepare("
            INSERT INTO audit_logs (
                user_id,
                action_type,
                table_name,
                record_id,
                old_values,
                new_values,
                description,
                ip_address,
                created_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        $audit->execute([
            $userId ?: null,
            'INSERT',
            'stock_movements',
            null,
            null,
            json_encode([
                'transfer_code' => $transferCode,
                'product_id' => $productId,
                'source_warehouse' => $sourceWarehouse,
                'target_warehouse' => $targetWarehouse,
                'quantity' => $quantity
            ], JSON_UNESCAPED_UNICODE),
            'Depolar arası stok transferi: ' . $productName,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

        $pdo->commit();

        header('Location: stok-transfer.php?success=1');
        exit;
    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $exception->getMessage();
    }
}

if (isset($_GET['success'])) {
    $message = 'Stok transferi başarıyla kaydedildi.';
}

// Son transfer hareketleri.
$history = $pdo->query("
    SELECT
        sm.movement_id,
        sm.movement_type,
        sm.quantity,
        sm.movement_date,
        sm.description,
        p.product_name,
        p.product_code,
        w.warehouse_name
    FROM stock_movements sm
    INNER JOIN products p ON p.product_id = sm.product_id
    INNER JOIN warehouses w ON w.warehouse_id = sm.warehouse_id
    WHERE sm.movement_type IN ('transfer_in', 'transfer_out')
    ORDER BY sm.movement_id DESC
    LIMIT 30
")->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stok Transferi | YapıRota ERP</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            background: #f4f6fa;
            color: #263445;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 1150px;
            margin: auto;
        }

        h1 {
            margin-bottom: 8px;
        }

        .subtitle {
            color: #687789;
            margin-bottom: 25px;
        }

        .panel {
            display: block !important;
            visibility: visible !important;
            opacity: 1 !important;
            background: white;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, .05);
        }

        .form-grid {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            visibility: visible !important;
            opacity: 1 !important;
        }

        .form-grid>div {
            display: block !important;
            visibility: visible !important;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-weight: bold;
            font-size: 14px;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #d8dee8;
            border-radius: 6px;
            font-size: 14px;
        }

        textarea {
            resize: vertical;
        }

        .full {
            grid-column: 1 / -1;
        }

        button {
            background: #263b59;
            color: white;
            border: none;
            border-radius: 6px;
            padding: 13px 20px;
            cursor: pointer;
            font-size: 15px;
        }

        button:hover {
            background: #192b43;
        }

        .success,
        .error {
            padding: 14px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .success {
            background: #e8f7ed;
            color: #247a50;
        }

        .error {
            background: #fdecec;
            color: #b52b2b;
        }

        .buttons {
            margin-bottom: 20px;
        }

        .buttons a {
            display: inline-block;
            padding: 10px 15px;
            border-radius: 6px;
            background: #263b59;
            color: white;
            text-decoration: none;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th,
        td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #edf0f4;
            font-size: 14px;
        }

        th {
            background: #f8fafc;
            color: #687789;
        }

        .in {
            color: #247a50;
            font-weight: bold;
        }

        .out {
            color: #c0392b;
            font-weight: bold;
        }

        @media(max-width: 700px) {
            body {
                padding: 15px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .full {
                grid-column: auto;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <p style="color:red;font-size:24px;">TEST: HTML DEVREYE GİRDİ</p>
        <div class="buttons">
            <a href="index.php">← Ana Sayfa</a>
        </div>

        <h1>Depolar Arası Stok Transferi</h1>
        <p class="subtitle">
            Ürünleri bir depodan diğerine güvenli şekilde aktarın.
        </p>

        <?php if ($message): ?>
            <div class="success"><?= e($message) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endif; ?>

        <div class="panel">
            <h3>Yeni Transfer Oluştur</h3>
            <p style="color:red; font-size:24px;">
                Depo sayısı: <?= count($warehouses) ?>
                <br>
                Ürün sayısı: <?= count($products) ?>
            </p>
            <div style="background:yellow; padding:20px; color:black;">
                FORM ALANI BAŞLIYOR
            </div>
            <form method="POST">
                <div style="background:#fff3cd; color:#000; padding:20px; border:3px solid red;">
                    <h2>STOK TRANSFER TESTİ</h2>

                    <label>Kaynak Depo</label>
                    <select name="test_source">
                        <option>Depo seçiniz</option>
                        <option>MERKEZ</option>
                        <option>OSB</option>
                    </select>

                    <br><br>

                    <label>Hedef Depo</label>
                    <select name="test_target">
                        <option>Depo seçiniz</option>
                        <option>MERKEZ</option>
                        <option>OSB</option>
                    </select>
                </div>
                <p style="background:lightgreen; padding:15px;">
                    FORMUN İÇİNE GİRDİK
                </p>

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrfToken()) ?>">
                <p style="color:red;">
                    Depo sayısı: <?= count($warehouses) ?><br>
                    Ürün sayısı: <?= count($products) ?>
                </p>
                <div style="display:block !important; visibility:visible !important; opacity:1 !important; color:#263445 !important; background:#ffffff !important; padding:20px !important; border:2px solid blue !important;">

                    <div>
                        <label>Kaynak Depo</label>
                        <select name="source_warehouse" required>
                            <option value="">Depo seçiniz</option>

                            <?php foreach ($warehouses as $warehouse): ?>
                                <option value="<?= (int)$warehouse['warehouse_id'] ?>">
                                    <?= e($warehouse['warehouse_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label>Hedef Depo</label>
                        <select name="target_warehouse" required>
                            <option value="">Depo seçiniz</option>

                            <?php foreach ($warehouses as $warehouse): ?>
                                <option value="<?= (int)$warehouse['warehouse_id'] ?>">
                                    <?= e($warehouse['warehouse_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="full">
                        <label>Ürün</label>
                        <select name="product_id" required>
                            <option value="">Ürün seçiniz</option>

                            <?php foreach ($products as $product): ?>
                                <option value="<?= (int)$product['product_id'] ?>">
                                    <?= e($product['product_code'] ?: '-') ?>
                                    - <?= e($product['product_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label>Transfer Miktarı</label>
                        <input
                            type="number"
                            name="quantity"
                            min="0.001"
                            step="0.001"
                            required
                            placeholder="Örn: 10">
                    </div>

                    <div>
                        <label>Transfer Tarihi</label>
                        <input
                            type="date"
                            name="movement_date"
                            value="<?= date('Y-m-d') ?>"
                            required>
                    </div>

                    <div class="full">
                        <label>Açıklama</label>
                        <textarea
                            name="description"
                            rows="3"
                            maxlength="255"
                            placeholder="Transfer açıklaması..."></textarea>
                    </div>

                    <div class="full">
                        <button type="submit">
                            Transferi Kaydet
                        </button>
                    </div>

                </div>
            </form>
        </div>

        <div class="panel">
            <h3>Son Stok Transferleri</h3>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Ürün Kodu</th>
                            <th>Ürün</th>
                            <th>Depo</th>
                            <th>Hareket</th>
                            <th>Miktar</th>
                            <th>Tarih</th>
                            <th>Açıklama</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (empty($history)): ?>

                            <tr>
                                <td colspan="7">Henüz transfer hareketi bulunmuyor.</td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($history as $item): ?>
                                <tr>
                                    <td><?= e($item['product_code'] ?: '-') ?></td>
                                    <td><?= e($item['product_name']) ?></td>
                                    <td><?= e($item['warehouse_name']) ?></td>

                                    <td class="<?= $item['movement_type'] === 'transfer_in' ? 'in' : 'out' ?>">
                                        <?= $item['movement_type'] === 'transfer_in'
                                            ? 'Transfer Girişi'
                                            : 'Transfer Çıkışı' ?>
                                    </td>

                                    <td><?= number_format((float)$item['quantity'], 3, ',', '.') ?></td>
                                    <td><?= e($item['movement_date']) ?></td>
                                    <td><?= e($item['description']) ?></td>
                                </tr>
                            <?php endforeach; ?>

                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</body>

</html>