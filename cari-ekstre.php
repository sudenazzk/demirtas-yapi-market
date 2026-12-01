<?php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();

if (
    !hasPermission($pdo, 'accounts.view') ||
    !hasPermission($pdo, 'account_transactions.view')
) {
    http_response_code(403);
    exit('Cari ekstre görüntüleme yetkiniz bulunmuyor.');
}

$accountId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$accountId || $accountId < 1) {
    exit('Geçersiz cari hesap numarası.');
}

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function validDate(string $date): bool
{
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

$startDate = trim($_GET['start_date'] ?? '');
$endDate = trim($_GET['end_date'] ?? '');

if (($startDate !== '' && !validDate($startDate)) ||
    ($endDate !== '' && !validDate($endDate))
) {
    exit('Geçersiz tarih filtresi.');
}

if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    exit('Başlangıç tarihi bitiş tarihinden sonra olamaz.');
}

$stmt = $pdo->prepare(
    "SELECT * FROM accounts WHERE account_id = :id"
);
$stmt->execute(['id' => $accountId]);
$account = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$account) {
    exit('Cari hesap bulunamadı.');
}

$sql = "SELECT *
        FROM account_transactions
        WHERE account_id = :account_id";

$params = ['account_id' => $accountId];

if ($endDate !== '') {
    $sql .= " AND transaction_date <= :end_date";
    $params['end_date'] = $endDate;
}

$sql .= " ORDER BY transaction_date ASC, transaction_id ASC";

$query = $pdo->prepare($sql);
$query->execute($params);
$allMovements = $query->fetchAll(PDO::FETCH_ASSOC);

$openingBalances = [];
$runningBalances = [];
$visibleMovements = [];

foreach ($allMovements as $movement) {

    $currency = $movement['currency_code'];

    if (!isset($runningBalances[$currency])) {
        $runningBalances[$currency] = 0.0;
        $openingBalances[$currency] = 0.0;
    }

    $change = (float)$movement['amount'];

    if ($movement['direction'] === 'credit') {
        $change *= -1;
    }

    if ($startDate !== '' && $movement['transaction_date'] < $startDate) {

        $runningBalances[$currency] += $change;
        $openingBalances[$currency] += $change;
    } else {

        $runningBalances[$currency] += $change;

        $movement['running_balance'] = $runningBalances[$currency];

        $visibleMovements[] = $movement;
    }
}

$typeNames = [
    'opening_balance' => 'Açılış Bakiyesi',
    'invoice' => 'Fatura',
    'payment' => 'Ödeme',
    'adjustment' => 'Düzeltme',
    'other' => 'Diğer'
];

function balanceText(float $balance): string
{
    if (abs($balance) < 0.005) {
        return '0,00 (Kapalı)';
    }

    return number_format(abs($balance), 2, ',', '.') .
        ($balance > 0 ? ' Borç' : ' Alacak');
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Cari Ekstre | YapıRota</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            background: #f3f5f9;
            font-family: Arial, sans-serif;
            color: #263238;
        }

        .container {
            max-width: 1200px;
            margin: auto;
        }

        .box {
            background: white;
            padding: 24px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px #00000008;
        }

        h1,
        h2 {
            color: #17365d;
        }

        .muted {
            color: #718096;
        }

        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            align-items: end;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        input {
            padding: 11px;
            border: 1px solid #d7dce5;
            border-radius: 6px;
        }

        button,
        .back {
            display: inline-block;
            padding: 11px 17px;
            border: none;
            border-radius: 6px;
            background: #17365d;
            color: white;
            text-decoration: none;
            cursor: pointer;
        }

        .back {
            background: #e8edf4;
            color: #17365d;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        th,
        td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e5eaf1;
            font-size: 13px;
        }

        th {
            background: #f7f9fc;
            color: #17365d;
        }

        .debit {
            color: #b83232;
            font-weight: bold;
        }

        .credit {
            color: #25804a;
            font-weight: bold;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
        }

        .summary-item {
            padding: 15px;
            background: #f7f9fc;
            border-radius: 7px;
        }

        .summary-item small {
            display: block;
            color: #718096;
            margin-bottom: 8px;
        }

        .summary-item strong {
            color: #17365d;
            font-size: 17px;
        }

        .actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        @media print {
            body {
                background: white;
                padding: 0;
            }

            .no-print {
                display: none !important;
            }

            .box {
                box-shadow: none;
                border: 1px solid #ddd;
                break-inside: avoid;
            }

            table {
                min-width: 0;
            }

            th,
            td {
                font-size: 10px;
                padding: 7px;
            }
        }
    </style>
