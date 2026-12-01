<?php

declare(strict_types=1);

ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requirePermission($pdo, 'demo_requests.view');

$user = currentUser();

// Talep durumunu güncelle ve audit log oluştur
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Geçersiz güvenlik tokenı.');
    }

    $requestId = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
    $status = $_POST['status'] ?? '';

    $allowedStatuses = ['new', 'contacted', 'completed', 'cancelled'];

    if ($requestId && in_array($status, $allowedStatuses, true)) {

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT status FROM demo_requests
                 WHERE request_id = ? FOR UPDATE"
            );
            $stmt->execute([$requestId]);

            $oldRequest = $stmt->fetch();

            if ($oldRequest) {

                $oldStatus = $oldRequest['status'];

                if ($oldStatus !== $status) {

                    $stmt = $pdo->prepare(
                        "UPDATE demo_requests
                         SET status = ?
                         WHERE request_id = ?"
                    );
                    $stmt->execute([$status, $requestId]);

                    $stmt = $pdo->prepare(
                        "INSERT INTO audit_logs
                        (user_id, action_type, table_name, record_id,
                         old_values, new_values, description, ip_address)
                        VALUES (?, 'UPDATE', 'demo_requests', ?, ?, ?, ?, ?)"
                    );

                    $stmt->execute([
                        $user['user_id'] ?? null,
                        (string)$requestId,
                        json_encode(
                            ['status' => $oldStatus],
                            JSON_UNESCAPED_UNICODE
                        ),
                        json_encode(
                            ['status' => $status],
                            JSON_UNESCAPED_UNICODE
                        ),
                        'Demo talebi durumu güncellendi.',
                        $_SERVER['REMOTE_ADDR'] ?? null
                    ]);
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());
            http_response_code(500);
            exit('İşlem kaydedilemedi. Hata: ' .
                htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
    }

    header('Location: demo-yonetim.php');
    exit;
}

// Demo taleplerini getir
$stmt = $pdo->query(
    "SELECT * FROM demo_requests ORDER BY created_at DESC"
);

$requests = $stmt->fetchAll();

// İstatistikler
$totalRequests = count($requests);

$newRequests = count(array_filter(
    $requests,
    fn($r) => $r['status'] === 'new'
));

$completedRequests = count(array_filter(
    $requests,
    fn($r) => $r['status'] === 'completed'
));

// Durum isimleri
$labels = [
    'new' => 'Yeni',
    'contacted' => 'İletişime Geçildi',
    'completed' => 'Tamamlandı',
    'cancelled' => 'İptal'
];

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Demo Talepleri Yönetimi | YapıRota</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            margin: 0;
            padding: 30px;
            color: #222;
        }

        .container {
            max-width: 1200px;
            margin: auto;
        }

        h1 {
            color: #17365d;
            margin-bottom: 8px;
        }

        .welcome {
            color: #666;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-top: 25px;
        }

        .stat {
            background: white;
            padding: 22px;
            border-radius: 10px;
            box-shadow: 0 2px 8px #00000010;
            border-left: 4px solid #17365d;
        }

        .stat h3 {
            color: #666;
            font-size: 14px;
            margin: 0 0 12px;
        }

        .stat p {
            font-size: 30px;
            font-weight: bold;
            color: #17365d;
            margin: 0;
        }

        .card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-top: 25px;
            box-shadow: 0 2px 8px #00000010;
        }

        .card h2 {
            color: #17365d;
            margin-top: 0;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }

        th,
        td {
            padding: 12px;
            border-bottom: 1px solid #eee;
            text-align: left;
            font-size: 14px;
        }

        th {
            background: #eef2f7;
            color: #17365d;
        }

        tr:hover {
            background: #fafbfc;
        }

        select,
        button {
            padding: 9px;
            border-radius: 5px;
            border: 1px solid #ccc;
        }

        button {
            background: #17365d;
            color: white;
            cursor: pointer;
            border: none;
            margin-top: 5px;
        }

        button:hover {
            background: #24558d;
        }

        .empty {
            padding: 25px;
            text-align: center;
            color: #777;
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 5px;
            background: #eef2f7;
            color: #17365d;
            font-size: 12px;
        }

        @media(max-width:700px) {
            body {
                padding: 12px;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .card {
                padding: 14px;
            }
        }
    </style>
</head>

<body>

    <div class="container">

        <h1>Demo Talepleri</h1>

        <p class="welcome">
            Hoş geldiniz,
            <?= htmlspecialchars(
                $user['full_name'] ?? 'Kullanıcı',
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </p>

        <!-- İstatistik Kartları -->
        <div class="stats">

            <div class="stat">
                <h3>Toplam Demo Talebi</h3>
                <p><?= $totalRequests ?></p>
            </div>

            <div class="stat">
                <h3>Yeni Talepler</h3>
                <p><?= $newRequests ?></p>
            </div>

            <div class="stat">
                <h3>Tamamlanan Talepler</h3>
                <p><?= $completedRequests ?></p>
            </div>

        </div>

        <!-- Talep Listesi -->
        <div class="card">

            <h2>Gelen Talepler (<?= $totalRequests ?>)</h2>

            <?php if (!$requests): ?>

                <div class="empty">
                    Henüz demo talebi bulunmuyor.
                </div>

            <?php else: ?>

                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>Ad Soyad</th>
                                <th>İşletme</th>
                                <th>Telefon</th>
                                <th>E-posta</th>
                                <th>Mesaj</th>
                                <th>Tarih</th>
                                <th>Durum</th>
                                <th>Güncelle</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($requests as $request): ?>

                                <tr>

                                    <td>
                                        <?= htmlspecialchars($request['full_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($request['business_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($request['phone'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($request['email'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($request['message'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($request['created_at'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <span class="status">
                                            <?= htmlspecialchars(
                                                $labels[$request['status']] ?? $request['status'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>

                                        <form method="POST">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

                                            <input
                                                type="hidden"
                                                name="request_id"
                                                value="<?= (int)$request['request_id'] ?>">

                                            <select name="status">

                                                <?php foreach ($labels as $value => $label): ?>

                                                    <option
                                                        value="<?= $value ?>"
                                                        <?= $request['status'] === $value ? 'selected' : '' ?>>
                                                        <?= $label ?>
                                                    </option>

                                                <?php endforeach; ?>

                                            </select>

                                            <button type="submit">Kaydet</button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    </div>

</body>

</html>