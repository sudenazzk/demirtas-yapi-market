<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
requirePermission($pdo, 'accounts.view');

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$batches = $pdo->query(
    'SELECT batch_id, source_file, file_sha256, review_file, status, accounts_total, products_total, started_at, updated_at
     FROM import_batches
     ORDER BY batch_id DESC'
)->fetchAll(PDO::FETCH_ASSOC);

$selectedBatch = filter_input(INPUT_GET, 'batch_id', FILTER_VALIDATE_INT);

$rows = [];
$summary = [];

if ($selectedBatch) {
    $stmt = $pdo->prepare(
        'SELECT review_status, COUNT(*) AS total
         FROM import_rows
         WHERE batch_id = ?
         GROUP BY review_status'
    );
    $stmt->execute([$selectedBatch]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $summary[$row['review_status']] = (int)$row['total'];
    }

    $stmt = $pdo->prepare(
        'SELECT source_sheet, source_row_number, source_key, review_status, review_note
         FROM import_rows
         WHERE batch_id = ?
           AND review_status IN (\'manual_review\', \'rejected\')
         ORDER BY source_sheet, source_row_number'
    );
    $stmt->execute([$selectedBatch]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Veri Aktarım Raporu</title>
  <style>
    body{font-family:Arial,sans-serif;background:#f3f5f9;margin:0;padding:24px}
    main{max-width:1200px;margin:auto}.box{background:#fff;padding:20px;border-radius:8px;margin-bottom:18px}
    table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ddd;padding:9px;text-align:left}
    .cards{display:flex;gap:12px}.card{background:#eef3f8;padding:12px;border-radius:7px;min-width:150px}
  </style>
</head>
<body>
<main>
  <div class="box">
    <h1>Veri Aktarım Raporu</h1>
    <p>Ham Excel dosyaları staging olarak korunur; onaysız satırlar üretim tablolarına aktarılmaz.</p>
    <p><a href="aktarim-yonetim.php">Veri Aktarım Yönetimine Git</a></p>
  </div>
  <div class="box">
    <table>
      <thead><tr><th>ID</th><th>Kaynak</th><th>Durum</th><th>Cari</th><th>Ürün</th><th>İnceleme</th></tr></thead>
      <tbody>
      <?php foreach ($batches as $batch): ?>
        <tr>
          <td><a href="?batch_id=<?= (int)$batch['batch_id'] ?>"><?= (int)$batch['batch_id'] ?></a></td>
          <td><?= e($batch['source_file']) ?></td>
          <td><?= e($batch['status']) ?></td>
          <td><?= (int)$batch['accounts_total'] ?></td>
          <td><?= (int)$batch['products_total'] ?></td>
          <td><?= e($batch['updated_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($selectedBatch): ?>
  <div class="box">
    <h2>Özet</h2>
    <div class="cards">
      <div class="card">Otomatik aday: <?= (int)($summary['auto_candidate'] ?? 0) ?></div>
      <div class="card">Manuel inceleme: <?= (int)($summary['manual_review'] ?? 0) ?></div>
      <div class="card">Onaylandı: <?= (int)($summary['approved'] ?? 0) ?></div>
      <div class="card">Reddedildi: <?= (int)($summary['rejected'] ?? 0) ?></div>
    </div>
  </div>
  <div class="box">
    <h2>Aktarılamayan / İncelenecek Satırlar</h2>
    <table>
      <thead><tr><th>Sayfa</th><th>Satır</th><th>Kaynak Anahtar</th><th>Durum</th><th>Gerekçe</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <td><?= e($row['source_sheet']) ?></td>
          <td><?= (int)$row['source_row_number'] ?></td>
          <td><?= e($row['source_key']) ?></td>
          <td><?= e($row['review_status']) ?></td>
          <td><?= e($row['review_note']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</main>
</body>
</html>