</head>

<body>

    <main class="container">

        <section class="box">
            <h1>Cari Hesap Ekstresi</h1>

            <h2><?= e($account['account_name']) ?></h2>

            <p class="muted">
                Cari Kodu: <?= e($account['account_code'] ?: 'Tanımlanmamış') ?>
            </p>

            <p>
                Rapor Tarihi: <?= date('d.m.Y H:i') ?>
            </p>
        </section>

        <section class="box no-print">

            <h2>Tarih Aralığı</h2>

            <form method="GET" class="filters">

                <input type="hidden" name="id" value="<?= (int)$accountId ?>">

                <div class="field">
                    <label>Başlangıç Tarihi</label>
                    <input
                        type="date"
                        name="start_date"
                        value="<?= e($startDate) ?>">
                </div>

                <div class="field">
                    <label>Bitiş Tarihi</label>
                    <input
                        type="date"
                        name="end_date"
                        value="<?= e($endDate) ?>">
                </div>

                <button type="submit">Filtrele</button>

                <a class="back" href="cari-ekstre.php?id=<?= (int)$accountId ?>">
                    Tüm Hareketler
                </a>

            </form>

        </section>

        <section class="box">

            <h2>Dönem Açılış Bakiyeleri</h2>

            <?php if (empty($openingBalances)): ?>
                <p class="muted">Seçilen dönem öncesinde hareket bulunmuyor.</p>
            <?php else: ?>

                <div class="summary">
                    <?php foreach ($openingBalances as $currency => $balance): ?>
                        <div class="summary-item">
                            <small><?= e($currency) ?> Açılış Bakiyesi</small>
                            <strong><?= e(balanceText($balance)) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>

            <?php endif; ?>

        </section>

        <section class="box">

            <h2>Hareketler</h2>

            <?php if (empty($visibleMovements)): ?>

                <p class="muted">Seçilen tarih aralığında hareket bulunmuyor.</p>

            <?php else: ?>

                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>Tarih</th>
                                <th>İşlem Türü</th>
                                <th>Açıklama</th>
                                <th>Borç</th>
                                <th>Alacak</th>
                                <th>Para Birimi</th>
                                <th>Yürüyen Bakiye</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($visibleMovements as $movement): ?>

                                <tr>

                                    <td><?= e($movement['transaction_date']) ?></td>

                                    <td>
                                        <?= e($typeNames[$movement['transaction_type']] ?? 'Diğer') ?>
                                    </td>

                                    <td><?= e($movement['description'] ?: '-') ?></td>

                                    <td class="debit">
                                        <?php if ($movement['direction'] === 'debit'): ?>
                                            <?= number_format((float)$movement['amount'], 2, ',', '.') ?>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>

                                    <td class="credit">
                                        <?php if ($movement['direction'] === 'credit'): ?>
                                            <?= number_format((float)$movement['amount'], 2, ',', '.') ?>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>

                                    <td><?= e($movement['currency_code']) ?></td>

                                    <td>
                                        <?= e(balanceText((float)$movement['running_balance'])) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

        <section class="box">

            <h2>Güncel Bakiye</h2>

            <div class="summary">

                <?php foreach ($runningBalances as $currency => $balance): ?>

                    <div class="summary-item">
                        <small><?= e($currency) ?> Bakiye</small>
                        <strong><?= e(balanceText($balance)) ?></strong>
                    </div>

                <?php endforeach; ?>

            </div>

        </section>

        <div class="actions no-print">

            <button onclick="window.print()">Yazdır / PDF Kaydet</button>

            <a class="back" href="cari-detay.php?id=<?= (int)$accountId ?>">
                Cari Detaya Dön
            </a>

        </div>

    </main>

</body>

</html>