<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
requirePermission($pdo, 'accounts.view');
requirePermission($pdo, 'account_transactions.view');

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function moneyFormat($amount, $currency): string
{
    return number_format((float)$amount, 2, ',', '.') . ' ' . e($currency);
}

// Fatura ve ödeme hareketlerini birlikte al.
$sql = "
    SELECT
        t.transaction_id,
        t.account_id,
        t.transaction_type,
        t.direction,
        t.amount,
        t.currency_code,
        t.transaction_date,
        t.due_date,
        t.description,
        a.account_code,
        a.account_name,
        a.account_type
    FROM account_transactions t
    INNER JOIN accounts a ON a.account_id = t.account_id
    WHERE
        t.transaction_type IN ('invoice', 'payment')
        AND a.is_active = 1
    ORDER BY
        t.account_id,
        t.currency_code,
        t.transaction_date,
        t.transaction_id
";

$stmt = $pdo->query($sql);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

$groups = [];
$overdueRows = [];
$totals = [];
$today = new DateTimeImmutable('today');

// Cari hesap ve para birimine göre hareketleri grupla.
foreach ($transactions as $transaction) {
    $currency = $transaction['currency_code'] ?: 'TRY';

    $key = $transaction['account_id'] . '|' . $currency;

    if (!isset($groups[$key])) {
        $groups[$key] = [];
    }

    $groups[$key][] = $transaction;
}

// Her grupta ödemeleri en eski faturadan başlayarak mahsup et.
foreach ($groups as $groupTransactions) {

    // Borç yönündeki faturaları alacak yönündeki ödemeler kapatır.
    // Alacak yönündeki faturaları borç yönündeki ödemeler kapatır.
    $invoiceQueues = [
        'debit' => [],
        'credit' => []
    ];

    $availablePayments = [
        'debit' => 0.0,
        'credit' => 0.0
    ];

    foreach ($groupTransactions as $transaction) {

        $amount = (float)$transaction['amount'];
        $direction = $transaction['direction'];

        if ($amount <= 0) {
            continue;
        }

        if ($transaction['transaction_type'] === 'invoice') {

            // Önceden yapılmış ve henüz kullanılmamış ödeme varsa düş.
            $remaining = max(
                0,
                $amount - $availablePayments[$direction]
            );

            $availablePayments[$direction] = max(
                0,
                $availablePayments[$direction] - $amount
            );

            $transaction['remaining_amount'] = $remaining;

            $invoiceQueues[$direction][] = $transaction;
        } elseif ($transaction['transaction_type'] === 'payment') {

            // Ödeme, ters yöndeki faturaları kapatır.
            $invoiceDirection = $direction === 'debit'
                ? 'credit'
                : 'debit';

            $paymentRemaining = $amount;

            foreach ($invoiceQueues[$invoiceDirection] as &$invoice) {

                if ($paymentRemaining <= 0) {
                    break;
                }

                $toApply = min(
                    $invoice['remaining_amount'],
                    $paymentRemaining
                );

                $invoice['remaining_amount'] -= $toApply;
                $paymentRemaining -= $toApply;
            }
            unset($invoice);

            // Artan ödeme sonraki faturalar için saklanır.
            if ($paymentRemaining > 0) {
                $availablePayments[$invoiceDirection] += $paymentRemaining;
            }
        }
    }

    // Sadece vadesi geçmiş ve bakiyesi kalan faturaları rapora ekle.
    foreach ($invoiceQueues as $direction => $invoices) {

        foreach ($invoices as $invoice) {

            if (empty($invoice['due_date'])) {
                continue;
            }

            $dueDate = new DateTimeImmutable($invoice['due_date']);

            if ($dueDate >= $today) {
                continue;
            }

            if ($invoice['remaining_amount'] <= 0.009) {
                continue;
            }

            $invoice['overdue_days'] = $dueDate->diff($today)->days;

            $overdueRows[] = $invoice;

            $currency = $invoice['currency_code'] ?: 'TRY';

            if (!isset($totals[$currency])) {
                $totals[$currency] = [
                    'debit' => 0.0,
                    'credit' => 0.0
                ];
            }

            $totals[$currency][$direction] +=
                $invoice['remaining_amount'];
        }
    }
}

