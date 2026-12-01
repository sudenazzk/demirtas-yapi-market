<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();

$user = currentUser();

// Kullanıcının yetkileri
$canViewDashboard = hasPermission($pdo, 'dashboard.view');
$canViewUsers = hasPermission($pdo, 'users.view') || hasPermission($pdo, 'users.manage');
$canViewAccounts = hasPermission($pdo, 'accounts.view');
$canViewProducts = hasPermission($pdo, 'products.view') || hasPermission($pdo, 'products.manage');
$canViewStock = hasPermission($pdo, 'stock.view') || hasPermission($pdo, 'stock.manage');
$canViewWarehouses = hasPermission($pdo, 'warehouses.view');
$canViewDemoRequests = hasPermission($pdo, 'demo_requests.view');

// Sayı sorgulama fonksiyonu
function getCount(PDO $pdo, string $table): int
{
    $allowedTables = [
        'users',
        'roles',
        'permissions',
        'accounts',
        'products',
        'warehouses',
        'stock_movements',
        'demo_requests'
    ];

    if (!in_array($table, $allowedTables, true)) {
        return 0;
    }

    return (int)$pdo->query(
        "SELECT COUNT(*) FROM `$table`"
    )->fetchColumn();
}

// İstatistikler
$userCount = $canViewUsers ? getCount($pdo, 'users') : null;

$roleCount = $canViewUsers ? getCount($pdo, 'roles') : null;

$permissionCount = $canViewUsers ? getCount($pdo, 'permissions') : null;

$accountCount = $canViewAccounts ? getCount($pdo, 'accounts') : null;

$productCount = $canViewProducts ? getCount($pdo, 'products') : null;

$warehouseCount = $canViewWarehouses ? getCount($pdo, 'warehouses') : null;

$stockMovementCount = $canViewStock ? getCount($pdo, 'stock_movements') : null;

$totalDemoRequests = null;
$newDemoRequests = null;

if ($canViewDemoRequests) {
    $totalDemoRequests = getCount($pdo, 'demo_requests');

    $stmt = $pdo->query(
        "SELECT COUNT(*) FROM demo_requests WHERE status = 'new'"
    );

    $newDemoRequests = (int)$stmt->fetchColumn();
}

$today = date('Y-m-d');
$in30Days = date('Y-m-d', strtotime('+30 days'));
$dailySales = 0.0;
$dailyCollections = 0.0;
$overdueReceivables = 0.0;
$cashForecast30 = 0.0;
$topProfitableProduct = 'Veri yok';

