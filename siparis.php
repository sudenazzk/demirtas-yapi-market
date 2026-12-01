<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
requirePermission($pdo, 'accounts.view');
requirePermission($pdo, 'orders.create');

$user = currentUser();
$message = '';
$error = '';

$accounts = $pdo->query("SELECT account_id, account_code, account_name, risk_limit, risk_limit_mode, risk_limit_currency FROM accounts WHERE account_type IN ('customer','both') AND is_active=1 ORDER BY account_name")->fetchAll(PDO::FETCH_ASSOC);
$products = $pdo->query("SELECT product_id, product_code, product_name, sale_price, vat_rate FROM products WHERE is_active=1 ORDER BY product_name")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Güvenlik doğrulaması başarısız.');
        }

        $accountId = (int)($_POST['account_id'] ?? 0);
        $orderDate = trim($_POST['order_date'] ?? '');
        $currency = in_array($_POST['currency_code'] ?? 'TRY', ['TRY','EUR','USD'], true) ? $_POST['currency_code'] : 'TRY';
        $generalDiscount = (float)str_replace(',', '.', trim($_POST['general_discount'] ?? '0'));
        $productIds = $_POST['product_id'] ?? [];
        $quantities = $_POST['quantity'] ?? [];
        $prices = $_POST['unit_price'] ?? [];
        $discounts = $_POST['line_discount'] ?? [];

        if ($accountId < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $orderDate)) {
            throw new RuntimeException('Cari ve sipariş tarihi zorunludur.');
        }
        if ($generalDiscount < 0 || $generalDiscount > 100) {
            throw new RuntimeException('Genel iskonto 0-100 arasında olmalıdır.');
        }

        $pdo->beginTransaction();
        $accountStmt = $pdo->prepare("SELECT * FROM accounts WHERE account_id=? AND is_active=1");
        $accountStmt->execute([$accountId]);
        $account = $accountStmt->fetch(PDO::FETCH_ASSOC);
        if (!$account) {
            throw new RuntimeException('Cari hesap bulunamadı.');
        }

        $lines = [];
        $subtotal = 0.0;
        $vatTotal = 0.0;
        foreach ($productIds as $index => $productId) {
            $productId = (int)$productId;
            $quantity = (float)str_replace(',', '.', (string)($quantities[$index] ?? '0'));
            $unitPrice = (float)str_replace(',', '.', (string)($prices[$index] ?? '0'));
            $lineDiscount = (float)str_replace(',', '.', (string)($discounts[$index] ?? '0'));
            if ($productId < 1 || $quantity <= 0 || $unitPrice < 0 || $lineDiscount < 0 || $lineDiscount > 100) {
                continue;
            }

            $productStmt = $pdo->prepare("SELECT product_name, vat_rate FROM products WHERE product_id=? AND is_active=1");
            $productStmt->execute([$productId]);
            $product = $productStmt->fetch(PDO::FETCH_ASSOC);
            if (!$product) {
                throw new RuntimeException('Geçersiz ürün seçildi.');
            }
            $vatRate = (float)$product['vat_rate'];
            $lineSubtotal = round($quantity * $unitPrice, 4);
            $lineDiscountAmount = round($lineSubtotal * $lineDiscount / 100, 4);
            $lineNet = round($lineSubtotal - $lineDiscountAmount, 4);
            $lineVat = round($lineNet * $vatRate / 100, 4);
            $lineTotal = round($lineNet + $lineVat, 4);
            $subtotal += $lineSubtotal;
            $vatTotal += $lineVat;
            $lines[] = [
                'product_id'=>$productId, 'quantity'=>$quantity, 'unit_price'=>$unitPrice,
                'line_discount'=>$lineDiscount, 'vat_rate'=>$vatRate,
                'line_subtotal'=>$lineSubtotal, 'line_discount_amount'=>$lineDiscountAmount,
                'line_vat'=>$lineVat, 'line_total'=>$lineTotal
            ];
        }
        if (!$lines) {
            throw new RuntimeException('En az bir geçerli sipariş satırı ekleyin.');
        }

        $lineDiscountTotal = array_sum(array_column($lines, 'line_discount_amount'));
        $generalDiscountAmount = round(($subtotal - $lineDiscountTotal) * $generalDiscount / 100, 4);
        $vatTotal = 0.0;
        $grandTotal = 0.0;
        $baseForGeneral = $subtotal - $lineDiscountTotal;
        foreach ($lines as &$line) {
            $generalShare = $baseForGeneral > 0
                ? $generalDiscountAmount * ($line['line_subtotal'] - $line['line_discount_amount']) / $baseForGeneral
                : 0.0;
            $lineNet = round($line['line_subtotal'] - $line['line_discount_amount'] - $generalShare, 4);
            $line['line_vat'] = round($lineNet * $line['vat_rate'] / 100, 4);
            $line['line_total'] = round($lineNet + $line['line_vat'], 4);
            $line['general_share'] = round($generalShare, 4);
            $vatTotal += $line['line_vat'];
            $grandTotal += $line['line_total'];
        }
        unset($line);

        $balanceStmt = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN direction='debit' THEN amount ELSE -amount END),0) FROM account_transactions WHERE account_id=? AND currency_code=?");
        $balanceStmt->execute([$accountId, $currency]);
        $currentBalance = (float)$balanceStmt->fetchColumn();

        $needsApproval = false;
        if ($account['risk_limit_mode'] === 'limited' && (float)$account['risk_limit'] >= 0) {
            $needsApproval = ($currentBalance + $grandTotal) > (float)$account['risk_limit'];
        }

        $prefix = 'SP-' . date('Ymd');
        $numberStmt = $pdo->prepare("SELECT COUNT(*) FROM sales_orders WHERE order_no LIKE ?");
        $numberStmt->execute([$prefix . '-%']);
        $orderNo = $prefix . '-' . str_pad((string)((int)$numberStmt->fetchColumn() + 1), 4, '0', STR_PAD_LEFT);

        $stmt = $pdo->prepare("INSERT INTO sales_orders (order_no,account_id,status,order_date,currency_code,subtotal,discount_total,vat_total,grand_total,notes,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([
            $orderNo, $accountId, $needsApproval ? 'pending_approval':'approved', $orderDate, $currency,
            round($subtotal,4), round($lineDiscountTotal+$generalDiscountAmount,4),
            round($vatTotal,4),
            $grandTotal, trim($_POST['notes'] ?? ''), (int)$user['user_id']
        ]);
        $orderId = (int)$pdo->lastInsertId();

        $lineStmt = $pdo->prepare("INSERT INTO sales_order_lines (order_id,product_id,quantity,unit_price,line_discount_percent,vat_rate,line_subtotal,line_discount,line_vat,line_total,shipped_quantity) VALUES (?,?,?,?,?,?,?,?,?,?,0)");
        foreach ($lines as $line) {
            $lineDiscountAmount = $line['line_discount_amount'] + ($line['general_share'] ?? 0);
            $lineStmt->execute([
                $orderId,$line['product_id'],$line['quantity'],$line['unit_price'],$line['line_discount'],
                $line['vat_rate'],$line['line_subtotal'],$lineDiscountAmount,$line['line_vat'],$line['line_total']
            ]);
        }

        auditLog($pdo, 'INSERT', 'sales_orders', $orderId, null, [
            'order_no'=>$orderNo,'account_id'=>$accountId,'status'=>$needsApproval?'pending_approval':'approved','grand_total'=>$grandTotal
        ]);
        $pdo->commit();
        $message = $needsApproval ? 'Sipariş risk limiti nedeniyle patron onayına gönderildi.' : 'Sipariş oluşturuldu.';
        header('Location: siparis-detay.php?id='.$orderId.'&ok='.rawurlencode($message));
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}

