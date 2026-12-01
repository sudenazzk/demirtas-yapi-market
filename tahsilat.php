<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
requirePermission($pdo,'payments.view');
requirePermission($pdo,'payments.create');
$message='';$error='';

if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!verifyCsrfToken($_POST['csrf_token']??null)) throw new RuntimeException('Güvenlik doğrulaması başarısız.');
  if(($_POST['action']??'')==='clear_check'){
   $paymentId=(int)($_POST['payment_id']??0);
   $pdo->beginTransaction();
   $q=$pdo->prepare("SELECT * FROM payments WHERE payment_id=? AND payment_method='check' FOR UPDATE");
   $q->execute([$paymentId]);$payment=$q->fetch(PDO::FETCH_ASSOC);
   if(!$payment) throw new RuntimeException('Çek kaydı bulunamadı.');
   $pdo->prepare("UPDATE payments SET status='cleared' WHERE payment_id=?")->execute([$paymentId]);
   $tx=$pdo->prepare("INSERT INTO account_transactions (account_id,transaction_type,direction,amount,currency_code,transaction_date,due_date,description,source_key) VALUES (?,'payment','credit',?,?,?,?,?,?)");
   $tx->execute([$payment['account_id'],$payment['amount'],$payment['currency_code'],$payment['due_date'] ?: date('Y-m-d'),$payment['due_date'],$payment['reference_no']?'Çek tahsilatı '.$payment['reference_no']:'Çek tahsilatı','check-'.$paymentId]);
   auditLog($pdo,'UPDATE','payments',$paymentId,['status'=>'pending'],['status'=>'cleared']);
   $pdo->commit();$message='Çek tahsilatı karşılandı olarak kaydedildi.';
  } else {
  $accountId=(int)($_POST['account_id']??0);$invoiceId=(int)($_POST['invoice_id']??0);
  $method=$_POST['payment_method']??'';$amount=(float)str_replace(',','.',trim($_POST['amount']??'0'));
  $currency=$_POST['currency_code']??'TRY';$date=trim($_POST['payment_date']??'');$due=trim($_POST['due_date']??'');$reference=trim($_POST['reference_no']??'');
  if(!in_array($method,['cash','eft','credit_card','check'],true)||$amount<=0||$accountId<1) throw new RuntimeException('Tahsilat bilgileri geçersiz.');
  $pdo->beginTransaction();
  $allowedInvoice=null;
  if($invoiceId>0){
   $s=$pdo->prepare("SELECT invoice_id,account_id,currency_code FROM sales_invoices WHERE invoice_id=?");
   $s->execute([$invoiceId]);
   $allowedInvoice=$s->fetch(PDO::FETCH_ASSOC);
   if(!$allowedInvoice || (int)$allowedInvoice['account_id'] !== $accountId) {
    throw new RuntimeException('Fatura cariyle uyumsuz.');
   }
  }
  $status=$method==='check'?'pending':'received';
  $stmt=$pdo->prepare("INSERT INTO payments (account_id,invoice_id,payment_method,amount,currency_code,payment_date,due_date,reference_no,status,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)");
  $stmt->execute([$accountId,$invoiceId>0?$invoiceId:null,$method,$amount,$currency,$date,$due?:null,$reference,$status,(int)currentUser()['user_id']]);
  $paymentId=(int)$pdo->lastInsertId();
  if($method!== 'check'){
   $tx=$pdo->prepare("INSERT INTO account_transactions (account_id,transaction_type,direction,amount,currency_code,transaction_date,due_date,description,source_key) VALUES (?,'payment','credit',?,?,?,?,?,?)");
   $tx->execute([$accountId,$amount,$currency,$date,$due?:null,'Tahsilat '.$reference,'payment-'.$paymentId]);
  }
  auditLog($pdo,'INSERT','payments',$paymentId,null,['account_id'=>$accountId,'amount'=>$amount,'method'=>$method,'status'=>$status]);
  $pdo->commit();$message='Tahsilat kaydedildi.';
  }
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage();}
}
$accounts=$pdo->query("SELECT account_id,account_name FROM accounts WHERE account_type IN ('customer','both') AND is_active=1 ORDER BY account_name")->fetchAll(PDO::FETCH_ASSOC);
$payments=$pdo->query("SELECT p.*,a.account_name FROM payments p JOIN accounts a ON a.account_id=p.account_id ORDER BY p.payment_id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Tahsilatlar</title><style>body{margin:0;font-family:Arial;background:#f3f5f9}.wrap{max-width:1100px;margin:auto;padding:24px}.box{background:#fff;border-radius:9px;padding:20px;margin-bottom:16px}input,select{padding:9px;border:1px solid #ccc;border-radius:5px}button{padding:9px 14px;background:#17365d;color:#fff;border:0;border-radius:5px}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ddd;padding:8px}.error{color:#b91c1c}</style></head><body><div class="wrap"><div class="box"><a href="index.php">← Ana panel</a><h1>Tahsilat</h1><?php if($message):?><p style="color:#166534"><?=htmlspecialchars($message)?></p><?php endif?><?php if($error):?><p class="error"><?=htmlspecialchars($error)?></p><?php endif?></div>
<div class="box"><form method="post"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>">
<select name="account_id" required><option value="">Cari seçin</option><?php foreach($accounts as$a):?><option value="<?=$a['account_id']?>"><?=htmlspecialchars($a['account_name'])?></option><?php endforeach?></select>
<select name="payment_method"><option value="cash">Nakit</option><option value="eft">Havale/EFT</option><option value="credit_card">Kredi kartı</option><option value="check">Çek</option></select>
<input name="amount" placeholder="Tutar" required><select name="currency_code"><option>TRY</option><option>EUR</option><option>USD</option></select>
<input type="date" name="payment_date" value="<?=date('Y-m-d')?>" required><input type="date" name="due_date" placeholder="Çek vadesi"><input name="reference_no" placeholder="Referans/Çek no"><input name="invoice_id" placeholder="Fatura ID (opsiyonel)">
<button type="submit">Tahsilatı Kaydet</button></form></div>
<div class="box"><table><thead><tr><th>Cari</th><th>Yöntem</th><th>Tutar</th><th>Tarih</th><th>Vade</th><th>Durum</th><th>Referans</th></tr></thead><tbody><?php foreach($payments as$p):?><tr><td><?=htmlspecialchars($p['account_name'])?></td><td><?=$p['payment_method']?></td><td><?=number_format((float)$p['amount'],2,',','.')?> <?=$p['currency_code']?></td><td><?=$p['payment_date']?></td><td><?=$p['due_date']?></td><td><?=$p['status']?></td><td><?=htmlspecialchars($p['reference_no'])?><?php if($p['payment_method']==='check'&&$p['status']==='pending'):?><form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>"><input type="hidden" name="action" value="clear_check"><input type="hidden" name="payment_id" value="<?=$p['payment_id']?>"><button>Çeki Karşıla</button></form><?php endif?></td></tr><?php endforeach?></tbody></table></div></div></body></html>
