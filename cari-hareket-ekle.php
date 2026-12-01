<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();

$user = currentUser();

if (!hasPermission($pdo, 'account_transactions.create')) {
    http_response_code(403);
    exit('Cari hesap hareketi ekleme yetkiniz bulunmuyor.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Geçersiz istek.');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Güvenlik doğrulaması başarısız.');
}

$accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT);

$type = $_POST['transaction_type'] ?? '';
$direction = $_POST['direction'] ?? '';
$amount = trim($_POST['amount'] ?? '');
$currency = $_POST['currency_code'] ?? '';
$date = $_POST['transaction_date'] ?? '';
$dueDate = $_POST['due_date'] ?? '';
$description = trim($_POST['description'] ?? '');

$allowedTypes = ['opening_balance', 'invoice', 'payment', 'adjustment', 'other'];
$allowedDirections = ['debit', 'credit'];
$allowedCurrencies = ['TRY', 'USD', 'EUR'];

function validDate(string $date): bool
{
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

if (!$accountId || $accountId < 1) {
    exit('Geçersiz cari hesap.');
}

if (
    !in_array($type, $allowedTypes, true) ||
    !in_array($direction, $allowedDirections, true) ||
    !in_array($currency, $allowedCurrencies, true)
) {
    exit('Geçersiz işlem bilgisi.');
}

if (!is_numeric($amount) || (float)$amount <= 0) {
    exit('Tutar sıfırdan büyük olmalıdır.');
}

if (!validDate($date)) {
    exit('Geçerli bir işlem tarihi girin.');
}

if ($dueDate !== '' && !validDate($dueDate)) {
    exit('Geçerli bir vade tarihi girin.');
}

if (strlen($description) > 255) {
    exit('Açıklama en fazla 255 karakter olabilir.');
}

try {
    $check = $pdo->prepare(
        "SELECT account_id FROM accounts WHERE account_id = :id"
    );
    $check->execute(['id' => $accountId]);

    if (!$check->fetch()) {
        exit('Cari hesap bulunamadı.');
    }

    $pdo->beginTransaction();

    $insert = $pdo->prepare(
        "INSERT INTO account_transactions (
            account_id,
            transaction_type,
            direction,
            amount,
            currency_code,
            transaction_date,
            due_date,
            description
        ) VALUES (
            :account_id,
            :transaction_type,
            :direction,
            :amount,
            :currency_code,
            :transaction_date,
            :due_date,
            :description
        )"
    );

    $insert->execute([
        'account_id' => $accountId,
        'transaction_type' => $type,
        'direction' => $direction,
        'amount' => $amount,
        'currency_code' => $currency,
        'transaction_date' => $date,
        'due_date' => $dueDate !== '' ? $dueDate : null,
        'description' => $description !== '' ? $description : null
    ]);

    $transactionId = (int)$pdo->lastInsertId();

    $audit = $pdo->prepare(
        "INSERT INTO audit_logs (
            user_id,
            action_type,
            table_name,
            record_id,
            new_values,
            description,
            ip_address
        ) VALUES (
            :user_id,
            'INSERT',
            'account_transactions',
            :record_id,
            :new_values,
            :description,
            :ip_address
        )"
    );

    $audit->execute([
        'user_id' => $user['user_id'] ?? null,
        'record_id' => $transactionId,
        'new_values' => json_encode([
            'account_id' => $accountId,
            'transaction_type' => $type,
            'direction' => $direction,
            'amount' => $amount,
            'currency_code' => $currency,
            'transaction_date' => $date,
            'due_date' => $dueDate ?: null,
            'description' => $description
        ], JSON_UNESCAPED_UNICODE),
        'description' => 'Cari hesap hareketi oluşturuldu.',
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
    ]);

    $pdo->commit();

    header('Location: cari-detay.php?id=' . $accountId . '&movement_added=1');
    exit;
} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Cari hareket ekleme hatası: ' . $e->getMessage());

    exit('Hareket kaydedilemedi. Lütfen tekrar deneyin.');
}