$orders = $pdo->query("SELECT o.*,a.account_name FROM sales_orders o JOIN accounts a ON a.account_id=o.account_id ORDER BY o.order_id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Satış Siparişleri | YapıRota</title>
<style>
body{margin:0;font-family:Arial,sans-serif;background:#f3f5f9;color:#263238}.wrap{max-width:1250px;margin:auto;padding:24px}.box{background:#fff;border-radius:9px;padding:20px;margin-bottom:18px}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ddd;padding:9px;text-align:left}input,select{padding:9px;border:1px solid #cbd5e1;border-radius:5px}.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}.line{display:grid;grid-template-columns:2fr 1fr 1fr 1fr 1fr;gap:8px;margin-bottom:8px}button{padding:10px 14px;border:0;border-radius:5px;background:#17365d;color:#fff}.error{color:#b91c1c}.message{color:#166534}@media(max-width:700px){.grid,.line{grid-template-columns:1fr}}
</style>
</head>
<body><div class="wrap">
<div class="box"><h1>Satış Siparişleri</h1><a href="index.php">Ana panel</a></div>
<?php if($error):?><div class="box error"><?=htmlspecialchars($error)?></div><?php endif?>
<div class="box">
<form method="post">
<input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>">
<div class="grid">
<label>Cari<select name="account_id" required><option value="">Seçin</option><?php foreach($accounts as $a):?><option value="<?=$a['account_id']?>"><?=htmlspecialchars($a['account_name'])?></option><?php endforeach?></select></label>
<label>Sipariş tarihi<input type="date" name="order_date" value="<?=date('Y-m-d')?>" required></label>
<label>Para birimi<select name="currency_code"><option>TRY</option><option>EUR</option><option>USD</option></select></label>
<label>Genel iskonto %<input name="general_discount" value="0"></label>
<label>Not<input name="notes"></label>
</div>
<h3>Sipariş Satırları</h3>
<div id="lines">
<div class="line">
<select name="product_id[]"><option value="">Ürün seçin</option><?php foreach($products as $p):?><option value="<?=$p['product_id']?>" data-price="<?=$p['sale_price']?>"><?=htmlspecialchars($p['product_code'].' '.$p['product_name'])?></option><?php endforeach?></select>
<input name="quantity[]" placeholder="Miktar" required>
<input name="unit_price[]" placeholder="Birim fiyat" required>
<input name="line_discount[]" value="0" placeholder="Satır iskonto %">
<button type="button" onclick="this.parentElement.remove()">Sil</button>
</div>
</div>
<button type="button" onclick="addLine()">Satır ekle</button>
<button type="submit">Sipariş oluştur</button>
</form>
</div>
<div class="box"><h2>Son Siparişler</h2><table><thead><tr><th>Sipariş</th><th>Cari</th><th>Tarih</th><th>Durum</th><th>Toplam</th><th></th></tr></thead><tbody>
<?php foreach($orders as $o):?><tr><td><?=$o['order_no']?></td><td><?=htmlspecialchars($o['account_name'])?></td><td><?=$o['order_date']?></td><td><?=$o['status']?></td><td><?=number_format((float)$o['grand_total'],2,',','.')?> <?=$o['currency_code']?></td><td><a href="siparis-detay.php?id=<?=$o['order_id']?>">Detay</a></td></tr><?php endforeach?>
</tbody></table></div>
</div>
<script>
function addLine(){const e=document.querySelector('.line').cloneNode(true);e.querySelectorAll('input').forEach(i=>i.value=i.name==='line_discount[]'?'0':'');document.querySelector('#lines').appendChild(e)}
</script>
</body></html>
