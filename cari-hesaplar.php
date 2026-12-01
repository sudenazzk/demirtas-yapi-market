<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();

$user = currentUser();

$canView = hasPermission($pdo, 'accounts.view');

$canManage = hasPermission($pdo, 'accounts.manage');

if (!$canView) {
    http_response_code(403);
    exit('Bu sayfayı görüntüleme yetkiniz bulunmuyor.');
}

$search = trim($_GET['search'] ?? '');
$type = $_GET['type'] ?? '';
$status = $_GET['status'] ?? 'active';

$sql = "SELECT
            account_id,
            account_code,
            account_name,
            account_type,
            tax_number,
            phone,
            email,
            province,
            district,
            is_active
        FROM accounts
        WHERE 1=1";

$params = [];

if ($search !== '') {
    $sql .= " AND (
        account_name LIKE :search1
        OR account_code LIKE :search2
        OR phone LIKE :search3
        OR tax_number LIKE :search4
    )";

    $term = '%' . $search . '%';

    $params['search1'] = $term;
    $params['search2'] = $term;
    $params['search3'] = $term;
    $params['search4'] = $term;
}

$allowedTypes = ['customer', 'supplier', 'both', 'unknown'];

if (in_array($type, $allowedTypes, true)) {
    $sql .= " AND account_type = :type";
    $params['type'] = $type;
}

if ($status === 'active') {
    $sql .= " AND is_active = 1";
} elseif ($status === 'passive') {
    $sql .= " AND is_active = 0";
}

$sql .= " ORDER BY account_name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Toplam cari sayıları
$totalAccounts = (int)$pdo->query(
    "SELECT COUNT(*) FROM accounts"
)->fetchColumn();

$activeAccounts = (int)$pdo->query(
    "SELECT COUNT(*) FROM accounts WHERE is_active = 1"
)->fetchColumn();

$customerAccounts = (int)$pdo->query(
    "SELECT COUNT(*) FROM accounts
     WHERE account_type IN ('customer', 'both')
     AND is_active = 1"
)->fetchColumn();

$supplierAccounts = (int)$pdo->query(
    "SELECT COUNT(*) FROM accounts
     WHERE account_type IN ('supplier', 'both')
     AND is_active = 1"
)->fetchColumn();

