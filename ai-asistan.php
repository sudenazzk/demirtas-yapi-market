<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
if (!hasPermission($pdo, 'dashboard.view')) {
    http_response_code(403);
    exit('Bu ekran patron yetkisi gerektirir.');
}

$question = trim($_POST['question'] ?? '');
$answer = '';
$blocked = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Güvenlik doğrulaması başarısız.');
    }

    $q = mb_strtolower($question, 'UTF-8');
    $writeKeywords = ['sil','güncelle','değiştir','iptal et','ekle','fatura kes','ödeme kaydet','stok düş'];
    foreach ($writeKeywords as $keyword) {
        if (mb_stripos($q, $keyword, 0, 'UTF-8') !== false) {
            $blocked = true;
            $answer = 'Bu asistan salt okunur modda çalışır. Kayıt değiştirme veya silme işlemi yapılamaz.';
            break;
        }
    }

    if (!$blocked && $question !== '') {
        if (mb_stripos($q, 'en çok borcu') !== false || mb_stripos($q, 'borçlu') !== false) {
            $rows = $pdo->query(
                "SELECT a.account_name,
                        SUM(CASE WHEN t.direction='debit' THEN t.amount ELSE -t.amount END) AS balance
                 FROM account_transactions t
                 JOIN accounts a ON a.account_id=t.account_id
                 WHERE t.currency_code='TRY'
                 GROUP BY a.account_id,a.account_name
                 HAVING balance>0
                 ORDER BY balance DESC LIMIT 5"
            )->fetchAll(PDO::FETCH_ASSOC);
            $lines = [];
            foreach ($rows as $i=>$row) {
                $lines[] = ($i+1).'. '.htmlspecialchars($row['account_name']).': '.number_format((float)$row['balance'],2,',','.').' TL';
            }
            $answer = $lines ? implode('<br>', $lines) : 'Borcu olan aktif cari bulunamadı.';
        } elseif (mb_stripos($q, 'çimento') !== false && (mb_stripos($q, 'hafta') !== false || mb_stripos($q, 'satış') !== false)) {
            $row = $pdo->query(
                "SELECT COALESCE(SUM(l.quantity),0) quantity,
                        COALESCE(SUM(l.line_total),0) amount
                 FROM sales_invoice_lines l
                 JOIN products p ON p.product_id=l.product_id
                 JOIN sales_invoices i ON i.invoice_id=l.invoice_id
                 WHERE p.category_id=(SELECT category_id FROM product_categories WHERE category_name='Çimento' LIMIT 1)
                   AND i.invoice_date>=DATE_SUB(CURDATE(),INTERVAL 7 DAY)"
            )->fetch(PDO::FETCH_ASSOC);
            $answer = 'Son 7 gündeki çimento satışı: '.number_format((float)$row['quantity'],2,',','.').' birim, '.number_format((float)$row['amount'],2,',','.').' TL.';
        } else {
            $todaySales = (float)$pdo->query("SELECT COALESCE(SUM(grand_total),0) FROM sales_invoices WHERE invoice_date=CURDATE() AND status<> 'cancelled'")->fetchColumn();
            $todayPayment = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date=CURDATE() AND status IN ('received','cleared')")->fetchColumn();
            $answer = 'Bugünkü satış '.number_format($todaySales,2,',','.').' TL; tahsilat '.number_format($todayPayment,2,',','.').' TL. Diğer sorular: “Bu ay en çok borcu olan 5 müşteri kim?” veya “Son haftada çimento satışı ne durumda?”';
        }
    }
}
?>
<!doctype html>
<html lang="tr">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>YapıRota Asistan</title><style>body{margin:0;font-family:Arial;background:#f3f5f9}.wrap{max-width:850px;margin:auto;padding:24px}.box{background:#fff;border-radius:9px;padding:22px;margin-bottom:16px}textarea,input{width:100%;box-sizing:border-box;padding:12px;border:1px solid #cbd5e1;border-radius:6px}button{margin-top:10px;padding:11px 16px;border:0;border-radius:6px;background:#17365d;color:#fff}.answer{background:#eef4f8;padding:15px;border-radius:7px}</style></head>
<body><div class="wrap"><div class="box"><a href="index.php">← Ana panel</a><h1>Yapay Zekâ Asistanı</h1><p>Salt okunur veri soruları. Kayıt değiştirme yetkisi yoktur.</p></div>
<div class="box"><form method="post"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>"><textarea name="question" rows="3" placeholder="Örn: Bu ay en çok borcu olan 5 müşteri kim?"><?=htmlspecialchars($question)?></textarea><button type="submit">Sor</button></form></div>
<?php if($answer):?><div class="box answer"><?=($blocked?$answer:$answer)?></div><?php endif?>
</div></body></html>