$overdueCount = count($overdueRows);
?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Vadesi Geçenler | YapıRota ERP</title>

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
            max-width: 1250px;
            margin: auto;
        }

        h1 {
            margin-bottom: 8px;
        }

        .subtitle {
            color: #687789;
            margin-bottom: 25px;
        }

        .summary {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            flex: 1;
            min-width: 220px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, .05);
        }

        .card small {
            color: #687789;
        }

        .card strong {
            display: block;
            font-size: 22px;
            margin-top: 10px;
        }

        .table-box {
            background: white;
            border-radius: 10px;
            padding: 20px;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }

        th,
        td {
            padding: 13px 10px;
            border-bottom: 1px solid #edf0f4;
            text-align: left;
            font-size: 14px;
        }

        th {
            color: #687789;
            background: #f8fafc;
        }

        .debit {
            color: #c0392b;
            font-weight: bold;
        }

        .credit {
            color: #247a50;
            font-weight: bold;
        }

        .late {
            color: #c0392b;
            font-weight: bold;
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
            margin-right: 5px;
        }

        .notice {
            background: #fff7e6;
            border: 1px solid #f0d99b;
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 20px;
            color: #745b20;
            line-height: 1.5;
        }

        .empty {
            padding: 25px;
            text-align: center;
            color: #687789;
        }

        @media print {
            body {
                background: white;
                padding: 0;
            }

            .buttons {
                display: none;
            }

            .card,
            .table-box {
                box-shadow: none;
                border: 1px solid #ddd;
            }
        }
    </style>
</head>

<body>
    <div class="container">

        <div class="buttons">
            <a href="index.php">← Ana Sayfa</a>
            <a href="cari-hesaplar.php">Cari Hesaplar</a>
            <a href="#" onclick="window.print(); return false;">Yazdır / PDF</a>
        </div>

        <h1>Vadesi Geçen Alacak ve Borçlar</h1>

        <p class="subtitle">
            Ödemeler mahsup edildikten sonra kalan vadesi geçmiş faturalar
        </p>

        <div class="notice">
            Ödemeler aynı cari hesap ve para birimi içinde en eski faturadan
            başlayarak mahsup edilir. Bu rapor FIFO yöntemini kullanır.
            Faturaya özel ödeme eşleştirmesi henüz yapılmamaktadır.
        </div>

        <div class="summary">

            <div class="card">
                <small>Vadesi Geçmiş Fatura Sayısı</small>
                <strong><?= $overdueCount ?></strong>
            </div>

            <?php foreach ($totals as $currency => $total): ?>

                <div class="card">
                    <small>Bizim Alacağımız (Borç yönü)</small>
                    <strong class="debit">
                        <?= moneyFormat($total['debit'], $currency) ?>
                    </strong>
                </div>

                <div class="card">
                    <small>Bizim Borcumuz (Alacak yönü)</small>
                    <strong class="credit">
                        <?= moneyFormat($total['credit'], $currency) ?>
                    </strong>
                </div>

            <?php endforeach; ?>

        </div>

        <div class="table-box">

            <h3>Vadesi Geçmiş Faturalar</h3>

            <?php if (empty($overdueRows)): ?>

                <div class="empty">
                    Vadesi geçmiş ve ödenmemiş fatura bulunamadı.
                </div>

            <?php else: ?>

                <table>
                    <thead>
                        <tr>
                            <th>Cari Ünvanı</th>
                            <th>Cari Türü</th>
                            <th>Fatura Tarihi</th>
                            <th>Vade Tarihi</th>
                            <th>Gecikme</th>
                            <th>Açıklama</th>
                            <th>Yön</th>
                            <th>Fatura Tutarı</th>
                            <th>Kalan Tutar</th>
                            <th>Detay</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($overdueRows as $row): ?>

                            <tr>
                                <td><?= e($row['account_name']) ?></td>

                                <td><?= e($row['account_type']) ?></td>

                                <td><?= e($row['transaction_date']) ?></td>

                                <td><?= e($row['due_date']) ?></td>

                                <td class="late">
                                    <?= (int)$row['overdue_days'] ?> gün
                                </td>

                                <td><?= e($row['description'] ?: '-') ?></td>

                                <td class="<?= $row['direction'] === 'debit' ? 'debit' : 'credit' ?>">
                                    <?= $row['direction'] === 'debit'
                                        ? 'Borç yönü'
                                        : 'Alacak yönü' ?>
                                </td>

                                <td>
                                    <?= moneyFormat($row['amount'], $row['currency_code']) ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= moneyFormat(
                                            $row['remaining_amount'],
                                            $row['currency_code']
                                        ) ?>
                                    </strong>
                                </td>

                                <td>
                                    <a href="cari-detay.php?id=<?= (int)$row['account_id'] ?>">
                                        Cariyi Aç
                                    </a>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>
                </table>

            <?php endif; ?>

        </div>
    </div>
</body>

</html>