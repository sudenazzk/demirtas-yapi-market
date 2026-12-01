<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();

$user = currentUser();

if (!hasPermission($pdo, 'accounts.manage')) {
    http_response_code(403);
    exit('Cari hesap ekleme yetkiniz bulunmuyor.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.');
    }

    $accountCode = trim($_POST['account_code'] ?? '');
    $accountName = trim($_POST['account_name'] ?? '');
    $accountType = $_POST['account_type'] ?? 'customer';
    $taxNumber = trim($_POST['tax_number'] ?? '');
    $taxOffice = trim($_POST['tax_office'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $district = trim($_POST['district'] ?? '');
    $riskLimitMode = $_POST['risk_limit_mode'] ?? 'unknown';
    $riskLimit = trim($_POST['risk_limit'] ?? '');
    $riskLimitCurrency = $_POST['risk_limit_currency'] ?? 'TRY';
    $salespersonName = trim($_POST['salesperson_name'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    $allowedTypes = ['customer', 'supplier', 'both'];
    $allowedRiskModes = ['limited', 'unlimited', 'unknown'];
    $allowedCurrencies = ['TRY', 'USD', 'EUR'];

    if ($accountName === '') {
        $error = 'Cari ünvanı zorunludur.';
    } elseif (!in_array($accountType, $allowedTypes, true)) {
        $error = 'Geçersiz cari türü seçildi.';
    } elseif (!in_array($riskLimitMode, $allowedRiskModes, true)) {
        $error = 'Geçersiz risk limiti seçildi.';
    } elseif (!in_array($riskLimitCurrency, $allowedCurrencies, true)) {
        $error = 'Geçersiz para birimi seçildi.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Geçerli bir e-posta adresi girin.';
    } elseif (
        $riskLimit !== '' &&
        (!is_numeric($riskLimit) || (float)$riskLimit < 0)
    ) {
        $error = 'Risk limiti sıfır veya daha büyük bir sayı olmalıdır.';
    } elseif ($riskLimitMode === 'limited' && $riskLimit === '') {
        $error = 'Limitli hesap için risk limiti girmelisiniz.';
    }

    if ($error === '') {

        $riskLimitValue = (
            $riskLimitMode === 'limited' && $riskLimit !== ''
        ) ? $riskLimit : null;

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO accounts (
                    account_code,
                    account_name,
                    account_type,
                    tax_number,
                    tax_office,
                    phone,
                    email,
                    province,
                    district,
                    risk_limit,
                    risk_limit_mode,
                    risk_limit_currency,
                    salesperson_name,
                    notes,
                    is_active
                ) VALUES (
                    :account_code,
                    :account_name,
                    :account_type,
                    :tax_number,
                    :tax_office,
                    :phone,
                    :email,
                    :province,
                    :district,
                    :risk_limit,
                    :risk_limit_mode,
                    :risk_limit_currency,
                    :salesperson_name,
                    :notes,
                    1
                )"
            );

            $stmt->execute([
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
            ]);

            $newAccountId = (int)$pdo->lastInsertId();

            $newValues = [
                'account_code' => $accountCode,
                'account_name' => $accountName,
                'account_type' => $accountType,
                'phone' => $phone,
                'email' => $email
            ];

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
                    'INSERT',
                    'accounts',
                    :record_id,
                    NULL,
                    :new_values,
                    :description,
                    :ip_address
                )"
            );

            $audit->execute([
                'user_id' => $user['user_id'] ?? null,
                'record_id' => $newAccountId,
                'new_values' => json_encode(
                    $newValues,
                    JSON_UNESCAPED_UNICODE
                ),
                'description' => 'Yeni cari hesap oluşturuldu.',
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
            ]);

            $pdo->commit();

            header('Location: cari-hesaplar.php?created=1');
            exit;
        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Cari hesap ekleme hatası: ' . $e->getMessage());

            $error = 'Kayıt oluşturulamadı. Bilgileri kontrol edip tekrar deneyin.';
        }
    }
}

