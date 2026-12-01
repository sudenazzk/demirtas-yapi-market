<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
requirePermission($pdo, 'orders.view');
$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$message = trim($_GET['ok'] ?? '');
$error = '';

if (!$orderId) exit('Geçersiz sipariş.');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) throw new RuntimeException('Güvenlik doğrulaması başarısız.');

        $pdo->beginTransaction();
        $orderStmt = $pdo->prepare("SELECT * FROM sales_orders WHERE order_id=? FOR UPDATE");
        $orderStmt->execute([$orderId]);
        $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) throw new RuntimeException('Sipariş bulunamadı.');

        $action = $_POST['action'] ?? '';
        if ($action === 'approve') {
            if (!hasPermission($pdo, 'orders.approve') && !hasPermission($pdo, 'accounts.manage')) throw new RuntimeException('Onay yetkiniz yok.');
            $pdo->prepare("UPDATE sales_orders SET status='approved' WHERE order_id=?")->execute([$orderId]);
            auditLog($pdo,'UPDATE','sales_orders',$orderId,$order,['status'=>'approved']);
            $pdo->commit();
            header('Location: siparis-detay.php?id='.$orderId.'&ok=Sipariş onaylandı');
            exit;
        }
        if ($action === 'cancel') {
            $pdo->prepare("UPDATE sales_orders SET status='cancelled' WHERE order_id=?")->execute([$orderId]);
            auditLog($pdo,'UPDATE','sales_orders',$orderId,$order,['status'=>'cancelled']);
            $pdo->commit();
            header('Location: siparis-detay.php?id='.$orderId.'&ok=Sipariş iptal edildi');
            exit;
        }
        if ($action !== 'invoice') throw new RuntimeException('Geçersiz işlem.');
        if (!in_array($order['status'], ['approved','partially_shipped'], true)) throw new RuntimeException('Sipariş faturalanabilir durumda değil.');
        if (!hasPermission($pdo, 'stock.manage') && !hasPermission($pdo, 'accounts.manage')) throw new RuntimeException('Fatura/stok yetkiniz yok.');

        $warehouseId = (int)($_POST['warehouse_id'] ?? 0);
        $invoiceDate = trim($_POST['invoice_date'] ?? '');
        $dueDate = trim($_POST['due_date'] ?? '');
        $shipQty = $_POST['ship_quantity'] ?? [];
        if ($warehouseId < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$invoiceDate)) throw new RuntimeException('Depo ve fatura tarihi zorunludur.');
        if ($dueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/',$dueDate)) throw new RuntimeException('Geçersiz vade tarihi.');

        $lines = $pdo->prepare("SELECT l.*,p.product_name,p.product_code FROM sales_order_lines l JOIN products p ON p.product_id=l.product_id WHERE l.order_id=?");
        $lines->execute([$orderId]);
        $orderLines = $lines->fetchAll(PDO::FETCH_ASSOC);
        $invoiceLines = [];
        foreach ($orderLines as $line) {
            $qty = (float)str_replace(',', '.', (string)($shipQty[$line['line_id']] ?? '0'));
            $remaining = (float)$line['quantity']-(float)$line['shipped_quantity'];
            if ($qty < 0 || $qty > $remaining + 0.000001) throw new RuntimeException('Geçersiz sevk miktarı: '.$line['product_name']);
            if ($qty <= 0) continue;

            $stockStmt = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN movement_type IN ('opening','receipt','transfer_in') THEN quantity WHEN movement_type IN ('issue','transfer_out') THEN -quantity ELSE 0 END),0) FROM stock_movements WHERE warehouse_id=? AND product_id=?");
            $stockStmt->execute([$warehouseId,$line['product_id']]);
            $available = (float)$stockStmt->fetchColumn();
            if ($available + 0.000001 < $qty) throw new RuntimeException('Yetersiz stok: '.$line['product_name']);

            $subtotal = round($qty*(float)$line['unit_price'],4);
            $discount = round((float)$line['line_discount']*$qty/(float)$line['quantity'],4);
            $net = round($subtotal-$discount,4);
            $vat = round($net*(float)$line['vat_rate']/100,4);
            $total = round($net+$vat,4);
            $invoiceLines[] = [
                'product_id'=>$line['product_id'],'quantity'=>$qty,'unit_price'=>(float)$line['unit_price'],
                'line_discount_percent'=>(float)$line['line_discount_percent'],'vat_rate'=>(float)$line['vat_rate'],
                'subtotal'=>$subtotal,'discount'=>$discount,'vat'=>$vat,'total'=>$total,
                'line_id'=>$line['line_id'],'product_name'=>$line['product_name']
            ];
        }
        if (!$invoiceLines) throw new RuntimeException('Faturalanacak sevk miktarı girin.');

        $invoiceSubtotal = array_sum(array_column($invoiceLines,'subtotal'));
        $invoiceDiscount = array_sum(array_column($invoiceLines,'discount'));
        $invoiceVat = array_sum(array_column($invoiceLines,'vat'));
        $invoiceGrand = array_sum(array_column($invoiceLines,'total'));

        $prefix='FTR-'.$invoiceDate;
        $count=$pdo->query("SELECT COUNT(*) FROM sales_invoices WHERE invoice_no LIKE ".$pdo->quote($prefix.'-%'))->fetchColumn();
        $invoiceNo=$prefix.'-'.str_pad((string)((int)$count+1),4,'0',STR_PAD_LEFT);

        $stmt=$pdo->prepare("INSERT INTO sales_invoices (invoice_no,order_id,account_id,invoice_date,due_date,currency_code,subtotal,discount_total,vat_total,grand_total,status,created_by) VALUES (?,?,?,?,?,?,?,?,?,?, 'issued',?)");
        $stmt->execute([$invoiceNo,$orderId,$order['account_id'],$invoiceDate,$dueDate ?: null,$order['currency_code'],$invoiceSubtotal,$invoiceDiscount,$invoiceVat,$invoiceGrand,(int)currentUser()['user_id']]);
        $invoiceId=(int)$pdo->lastInsertId();

        $lineStmt=$pdo->prepare("INSERT INTO sales_invoice_lines (invoice_id,product_id,quantity,unit_price,line_discount_percent,vat_rate,line_subtotal,line_discount,line_vat,line_total) VALUES (?,?,?,?,?,?,?,?,?,?)");
        $stockStmt=$pdo->prepare("INSERT INTO stock_movements (product_id,warehouse_id,movement_type,quantity,movement_date,description,source_key,created_by) VALUES (?,?,?,?,?,?,?,?)");
        $shippedStmt=$pdo->prepare("UPDATE sales_order_lines SET shipped_quantity=shipped_quantity+? WHERE line_id=?");
        foreach ($invoiceLines as $l) {
            $lineStmt->execute([$invoiceId,$l['product_id'],$l['quantity'],$l['unit_price'],$l['line_discount_percent'],$l['vat_rate'],$l['subtotal'],$l['discount'],$l['vat'],$l['total']]);
            $sourceKey='invoice-'.$invoiceId.'-'.$l['product_id'].'-'.$l['quantity'];
            $stockStmt->execute([$l['product_id'],$warehouseId,'issue',$l['quantity'],$invoiceDate,'Fatura sevki '.$invoiceNo,$sourceKey,(int)currentUser()['user_id']]);
            $shippedStmt->execute([$l['quantity'],$l['line_id']]);
        }

        $tx=$pdo->prepare("INSERT INTO account_transactions (account_id,transaction_type,direction,amount,currency_code,transaction_date,due_date,description,source_key) VALUES (?,'invoice','debit',?,?,?,?,'Fatura '.$invoiceNo,?)");
        $tx->execute([$order['account_id'],$invoiceGrand,$order['currency_code'],$invoiceDate,$dueDate ?: null,'invoice-'.$invoiceId]);

        $remainingStmt=$pdo->prepare("SELECT COALESCE(SUM(quantity-shipped_quantity),0) FROM sales_order_lines WHERE order_id=?");
        $remainingStmt->execute([$orderId]);
        $remaining=(float)$remainingStmt->fetchColumn();
        $pdo->prepare("UPDATE sales_orders SET status=? WHERE order_id=?")->execute([$remaining <= 0.000001?'shipped':'partially_shipped',$orderId]);
        auditLog($pdo,'INSERT','sales_invoices',$invoiceId,null,['invoice_no'=>$invoiceNo,'order_id'=>$orderId,'grand_total'=>$invoiceGrand]);
        $pdo->commit();
        header('Location: siparis-detay.php?id='.$orderId.'&ok='.rawurlencode('Fatura '.$invoiceNo.' kesildi'));
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error=$e->getMessage();
    }
}