if ($canViewDashboard) {
    $dailySales = (float)$pdo->query(
        "SELECT COALESCE(SUM(grand_total),0) FROM sales_invoices WHERE invoice_date='$today' AND status<> 'cancelled'"
    )->fetchColumn();
    $dailyCollections = (float)$pdo->query(
        "SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date='$today' AND status IN ('received','cleared')"
    )->fetchColumn();
    $overdueReceivables = (float)$pdo->query(
        "SELECT COALESCE(SUM(grand_total),0) FROM sales_invoices WHERE due_date < '$today' AND status IN ('issued','partially_paid')"
    )->fetchColumn();
    $cashForecast30 = (float)$pdo->query(
        "SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_method='check' AND due_date BETWEEN '$today' AND '$in30Days' AND status='pending'"
    )->fetchColumn();
    $openInvoiceForecast = (float)$pdo->query(
        "SELECT COALESCE(SUM(grand_total),0) FROM sales_invoices WHERE due_date BETWEEN '$today' AND '$in30Days' AND status IN ('issued','partially_paid')"
    )->fetchColumn();
    $cashForecast30 += $openInvoiceForecast;

    $profitRow = $pdo->query(
        "SELECT p.product_name,
                SUM((l.unit_price-p.purchase_price)*l.quantity) AS gross_profit
         FROM sales_invoice_lines l
         JOIN products p ON p.product_id=l.product_id
         WHERE p.purchase_price IS NOT NULL
         GROUP BY p.product_id,p.product_name
         ORDER BY gross_profit DESC
         LIMIT 1"
    )->fetch(PDO::FETCH_ASSOC);
    if ($profitRow) {
        $topProfitableProduct = $profitRow['product_name'];
    }
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>YapıRota ERP | Yönetim Paneli</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f3f5f9;
            color: #263238;
        }

        .topbar {
            background: #17365d;
            color: white;
            padding: 18px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .brand {
            font-size: 23px;
            font-weight: bold;
        }

        .brand small {
            display: block;
            font-size: 11px;
            font-weight: normal;
            color: #cbd7e6;
            margin-top: 4px;
        }

        .user-info {
            text-align: right;
            font-size: 14px;
        }

        .logout button {
            background: #ffffff;
            color: #17365d;
            border: none;
            padding: 9px 15px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
        }

        .container {
            max-width: 1250px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .welcome {
            margin-bottom: 25px;
        }

        .welcome h1 {
            color: #17365d;
            margin-bottom: 7px;
        }

        .welcome p {
            color: #718096;
            margin-top: 0;
        }

        .section-title {
            color: #17365d;
            font-size: 19px;
            margin: 30px 0 15px;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 18px;
        }

        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 22px;
            box-shadow: 0 2px 10px #00000008;
            border-left: 4px solid #2872b8;
        }

        .stat-card h3 {
            font-size: 14px;
            color: #718096;
            margin: 0 0 15px;
        }

        .stat-card .number {
            font-size: 30px;
            font-weight: bold;
            color: #17365d;
        }

        .stat-card small {
            display: block;
            color: #8994a3;
            margin-top: 8px;
        }

        .quick-links {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 15px;
        }

        .quick-link {
            display: block;
            background: white;
            padding: 20px;
            border-radius: 10px;
            text-decoration: none;
            color: #17365d;
            font-weight: bold;
            box-shadow: 0 2px 10px #00000008;
            transition: 0.2s;
        }

        .quick-link:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px #00000012;
        }

        .quick-link span {
            display: block;
            color: #718096;
            font-size: 13px;
            font-weight: normal;
            margin-top: 8px;
        }

        .permission-box {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-top: 25px;
            box-shadow: 0 2px 10px #00000008;
        }

        .permission-list {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            padding: 0;
            list-style: none;
        }

        .permission-list li {
            background: #eef3f9;
            color: #17365d;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 13px;
        }

        .notice {
            background: #fff8e6;
            color: #805b13;
            border-radius: 8px;
            padding: 15px;
            margin-top: 20px;
        }

        footer {
            text-align: center;
            color: #929ba8;
            padding: 30px 10px;
            font-size: 12px;
        }

        @media(max-width: 600px) {
            .topbar {
                padding: 18px;
            }

            .user-info {
                text-align: left;
            }

            .container {
                padding: 0 12px;
                margin-top: 20px;
            }
        }
    </style>
</head>

