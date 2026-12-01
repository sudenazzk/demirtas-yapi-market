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

$accountId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$accountId || $accountId < 1) {
    http_response_code(400);
    exit('Geçersiz cari hesap numarası.');
}

$stmt = $pdo->prepare(
    "SELECT * FROM accounts WHERE account_id = :id"
);
$stmt->execute(['id' => $accountId]);

$account = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$account) {
    http_response_code(404);
    exit('Cari hesap bulunamadı.');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!$canManage) {
        http_response_code(403);
        exit('Cari hesap düzenleme yetkiniz bulunmuyor.');
    }

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Güvenlik doğrulaması başarısız. Sayfayı yenileyin.');
    }

    $accountCode = trim($_POST['account_code'] ?? '');
    $accountName = trim($_POST['account_name'] ?? '');
    $accountType = $_POST['account_type'] ?? '';
    $taxNumber = trim($_POST['tax_number'] ?? '');
    $taxOffice = trim($_POST['tax_office'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $district = trim($_POST['district'] ?? '');
    $riskLimitMode = $_POST['risk_limit_mode'] ?? '';
    $riskLimit = trim($_POST['risk_limit'] ?? '');
    $riskLimitCurrency = $_POST['risk_limit_currency'] ?? '';
    $salespersonName = trim($_POST['salesperson_name'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    $allowedTypes = ['customer', 'supplier', 'both', 'unknown'];
    $allowedRiskModes = ['limited', 'unlimited', 'unknown'];
    $allowedCurrencies = ['TRY', 'USD', 'EUR'];

    if ($accountName === '') {
        $error = 'Cari ünvanı zorunludur.';
    } elseif (!in_array($accountType, $allowedTypes, true)) {
        $error = 'Geçersiz cari türü.';
    } elseif (!in_array($riskLimitMode, $allowedRiskModes, true)) {
        $error = 'Geçersiz risk limiti durumu.';
    } elseif (!in_array($riskLimitCurrency, $allowedCurrencies, true)) {
        $error = 'Geçersiz para birimi.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Geçerli bir e-posta adresi girin.';
    } elseif (
        $riskLimit !== '' &&
        (!is_numeric($riskLimit) || (float)$riskLimit < 0)
    ) {
        $error = 'Risk limiti sıfır veya daha büyük olmalıdır.';
    } elseif ($riskLimitMode === 'limited' && $riskLimit === '') {
        $error = 'Limitli hesap için risk limiti girmelisiniz.';
    }

    if ($error === '') {

        $riskLimitValue = (
            $riskLimitMode === 'limited' && $riskLimit !== ''
        ) ? $riskLimit : null;

        $oldValues = [
            'account_code' => $account['account_code'],
            'account_name' => $account['account_name'],
            'account_type' => $account['account_type'],
            'tax_number' => $account['tax_number'],
            'tax_office' => $account['tax_office'],
            'phone' => $account['phone'],
            'email' => $account['email'],
            'province' => $account['province'],
            'district' => $account['district'],
            'risk_limit' => $account['risk_limit'],
            'risk_limit_mode' => $account['risk_limit_mode'],
            'risk_limit_currency' => $account['risk_limit_currency'],
            'salesperson_name' => $account['salesperson_name'],
            'notes' => $account['notes']
        ];

        $newValues = [
            'account_code' => $accountCode !== '' ? $accountCode : null,
            'account_name' => $accountName,
            'account_type' => $accountType,
            'tax_number' => $taxNumber !== '' ? $taxNumber : null,
            'tax_office' => $taxOffice !== '' ? $taxOffice : null,
            'phone' => $phone !== '' ? $phone : null,
            'email' => $email !== '' ? $email : null,
            'province' => $province !== '' ? $province : null,
            'district' => $district !== '' ? $district : null,
            'risk_limit' => $riskLimitValue,
            'risk_limit_mode' => $riskLimitMode,
            'risk_limit_currency' => $riskLimitCurrency,
            'salesperson_name' => $salespersonName !== '' ? $salespersonName : null,
            'notes' => $notes !== '' ? $notes : null
        ];

        try {
            $pdo->beginTransaction();

            $update = $pdo->prepare(
                "UPDATE accounts SET
                    account_code = :account_code,
                    account_name = :account_name,
                    account_type = :account_type,
                    tax_number = :tax_number,
                    tax_office = :tax_office,
                    phone = :phone,
                    email = :email,
                    province = :province,
                    district = :district,
                    risk_limit = :risk_limit,
                    risk_limit_mode = :risk_limit_mode,
                    risk_limit_currency = :risk_limit_currency,
                    salesperson_name = :salesperson_name,
                    notes = :notes
                 WHERE account_id = :account_id"
            );

            $update->execute([
                'account_code' => $newValues['account_code'],
                'account_name' => $newValues['account_name'],
                'account_type' => $newValues['account_type'],
                'tax_number' => $newValues['tax_number'],
                'tax_office' => $newValues['tax_office'],
                'phone' => $newValues['phone'],
                'email' => $newValues['email'],
                'province' => $newValues['province'],
                'district' => $newValues['district'],
                'risk_limit' => $newValues['risk_limit'],
                'risk_limit_mode' => $newValues['risk_limit_mode'],
                'risk_limit_currency' => $newValues['risk_limit_currency'],
                'salesperson_name' => $newValues['salesperson_name'],
                'notes' => $newValues['notes'],
                'account_id' => $accountId
            ]);

            $audit = $pdo->prepare(
                "INSERT INTO audit_logs (
                    user_id,
                    action_type,
                    table_name,
                    record_id,
                    old_values,
                    new_values,
                    description,
                    ip_address
                ) VALUES (
                    :user_id,
                    'UPDATE',
                    'accounts',
                    :record_id,
                    :old_values,
                    :new_values,
                    :description,
                    :ip_address
                )"
            );

            $audit->execute([
                'user_id' => $user['user_id'] ?? null,
                'record_id' => $accountId,
                'old_values' => json_encode($oldValues, JSON_UNESCAPED_UNICODE),
                'new_values' => json_encode($newValues, JSON_UNESCAPED_UNICODE),
                'description' => 'Cari hesap bilgileri güncellendi.',
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
            ]);

            $pdo->commit();

            header('Location: cari-detay.php?id=' . $accountId . '&updated=1');
            exit;
        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Cari hesap güncelleme hatası: ' . $e->getMessage());

            $error = 'Güncelleme yapılamadı. Bilgileri kontrol edip tekrar deneyin.';
        }
    }

    // Hata varsa girilen bilgileri formda koru
    if ($error !== '') {
        foreach ($newValues ?? [] as $key => $value) {
            $account[$key] = $value;
        }
    }
}

$canViewTransactions = hasPermission($pdo, 'account_transactions.view');
$canCreateTransactions = hasPermission($pdo, 'account_transactions.create');

$balances = [];
$movements = [];

if ($canViewTransactions) {

    $balanceQuery = $pdo->prepare(
        "SELECT
            currency_code,
            SUM(CASE WHEN direction = 'debit' THEN amount ELSE 0 END) AS total_debit,
            SUM(CASE WHEN direction = 'credit' THEN amount ELSE 0 END) AS total_credit
         FROM account_transactions
         WHERE account_id = :account_id
         GROUP BY currency_code
         ORDER BY currency_code"
    );

    $balanceQuery->execute(['account_id' => $accountId]);
    $balances = $balanceQuery->fetchAll(PDO::FETCH_ASSOC);

    $movementQuery = $pdo->prepare(
        "SELECT *
         FROM account_transactions
         WHERE account_id = :account_id
         ORDER BY transaction_date DESC, transaction_id DESC"
    );

    $movementQuery->execute(['account_id' => $accountId]);
    $movements = $movementQuery->fetchAll(PDO::FETCH_ASSOC);
}

$transactionTypeNames = [
    'opening_balance' => 'Açılış Bakiyesi',
    'invoice' => 'Fatura',
    'payment' => 'Ödeme',
    'adjustment' => 'Düzeltme',
    'other' => 'Diğer'
];

$typeNames = [
    'customer' => 'Müşteri',
    'supplier' => 'Tedarikçi',
    'both' => 'Müşteri / Tedarikçi',
    'unknown' => 'Belirtilmemiş'
];

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cari Detay | YapıRota</title>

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
        }

        .container {
            max-width: 950px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .box {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px #00000008;
        }

        h1,
        h2 {
            color: #17365d;
        }

        .subtitle {
            color: #718096;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 17px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .field.full {
            grid-column: 1 / -1;
        }

        label {
            font-weight: bold;
            font-size: 14px;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #d7dce5;
            border-radius: 6px;
            font-size: 14px;
            font-family: inherit;
        }

        textarea {
            min-height: 100px;
            resize: vertical;
        }

        .buttons {
            display: flex;
            gap: 10px;
            margin-top: 25px;
            flex-wrap: wrap;
        }

        button,
        .back {
            padding: 12px 18px;
            border: none;
            border-radius: 6px;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        button {
            background: #17365d;
            color: white;
        }

        .back {
            background: #e8edf4;
            color: #17365d;
        }

        .message {
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 18px;
        }

        .error {
            background: #fceaea;
            color: #a33;
        }

        .success {
            background: #e5f6eb;
            color: #246b3b;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .info {
            background: #f7f9fc;
            padding: 14px;
            border-radius: 6px;
        }

        .info small {
            display: block;
            color: #718096;
            margin-bottom: 7px;
        }

        @media(max-width: 650px) {

            .grid,
            .info-grid {
                grid-template-columns: 1fr;
            }

            .field.full {
                grid-column: auto;
            }
        }

        .balance-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }

        .balance-card {
            background: #f7f9fc;
            border: 1px solid #e5eaf1;
            padding: 18px;
            border-radius: 8px;
        }

        .balance-card small {
            display: block;
            color: #718096;
            margin-bottom: 10px;
        }

        .balance-card strong {
            font-size: 20px;
            color: #17365d;
        }

        .section-box {
            background: white;
            padding: 25px;
            margin-top: 22px;
            border-radius: 10px;
            box-shadow: 0 2px 10px #00000008;
            overflow-x: auto;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        .table th,
        .table td {
            padding: 12px;
            border-bottom: 1px solid #e5eaf1;
            text-align: left;
            font-size: 14px;
        }

        .table th {
            background: #f7f9fc;
        }

        .debit {
            color: #b83232;
            font-weight: bold;
        }

        .credit {
            color: #25804a;
            font-weight: bold;
        }

        .movement-form {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }

        .movement-form .full {
            grid-column: 1 / -1;
        }

        @media(max-width: 650px) {
            .movement-form {
                grid-template-columns: 1fr;
            }

            .movement-form .full {
                grid-column: auto;
            }
        }
    </style>
</head>

<body>

    <header>
        <strong>YapıRota | Cari Hesap Detayı</strong>
    </header>

    <main class="container">

        <h1><?= e($account['account_name']) ?></h1>
        <div class="buttons">
            <a class="back"
                href="cari-ekstre.php?id=<?= (int)$accountId ?>">
                Cari Ekstreyi Görüntüle
            </a>
        </div>
        <p class="subtitle">
            Cari kodu: <?= e($account['account_code'] ?: 'Tanımlanmamış') ?>
        </p>

        <?php if ($error !== ''): ?>
            <div class="message error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if (isset($_GET['updated']) && $_GET['updated'] === '1'): ?>
            <div class="message success">
                Cari hesap bilgileri başarıyla güncellendi.
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['movement_added']) && $_GET['movement_added'] === '1'): ?>
            <div class="message success">
                Cari hesap hareketi başarıyla kaydedildi.
            </div>
        <?php endif; ?>

        <?php if ($canViewTransactions): ?>

            <section class="section-box">
                <h2>Cari Bakiye Özeti</h2>

                <?php if (empty($balances)): ?>
                    <p>Bu cari hesap için henüz finansal hareket bulunmuyor.</p>
                <?php else: ?>

                    <div class="balance-grid">

                        <?php foreach ($balances as $balance): ?>

                            <?php
                            $net = (float)$balance['total_debit'] - (float)$balance['total_credit'];
                            ?>

                            <div class="balance-card">
                                <small><?= e($balance['currency_code']) ?> Toplam Borç</small>
                                <strong>
                                    <?= number_format((float)$balance['total_debit'], 2, ',', '.') ?>
                                </strong>
                            </div>

                            <div class="balance-card">
                                <small><?= e($balance['currency_code']) ?> Toplam Alacak</small>
                                <strong>
                                    <?= number_format((float)$balance['total_credit'], 2, ',', '.') ?>
                                </strong>
                            </div>

                            <div class="balance-card">
                                <small><?= e($balance['currency_code']) ?> Net Bakiye</small>
                                <strong>
                                    <?= number_format(abs($net), 2, ',', '.') ?>
                                    <?= $net > 0 ? 'Borç' : ($net < 0 ? 'Alacak' : 'Kapalı') ?>
                                </strong>
                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>
            </section>

            <section class="section-box">
                <h2>Cari Hareket Geçmişi</h2>

                <?php if (empty($movements)): ?>
                    <p>Henüz hareket kaydı bulunmuyor.</p>
                <?php else: ?>

                    <table class="table">
                        <thead>
                            <tr>
                                <th>Tarih</th>
                                <th>İşlem</th>
                                <th>Yön</th>
                                <th>Tutar</th>
                                <th>Para Birimi</th>
                                <th>Vade</th>
                                <th>Açıklama</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($movements as $movement): ?>
                                <tr>
                                    <td><?= e($movement['transaction_date']) ?></td>

                                    <td>
                                        <?= e($transactionTypeNames[$movement['transaction_type']] ?? 'Diğer') ?>
                                    </td>

                                    <td class="<?= e($movement['direction']) ?>">
                                        <?= $movement['direction'] === 'debit' ? 'Borç' : 'Alacak' ?>
                                    </td>

                                    <td>
                                        <?= number_format((float)$movement['amount'], 2, ',', '.') ?>
                                    </td>

                                    <td><?= e($movement['currency_code']) ?></td>

                                    <td><?= e($movement['due_date'] ?: '-') ?></td>

                                    <td><?= e($movement['description'] ?: '-') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                <?php endif; ?>
            </section>

        <?php endif; ?>

        <?php if ($canCreateTransactions): ?>

            <section class="section-box">
                <h2>Yeni Cari Hareketi Ekle</h2>

                <form method="POST" action="cari-hareket-ekle.php">

                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="account_id" value="<?= (int)$accountId ?>">

                    <div class="movement-form">

                        <div class="field">
                            <label>İşlem Türü</label>
                            <select name="transaction_type" required>
                                <option value="invoice">Fatura</option>
                                <option value="payment">Ödeme</option>
                                <option value="opening_balance">Açılış Bakiyesi</option>
                                <option value="adjustment">Düzeltme</option>
                                <option value="other">Diğer</option>
                            </select>
                        </div>

                        <div class="field">
                            <label>Hareket Yönü</label>
                            <select name="direction" required>
                                <option value="debit">Borç</option>
                                <option value="credit">Alacak</option>
                            </select>
                        </div>

                        <div class="field">
                            <label>Tutar</label>
                            <input type="number" name="amount" min="0.01" step="0.01" required>
                        </div>

                        <div class="field">
                            <label>Para Birimi</label>
                            <select name="currency_code" required>
                                <option value="TRY">TRY - Türk Lirası</option>
                                <option value="EUR">EUR - Euro</option>
                                <option value="USD">USD - Amerikan Doları</option>
                            </select>
                        </div>

                        <div class="field">
                            <label>İşlem Tarihi</label>
                            <input type="date" name="transaction_date" value="<?= e(date('Y-m-d')) ?>" required>
                        </div>

                        <div class="field">
                            <label>Vade Tarihi</label>
                            <input type="date" name="due_date">
                        </div>

                        <div class="field full">
                            <label>Açıklama</label>
                            <input type="text" name="description" maxlength="255" placeholder="Örn. Malzeme satış faturası">
                        </div>

                    </div>

                    <div class="buttons">
                        <button type="submit">Hareketi Kaydet</button>
                    </div>

                </form>
            </section>

        <?php endif; ?>

        <?php if (!$canManage): ?>

            <section class="box">

                <h2>Cari Bilgileri</h2>

                <div class="info-grid">

                    <div class="info">
                        <small>Cari Türü</small>
                        <?= e($typeNames[$account['account_type']] ?? 'Bilinmiyor') ?>
                    </div>

                    <div class="info">
                        <small>Telefon</small>
                        <?= e($account['phone'] ?: '-') ?>
                    </div>

                    <div class="info">
                        <small>E-posta</small>
                        <?= e($account['email'] ?: '-') ?>
                    </div>

                    <div class="info">
                        <small>Vergi Numarası</small>
                        <?= e($account['tax_number'] ?: '-') ?>
                    </div>

                    <div class="info">
                        <small>Vergi Dairesi</small>
                        <?= e($account['tax_office'] ?: '-') ?>
                    </div>

                    <div class="info">
                        <small>Adres</small>
                        <?= e(trim(($account['province'] ?? '') . ' / ' . ($account['district'] ?? ''), ' /') ?: '-') ?>
                    </div>

                    <div class="info">
                        <small>Risk Limiti</small>
                        <?= e($account['risk_limit'] ?? '-') ?>
                        <?= e($account['risk_limit_currency'] ?? '') ?>
                    </div>

                    <div class="info">
                        <small>Durum</small>
                        <?= (int)$account['is_active'] === 1 ? 'Aktif' : 'Pasif' ?>
                    </div>

                </div>

                <a class="back" href="cari-hesaplar.php">Cari Listesine Dön</a>

            </section>

        <?php else: ?>

            <section class="box">

                <h2>Cari Bilgilerini Düzenle</h2>

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrfToken()) ?>">

                    <div class="grid">

                        <div class="field">
                            <label>Cari Kodu</label>
                            <input
                                type="text"
                                name="account_code"
                                maxlength="30"
                                value="<?= e($account['account_code']) ?>">
                        </div>

                        <div class="field">
                            <label>Cari Ünvanı *</label>
                            <input
                                type="text"
                                name="account_name"
                                maxlength="200"
                                required
                                value="<?= e($account['account_name']) ?>">
                        </div>

                        <div class="field">
                            <label>Cari Türü</label>
                            <select name="account_type">
                                <?php foreach ($typeNames as $value => $label): ?>
                                    <option
                                        value="<?= e($value) ?>"
                                        <?= $account['account_type'] === $value ? 'selected' : '' ?>>
                                        <?= e($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label>Telefon</label>
                            <input
                                type="text"
                                name="phone"
                                maxlength="40"
                                value="<?= e($account['phone']) ?>">
                        </div>

                        <div class="field">
                            <label>E-posta</label>
                            <input
                                type="email"
                                name="email"
                                maxlength="150"
                                value="<?= e($account['email']) ?>">
                        </div>

                        <div class="field">
                            <label>Vergi Numarası</label>
                            <input
                                type="text"
                                name="tax_number"
                                maxlength="20"
                                value="<?= e($account['tax_number']) ?>">
                        </div>

                        <div class="field">
                            <label>Vergi Dairesi</label>
                            <input
                                type="text"
                                name="tax_office"
                                maxlength="100"
                                value="<?= e($account['tax_office']) ?>">
                        </div>

                        <div class="field">
                            <label>İl</label>
                            <input
                                type="text"
                                name="province"
                                maxlength="100"
                                value="<?= e($account['province']) ?>">
                        </div>

                        <div class="field">
                            <label>İlçe</label>
                            <input
                                type="text"
                                name="district"
                                maxlength="100"
                                value="<?= e($account['district']) ?>">
                        </div>

                        <div class="field">
                            <label>Risk Limiti Durumu</label>
                            <select name="risk_limit_mode">
                                <option value="unknown" <?= $account['risk_limit_mode'] === 'unknown' ? 'selected' : '' ?>>
                                    Belirtilmemiş
                                </option>
                                <option value="limited" <?= $account['risk_limit_mode'] === 'limited' ? 'selected' : '' ?>>
                                    Limitli
                                </option>
                                <option value="unlimited" <?= $account['risk_limit_mode'] === 'unlimited' ? 'selected' : '' ?>>
                                    Limitsiz
                                </option>
                            </select>
                        </div>

                        <div class="field">
                            <label>Risk Limiti</label>
                            <input
                                type="number"
                                name="risk_limit"
                                min="0"
                                step="0.01"
                                value="<?= e($account['risk_limit']) ?>">
                        </div>

                        <div class="field">
                            <label>Para Birimi</label>
                            <select name="risk_limit_currency">
                                <?php foreach (['TRY', 'USD', 'EUR'] as $currency): ?>
                                    <option
                                        value="<?= e($currency) ?>"
                                        <?= $account['risk_limit_currency'] === $currency ? 'selected' : '' ?>>
                                        <?= e($currency) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label>Satış Sorumlusu</label>
                            <input
                                type="text"
                                name="salesperson_name"
                                maxlength="120"
                                value="<?= e($account['salesperson_name']) ?>">
                        </div>

                        <div class="field full">
                            <label>Notlar</label>
                            <textarea name="notes"><?= e($account['notes']) ?></textarea>
                        </div>

                    </div>

                    <div class="buttons">
                        <button type="submit">Değişiklikleri Kaydet</button>
                        <a class="back" href="cari-hesaplar.php">Cari Listesine Dön</a>
                    </div>

                </form>

            </section>

        <?php endif; ?>

    </main>

</body>

</html>