function oldValue(string $key): string
{
    return htmlspecialchars(
        $_POST[$key] ?? '',
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yeni Cari Hesap | YapıRota</title>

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

        .form-box {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px #00000008;
        }

        h1 {
            color: #17365d;
        }

        .subtitle {
            color: #718096;
            margin-bottom: 25px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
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
            font-size: 14px;
            font-weight: bold;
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

        .required {
            color: #c0392b;
        }

        .buttons {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        button,
        .back {
            border: none;
            border-radius: 6px;
            padding: 12px 18px;
            cursor: pointer;
            text-decoration: none;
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

        .error {
            background: #fceaea;
            color: #a33;
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        @media(max-width: 650px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .field.full {
                grid-column: auto;
            }
        }
    </style>
</head>

<body>

    <header>
        <strong>YapıRota | Yeni Cari Hesap</strong>
    </header>

    <main class="container">

        <h1>Yeni Cari Hesap Oluştur</h1>

        <p class="subtitle">
            Müşteri veya tedarikçi bilgilerini doldurun.
        </p>

        <section class="form-box">

            <?php if ($error !== ''): ?>
                <div class="error">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

                <div class="form-grid">

                    <div class="field">
                        <label>Cari Kodu</label>
                        <input
                            type="text"
                            name="account_code"
                            maxlength="30"
                            value="<?= oldValue('account_code') ?>"
                            placeholder="Örn: CR-001">
                    </div>

                    <div class="field">
                        <label>Cari Ünvanı <span class="required">*</span></label>
                        <input
                            type="text"
                            name="account_name"
                            maxlength="200"
                            required
                            value="<?= oldValue('account_name') ?>"
                            placeholder="Firma veya kişi adı">
                    </div>

                    <div class="field">
                        <label>Cari Türü <span class="required">*</span></label>
                        <select name="account_type" required>
                            <option value="customer">Müşteri</option>
                            <option value="supplier">Tedarikçi</option>
                            <option value="both">Müşteri ve Tedarikçi</option>
                        </select>
                    </div>

                    <div class="field">
                        <label>Telefon</label>
                        <input
                            type="text"
                            name="phone"
                            maxlength="40"
                            value="<?= oldValue('phone') ?>">
                    </div>

                    <div class="field">
                        <label>E-posta</label>
                        <input
                            type="email"
                            name="email"
                            maxlength="150"
                            value="<?= oldValue('email') ?>">
                    </div>

                    <div class="field">
                        <label>Vergi Numarası</label>
                        <input
                            type="text"
                            name="tax_number"
                            maxlength="20"
                            value="<?= oldValue('tax_number') ?>">
                    </div>

                    <div class="field">
                        <label>Vergi Dairesi</label>
                        <input
                            type="text"
                            name="tax_office"
                            maxlength="100"
                            value="<?= oldValue('tax_office') ?>">
                    </div>

                    <div class="field">
                        <label>İl</label>
                        <input
                            type="text"
                            name="province"
                            maxlength="100"
                            value="<?= oldValue('province') ?>">
                    </div>

                    <div class="field">
                        <label>İlçe</label>
                        <input
                            type="text"
                            name="district"
                            maxlength="100"
                            value="<?= oldValue('district') ?>">
                    </div>

                    <div class="field">
                        <label>Risk Limiti Durumu</label>
                        <select name="risk_limit_mode">
                            <option value="unknown">Belirtilmemiş</option>
                            <option value="limited">Limitli</option>
                            <option value="unlimited">Limitsiz</option>
                        </select>
                    </div>

                    <div class="field">
                        <label>Risk Limiti</label>
                        <input
                            type="number"
                            name="risk_limit"
                            min="0"
                            step="0.01"
                            value="<?= oldValue('risk_limit') ?>"
                            placeholder="Örn: 50000">
                    </div>

                    <div class="field">
                        <label>Limit Para Birimi</label>
                        <select name="risk_limit_currency">
                            <option value="TRY">Türk Lirası (TRY)</option>
                            <option value="USD">Amerikan Doları (USD)</option>
                            <option value="EUR">Euro (EUR)</option>
                        </select>
                    </div>

                    <div class="field">
                        <label>Satış Sorumlusu</label>
                        <input
                            type="text"
                            name="salesperson_name"
                            maxlength="120"
                            value="<?= oldValue('salesperson_name') ?>">
                    </div>

                    <div class="field full">
                        <label>Notlar</label>
                        <textarea
                            name="notes"
                            placeholder="Cari hesap hakkında ek bilgiler..."><?= oldValue('notes') ?></textarea>
                    </div>

                </div>

                <div class="buttons">

                    <button type="submit">
                        Cari Hesabı Kaydet
                    </button>

                    <a class="back" href="cari-hesaplar.php">
                        Vazgeç
                    </a>

                </div>

            </form>

        </section>

    </main>

</body>

</html>