$order=$pdo->query("SELECT o.*,a.account_name,a.risk_limit,a.risk_limit_mode FROM sales_orders o JOIN accounts a ON a.account_id=o.account_id WHERE o.order_id=".(int)$orderId)->fetch(PDO::FETCH_ASSOC);
if(!$order) exit('Sipariş bulunamadı.');
$lines=$pdo->query("SELECT l.*,p.product_name,p.product_code FROM sales_order_lines l JOIN products p ON p.product_id=l.product_id WHERE l.order_id=".(int)$orderId)->fetchAll(PDO::FETCH_ASSOC);
$warehouses=$pdo->query("SELECT warehouse_id,warehouse_name FROM warehouses WHERE is_active=1 ORDER BY warehouse_name")->fetchAll(PDO::FETCH_ASSOC);
$invoices=$pdo->query("SELECT * FROM sales_invoices WHERE order_id=".(int)$orderId." ORDER BY invoice_id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sipariş Detayı</title><style>body{margin:0;font-family:Arial;background:#f3f5f9}.wrap{max-width:1100px;margin:auto;padding:24px}.box{background:#fff;padding:20px;border-radius:9px;margin-bottom:16px}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ddd;padding:9px}input,select{padding:8px}.error{color:#b91c1c}button{padding:9px 12px;border:0;border-radius:5px;background:#17365d;color:#fff}</style></head><body><div class="wrap">
<div class="box"><a href="siparis.php">← Siparişler</a><h1><?=htmlspecialchars($order['order_no'])?></h1><p><?=htmlspecialchars($order['account_name'])?> · <?=htmlspecialchars($order['status'])?> · <?=number_format((float)$order['grand_total'],2,',','.')?> <?=htmlspecialchars($order['currency_code'])?></p><?php if($message):?><p style="color:#166534"><?=htmlspecialchars($message)?></p><?php endif?><?php if($error):?><p class="error"><?=htmlspecialchars($error)?></p><?php endif?></div>
<div class="box"><h2>Kesilen Faturalar</h2><?php if(!$invoices):?><p>Bu sipariş için fatura bulunmuyor.</p><?php else:?><table><thead><tr><th>Fatura</th><th>Tarih</th><th>Toplam</th><th>Durum</th><th>UBL-TR XML</th></tr></thead><tbody><?php foreach($invoices as$i):?><tr><td><?=htmlspecialchars($i['invoice_no'])?></td><td><?=$i['invoice_date']?></td><td><?=number_format((float)$i['grand_total'],2,',','.')?> <?=$i['currency_code']?></td><td><?=$i['status']?></td><td><a href="fatura-xml.php?id=<?=$i['invoice_id']?>">İndir</a></td></tr><?php endforeach?></tbody></table><?php endif?></div>
<?php if($order['status']==='pending_approval'):?><div class="box"><form method="post"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>"><button name="action" value="approve">Patron Onayı</button><button name="action" value="cancel" style="background:#991b1b">İptal</button></form></div><?php endif?>
<?php if(in_array($order['status'],['approved','partially_shipped'],true)):?>
<div class="box"><h2>Kısmi Sevk / Fatura</h2><form method="post"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>">
<input type="hidden" name="action" value="invoice">
<label>Depo <select name="warehouse_id"><option value="">Seçin</option><?php foreach($warehouses as $w):?><option value="<?=$w['warehouse_id']?>"><?=htmlspecialchars($w['warehouse_name'])?></option><?php endforeach?></select></label>
<label>Fatura tarihi <input type="date" name="invoice_date" value="<?=date('Y-m-d')?>"></label>
<label>Vade <input type="date" name="due_date"></label>
<table><thead><tr><th>Ürün</th><th>Sipariş</th><th>Sevk Edilen</th><th>Kalan</th><th>Bu Sevk</th></tr></thead><tbody>
<?php foreach($lines as $l):$remaining=(float)$l['quantity']-(float)$l['shipped_quantity'];?><tr><td><?=htmlspecialchars($l['product_code'].' '.$l['product_name'])?></td><td><?=$l['quantity']?></td><td><?=$l['shipped_quantity']?></td><td><?=$remaining?></td><td><input name="ship_quantity[<?=$l['line_id']?>]" value="<?=$remaining>0?$remaining:'0'?>" <?=($remaining<=0?'disabled':'')?>></td></tr><?php endforeach?>
</tbody></table><button type="submit">Fatura Kes ve Stoktan Düş</button></form></div>
<?php endif?>
</div></body></html>