<body>

    <header class="topbar">

        <div class="brand">
            YapıRota
            <small>Yapı Market Yönetim Sistemi</small>
        </div>

        <div class="user-info">
            <strong>
                <?= htmlspecialchars($user['full_name'] ?? 'Kullanıcı', ENT_QUOTES, 'UTF-8') ?>
            </strong>
            <br>
            <?= htmlspecialchars($user['role_name'] ?? 'Kullanıcı', ENT_QUOTES, 'UTF-8') ?>

            <form class="logout" action="logout.php" method="POST" style="margin-top:10px;">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit">Güvenli Çıkış</button>
            </form>
        </div>

    </header>

    <main class="container">

        <section class="welcome">

            <h1>Yönetim Paneli</h1>

            <p>
                İşletmenizin genel durumunu buradan takip edebilirsiniz.
            </p>

        </section>

        <?php if ($canViewDashboard): ?>

            <h2 class="section-title">Genel Yönetim Özeti</h2>

            <section class="stats">
                <div class="stat-card">
                    <h3>Bugünkü Satış</h3>
                    <div class="number"><?= number_format($dailySales, 2, ',', '.') ?> TL</div>
                    <small>Kesilen fatura toplamı</small>
                </div>

                <div class="stat-card">
                    <h3>Bugünkü Tahsilat</h3>
                    <div class="number"><?= number_format($dailyCollections, 2, ',', '.') ?> TL</div>
                    <small>Nakit, EFT, kart ve kapatılan çekler</small>
                </div>

                <div class="stat-card">
                    <h3>Vadesi Geçen Alacak</h3>
                    <div class="number"><?= number_format($overdueReceivables, 2, ',', '.') ?> TL</div>
                    <small>Açık ve geç vadesi bulunan faturalar</small>
                </div>

                <div class="stat-card">
                    <h3>30 Gün Nakit Tahmini</h3>
                    <div class="number"><?= number_format($cashForecast30, 2, ',', '.') ?> TL</div>
                    <small>Çek vadeleri ve açık faturalar</small>
                </div>

                <div class="stat-card">
                    <h3>En Karlı Ürün</h3>
                    <div class="number" style="font-size:18px"><?= htmlspecialchars($topProfitableProduct) ?></div>
                    <small>Faturalardaki brüt kâra göre</small>
                </div>

                <?php if ($canViewAccounts): ?>
                    <div class="stat-card">
                        <h3>Cari Hesaplar</h3>
                        <div class="number"><?= $accountCount ?></div>
                        <small>Müşteri ve tedarikçi kayıtları</small>
                    </div>
                <?php endif; ?>

                <?php if ($canViewProducts): ?>
                    <div class="stat-card">
                        <h3>Ürünler</h3>
                        <div class="number"><?= $productCount ?></div>
                        <small>Tanımlı ürün sayısı</small>
                    </div>
                <?php endif; ?>

                <?php if ($canViewWarehouses): ?>
                    <div class="stat-card">
                        <h3>Depolar</h3>
                        <div class="number"><?= $warehouseCount ?></div>
                        <small>Tanımlı depo sayısı</small>
                    </div>
                <?php endif; ?>

                <?php if ($canViewStock): ?>
                    <div class="stat-card">
                        <h3>Stok Hareketleri</h3>
                        <div class="number"><?= $stockMovementCount ?></div>
                        <small>Kaydedilmiş stok hareketleri</small>
                    </div>
                <?php endif; ?>

                <?php if ($canViewDemoRequests): ?>
                    <div class="stat-card">
                        <h3>Toplam Demo Talebi</h3>
                        <div class="number"><?= $totalDemoRequests ?></div>
                        <small>Web sitesi üzerinden gelen talepler</small>
                    </div>

                    <div class="stat-card">
                        <h3>Yeni Demo Talepleri</h3>
                        <div class="number"><?= $newDemoRequests ?></div>
                        <small>Henüz işlem yapılmamış talepler</small>
                    </div>
                <?php endif; ?>

                <?php if ($canViewUsers): ?>
                    <div class="stat-card">
                        <h3>Kullanıcılar</h3>
                        <div class="number"><?= $userCount ?></div>
                        <small>Sistemdeki kullanıcı sayısı</small>
                    </div>

                    <div class="stat-card">
                        <h3>Roller</h3>
                        <div class="number"><?= $roleCount ?></div>
                        <small>Tanımlı kullanıcı rolleri</small>
                    </div>

                    <div class="stat-card">
                        <h3>Yetkiler</h3>
                        <div class="number"><?= $permissionCount ?></div>
                        <small>Tanımlı sistem yetkileri</small>
                    </div>
                <?php endif; ?>

            </section>

        <?php else: ?>

            <div class="notice">
                Dashboard görüntüleme yetkiniz bulunmuyor.
                Rolünüze ait çalışma alanını kullanabilirsiniz.
            </div>

        <?php endif; ?>


        <h2 class="section-title">Hızlı Erişim</h2>

        <section class="quick-links">

            <?php if ($canViewAccounts): ?>
                <a class="quick-link" href="cari-hesaplar.php">
                    Cari Hesaplar
                    <span>Müşteri ve tedarikçi işlemleri</span>
                </a>

                <a class="quick-link" href="siparis.php">
                    Sipariş, Sevk ve Fatura
                    <span>Kısmi sevk, karışık KDV ve risk limiti</span>
                </a>

                <a class="quick-link" href="tahsilat.php">
                    Tahsilat
                    <span>Nakit, EFT, kart ve çek işlemleri</span>
                </a>

                <a class="quick-link" href="vade-raporu.php">
                    Vadesi Geçenler
                    <span>Alacak ve borç yaşlandırma raporu</span>
                </a>

                <a class="quick-link" href="aktarim-raporu.php">
                    Veri Aktarım Raporu
                    <span>Aktarılan, düzeltilecek ve bekleyen satırlar</span>
                </a>
            <?php endif; ?>

            <?php if ($canViewProducts): ?>
                <a class="quick-link" href="urunler.php">
                    Ürün Yönetimi
                    <span>Fiyat, KDV, barkod ve kritik stok</span>
                </a>
            <?php endif; ?>

            <?php if ($canViewStock): ?>
                <a class="quick-link" href="stok-transfer.php">
                    Stok Yönetimi
                    <span>Depolar arası transfer ve stok hareketleri</span>
                </a>
                <a class="quick-link" href="stok-raporu.php">
                    Kritik Stok ve Hareketler
                    <span>Depo bazlı geriye dönük stok raporu</span>
                </a>
            <?php endif; ?>

            <?php if ($canViewWarehouses): ?>
                <a class="quick-link" href="depolar.php">
                    Depo Yönetimi
                    <span>Depo bilgileri ve işlemleri</span>
                </a>
            <?php endif; ?>

            <?php if ($canViewDemoRequests): ?>
                <a class="quick-link" href="demo-yonetim.php">
                    Demo Talepleri
                    <span>Web sitesinden gelen başvuruları yönet</span>
                </a>
            <?php endif; ?>

            <?php if ($canViewUsers): ?>
                <a class="quick-link" href="kullanicilar.php">
                    Kullanıcı Yönetimi
                    <span>Patron, muhasebe, depo ve satış rolleri</span>
                </a>
            <?php endif; ?>

            <?php if ($canViewDashboard): ?>
                <a class="quick-link" href="ai-asistan.php">
                    Yapay Zekâ Asistanı
                    <span>Salt okunur doğal dil raporları</span>
                </a>
                <a class="quick-link" href="doviz.php">
                    Döviz Kurları
                    <span>TCMB günlük EUR/USD kurları</span>
                </a>
            <?php endif; ?>

        </section>


        <?php
        // Kullanıcının yetkilerini getir
        $stmt = $pdo->prepare(
            "SELECT p.permission_name
         FROM role_permissions rp
         JOIN permissions p
            ON p.permission_id = rp.permission_id
         WHERE rp.role_id = :role_id
         ORDER BY p.permission_id"
        );

        $stmt->execute([
            'role_id' => $user['role_id']
        ]);

        $permissions = $stmt->fetchAll(PDO::FETCH_COLUMN);
        ?>

        <section class="permission-box">

            <h2 class="section-title" style="margin-top:0;">
                Kullanıcı Yetkileri
            </h2>

            <?php if ($permissions): ?>

                <ul class="permission-list">

                    <?php foreach ($permissions as $permission): ?>

                        <li>
                            <?= htmlspecialchars($permission, ENT_QUOTES, 'UTF-8') ?>
                        </li>

                    <?php endforeach; ?>

                </ul>

            <?php else: ?>

                <p>Tanımlanmış yetkiniz bulunmuyor.</p>

            <?php endif; ?>

        </section>

    </main>

    <footer>
        YapıRota ERP Yönetim Sistemi
    </footer>

</body>

</html>