$typeNames = [
    'customer' => 'Müşteri',
    'supplier' => 'Tedarikçi',
    'both' => 'Müşteri / Tedarikçi',
    'unknown' => 'Belirtilmemiş'
];

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Cari Hesaplar | YapıRota</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f3f5f9;
            font-family: Arial, sans-serif;
            color: #263238;
        }

        header {
            background: #17365d;
            color: white;
            padding: 20px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        header a {
            color: white;
            text-decoration: none;
            font-size: 14px;
        }

        .container {
            max-width: 1250px;
            margin: 30px auto;
            padding: 0 20px;
        }

        h1 {
            color: #17365d;
        }

        .subtitle {
            color: #718096;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 15px;
            margin: 25px 0;
        }

        .card {
            background: white;
            padding: 20px;
            border-radius: 9px;
            box-shadow: 0 2px 10px #00000008;
        }

        .card small {
            color: #718096;
        }

        .number {
            display: block;
            font-size: 28px;
            font-weight: bold;
            color: #17365d;
            margin-top: 10px;
        }

        .filter {
            background: white;
            padding: 20px;
            border-radius: 9px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        input,
        select {
            padding: 11px;
            border: 1px solid #d7dce5;
            border-radius: 6px;
            font-size: 14px;
        }

        input {
            flex: 1;
            min-width: 180px;
        }

        button,
        .add-button {
            background: #17365d;
            color: white;
            border: none;
            padding: 11px 17px;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            font-size: 14px;
        }

        .table-box {
            background: white;
            border-radius: 9px;
            padding: 18px;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        th,
        td {
            padding: 13px 10px;
            border-bottom: 1px solid #edf0f4;
            text-align: left;
            font-size: 13px;
        }

        th {
            color: #718096;
            background: #f8fafc;
        }

        .badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 5px;
            background: #eaf1fa;
            color: #245b91;
            font-size: 12px;
        }

        .passive {
            background: #fceaea;
            color: #a33;
        }

        .back {
            display: inline-block;
            margin-bottom: 15px;
            color: #2872b8;
            text-decoration: none;
        }

        .empty {
            text-align: center;
            padding: 30px;
            color: #718096;
        }
    </style>
</head>

<body>

    <header>
        <strong>YapıRota | Cari Hesap Yönetimi</strong>
        <a href="index.php">← Yönetim Paneline Dön</a>
    </header>

    <main class="container">

        <a class="back" href="index.php">← Ana Sayfa</a>

        <h1>Cari Hesaplar</h1>

        <p class="subtitle">
            Müşteri ve tedarikçi kayıtlarını buradan görüntüleyebilirsiniz.
        </p>
        <?php if ($canManage): ?>

            <a class="add-button" href="cari-ekle.php">
                + Yeni Cari Hesap Ekle
            </a>

        <?php endif; ?>

        <?php if (isset($_GET['created']) && $_GET['created'] === '1'): ?>

            <p style="background:#e5f6eb; color:#246b3b; padding:12px; border-radius:6px;">
                Cari hesap başarıyla oluşturuldu.
            </p>

        <?php endif; ?>

        <section class="stats">

            <div class="card">
                <small>Toplam Cari</small>
                <span class="number"><?= $totalAccounts ?></span>
            </div>

            <div class="card">
                <small>Aktif Cari</small>
                <span class="number"><?= $activeAccounts ?></span>
            </div>

            <div class="card">
                <small>Müşteri</small>
                <span class="number"><?= $customerAccounts ?></span>
            </div>

            <div class="card">
                <small>Tedarikçi</small>
                <span class="number"><?= $supplierAccounts ?></span>
            </div>

        </section>

        <form method="GET" class="filter">

            <input
                type="text"
                name="search"
                placeholder="Cari adı, kodu, telefon veya vergi no ara..."
                value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">

            <select name="type">
                <option value="">Tüm Cari Türleri</option>

                <option value="customer" <?= $type === 'customer' ? 'selected' : '' ?>>
                    Müşteri
                </option>

                <option value="supplier" <?= $type === 'supplier' ? 'selected' : '' ?>>
                    Tedarikçi
                </option>

                <option value="both" <?= $type === 'both' ? 'selected' : '' ?>>
                    Müşteri / Tedarikçi
                </option>

                <option value="unknown" <?= $type === 'unknown' ? 'selected' : '' ?>>
                    Belirtilmemiş
                </option>
            </select>

            <select name="status">
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>
                    Aktifler
                </option>

                <option value="passive" <?= $status === 'passive' ? 'selected' : '' ?>>
                    Pasifler
                </option>

                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>
                    Tümü
                </option>
            </select>

            <button type="submit">Ara / Filtrele</button>

        </form>

        <section class="table-box">

            <h3>Cari Kayıt Listesi (<?= count($accounts) ?> kayıt)</h3>

            <?php if ($accounts): ?>

                <table>

                    <thead>
                        <tr>
                            <th>Cari Kodu</th>
                            <th>Cari Ünvanı</th>
                            <th>Tür</th>
                            <th>Telefon</th>
                            <th>E-posta</th>
                            <th>İl / İlçe</th>
                            <th>Durum</th>
                            <th>İşlem</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($accounts as $account): ?>

                            <tr>

                                <td>
                                    <?= htmlspecialchars($account['account_code'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($account['account_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= htmlspecialchars(
                                        $typeNames[$account['account_type']] ?? 'Bilinmiyor',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($account['phone'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($account['email'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars(
                                        trim(($account['province'] ?? '') . ' / ' . ($account['district'] ?? ''), ' /') ?: '-',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </td>

                                <td>
                                    <?php if ((int)$account['is_active'] === 1): ?>
                                        <span class="badge">Aktif</span>
                                    <?php else: ?>
                                        <span class="badge passive">Pasif</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="cari-detay.php?id=<?= (int)$account['account_id'] ?>">
                                        Detay
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">
                    Arama kriterlerine uygun cari hesap bulunamadı.
                </div>

            <?php endif; ?>

        </section>

    </main>

</body>

</html>