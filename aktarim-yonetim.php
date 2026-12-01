<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
requirePermission($pdo,'accounts.manage');

$message='';$error='';

if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!verifyCsrfToken($_POST['csrf_token']??null))throw new RuntimeException('Güvenlik doğrulaması başarısız.');
  $action=$_POST['action']??'';
  $batchId=(int)($_POST['batch_id']??0);
  if($batchId<1)throw new RuntimeException('Geçerli bir aktarım batch seçilmedi.');
  $pdo->beginTransaction();

  if($action==='approve_row'){
   $rowId=(int)($_POST['import_row_id']??0);
   $s=$pdo->prepare("UPDATE import_rows SET review_status='approved',updated_at=CURRENT_TIMESTAMP WHERE import_row_id=? AND batch_id=?");
   $s->execute([$rowId,$batchId]);
   auditLog($pdo,'UPDATE','import_rows',$rowId,null,['review_status'=>'approved']);
   $pdo->commit();$message='Satır onaylandı.';
  }elseif($action==='import'){
   $accountImported=0;$accountManual=0;$productImported=0;$productManual=0;$opening=0;

   $rows=$pdo->prepare("SELECT * FROM import_rows WHERE batch_id=? AND source_sheet='Cariler'");
   $rows->execute([$batchId]);
   foreach($rows->fetchAll(PDO::FETCH_ASSOC) as$row){
    $status=$row['review_status'];
    if($status==='manual_review'||$status==='rejected'){$accountManual++;continue;}
    if($status!=='auto_candidate'&&$status!=='approved')continue;
    $raw=json_decode((string)$row['raw_data_json'],true);
    $norm=json_decode((string)$row['normalized_data_json'],true);
    if(!is_array($raw)||!is_array($norm))continue;
    $sourceKey=(string)$row['source_key'];
    $exists=$pdo->prepare("SELECT account_id FROM accounts WHERE source_key=?");
    $exists->execute([$sourceKey]);
    if($exists->fetchColumn())continue;
    $accountCode=$raw['Cari Kodu']??null;
    $accountName=$raw['Ünvan']??null;
    if(!$accountName)continue;
    $type=$norm['Tip Önerisi']??'unknown';
    if(!in_array($type,['customer','supplier','both','unknown'],true))$type='unknown';
    $direction=$norm['B/A Yön Önerisi']??null;
    $currency=$norm['Döviz Önerisi']??null;
    $risk=$norm['Risk Limiti Önerisi']??null;
    $riskMode=$risk===null?'unknown':'limited';
    $openingBalance=$norm['Açılış Bakiyesi Önerisi']??null;

    $insert=$pdo->prepare("INSERT INTO accounts (account_code,account_name,account_type,tax_number,tax_office,phone,email,province,district,risk_limit,risk_limit_mode,risk_limit_currency,salesperson_name,notes,source_key,is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)");
    $insert->execute([
      $accountCode ?: null,$accountName,$type,$raw['VKN / TCKN']??null,$raw['Vergi Dairesi']??null,
      $raw['Telefon']??null,$raw['E-posta']??null,$raw['İl']??null,$raw['İlçe']??null,
      $risk,$riskMode,$currency && in_array($currency,['TRY','EUR','USD'],true)?$currency:'TRY',
      $raw['Satışçı']??null,$raw['Not']??null,$sourceKey
    ]);
    $accountId=(int)$pdo->lastInsertId();
    $accountImported++;

    if(is_numeric($openingBalance)&&abs((float)$openingBalance)>0.000001){
      $dir=$direction==='credit'?'credit':'debit';
      $date=$norm['Son İşlem Tarihi Önerisi']??date('Y-m-d');
      $validDate=preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)$date)&&(bool)strtotime((string)$date);
      $txKey='opening-'.$sourceKey;
      $tx=$pdo->prepare("INSERT INTO account_transactions (account_id,transaction_type,direction,amount,currency_code,transaction_date,description,source_key) VALUES (?, 'opening_balance', ?, ?, ?, ?, 'Excel açılış bakiyesi', ?)");
      $tx->execute([$accountId,$dir,(float)$openingBalance,$currency && in_array($currency,['TRY','EUR','USD'],true)?$currency:'TRY',$validDate?$date:date('Y-m-d'),$txKey]);
      $opening++;
    }
   }

   $rows=$pdo->prepare("SELECT * FROM import_rows WHERE batch_id=? AND source_sheet='Urunler'");
   $rows->execute([$batchId]);
   foreach($rows->fetchAll(PDO::FETCH_ASSOC) as$row){
    $status=$row['review_status'];
    if($status==='manual_review'||$status==='rejected'){$productManual++;continue;}
    if($status!=='auto_candidate'&&$status!=='approved')continue;
    $raw=json_decode((string)$row['raw_data_json'],true);
    $norm=json_decode((string)$row['normalized_data_json'],true);
    if(!is_array($raw)||!is_array($norm))continue;
    $sourceKey=(string)$row['source_key'];
    $exists=$pdo->prepare("SELECT product_id FROM products WHERE source_key=?");
    $exists->execute([$sourceKey]);
    if($exists->fetchColumn())continue;
    $categoryName=$norm['Kategori Önerisi']??$raw['Kategori']??'Hırdavat';
    $category=$pdo->prepare("SELECT category_id FROM product_categories WHERE category_name=?");
    $category->execute([$categoryName]);$categoryId=$category->fetchColumn();
    if(!$categoryId){$ins=$pdo->prepare("INSERT INTO product_categories(category_name) VALUES (?)");$ins->execute([$categoryName]);$categoryId=(int)$pdo->lastInsertId();}
    $unitName=$norm['Birim Önerisi']??'adet';
    $unit=$pdo->prepare("SELECT unit_id FROM units WHERE unit_name=?");
    $unit->execute([$unitName]);$unitId=$unit->fetchColumn();
    if(!$unitId){$ins=$pdo->prepare("INSERT INTO units(unit_name) VALUES (?)");$ins->execute([$unitName]);$unitId=(int)$pdo->lastInsertId();}
    $sale=$norm['Satış Fiyatı Önerisi']??null;
    $purchase=$norm['Alış Fiyatı Önerisi']??null;
    $vat=$norm['KDV Oranı Önerisi (%)']??20;
    $critical=$raw['Kritik Stok']??null;
    $barcode=$raw['Barkod']??null;
    if(is_string($barcode)&&preg_match('/^\d{13,14}$/',$barcode)===0)$barcode=null;
    $insert=$pdo->prepare("INSERT INTO products (product_code,product_name,category_id,unit_id,unit_conversion_note,purchase_price,sale_price,vat_rate,critical_stock,barcode,supplier_name_raw,source_key,source_category_raw,source_unit_raw,source_vat_raw,is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)");
    $insert->execute([
      $raw['Stok Kodu']??null,$raw['Ürün Adı']??'İsimsiz ürün',$categoryId,$unitId,$raw['Birim Çevrim']??null,
      is_numeric($purchase)?(float)$purchase:null,is_numeric($sale)?(float)$sale:null,(float)$vat,
      is_numeric($critical)?(float)$critical:null,$barcode,$raw['Tedarikçi']??null,$sourceKey,$raw['Kategori']??null,$raw['Birim']??null,$raw['KDV']??null
    ]);
    $productId=(int)$pdo->lastInsertId();
    $productImported++;
    $center=$norm['Merkez Stok Önerisi']??null;$osb=$norm['OSB Stok Önerisi']??null;
    $warehouseIds=$pdo->query("SELECT warehouse_id FROM warehouses WHERE is_active=1 ORDER BY warehouse_id")->fetchAll(PDO::FETCH_COLUMN);
    if(isset($warehouseIds[0])&&is_numeric($center)){
      $pdo->prepare("INSERT INTO stock_movements(product_id,warehouse_id,movement_type,quantity,movement_date,description,source_key,created_by) VALUES (?,?, 'opening',?,?, 'Excel açılış stoku',?,?)")
          ->execute([$productId,(int)$warehouseIds[0],(float)$center,date('Y-m-d'),'opening-'.$sourceKey.'-1',(int)currentUser()['user_id']]);
    }
    if(isset($warehouseIds[1])&&is_numeric($osb)){
      $pdo->prepare("INSERT INTO stock_movements(product_id,warehouse_id,movement_type,quantity,movement_date,description,source_key,created_by) VALUES (?,?, 'opening',?,?, 'Excel açılış stoku',?,?)")
          ->execute([$productId,(int)$warehouseIds[1],(float)$osb,date('Y-m-d'),'opening-'.$sourceKey.'-2',(int)currentUser()['user_id']]);
    }
   }
   $pdo->prepare("INSERT INTO import_reports (report_name,report_date,product_source_count,product_imported_count,product_manual_count,account_source_count,account_imported_count,account_manual_count,stock_movement_count,opening_balance_count,currency_check,report_status,notes) VALUES (?,CURDATE(),?,?,?,?,?,?,?,?,?,?,?)")->execute([
     'Excel import batch '.$batchId,0,$productImported,$productManual,0,$accountImported,$accountManual,$productImported*2,$opening,'TRY/EUR manuel kontrol','completed','Otomatik aday ve onaylı satırlar aktarıldı; manuel satırlar aktarılamadı.'
   ]);
   $pdo->prepare("UPDATE import_batches SET status='completed',updated_at=CURRENT_TIMESTAMP WHERE batch_id=?")->execute([$batchId]);
   auditLog($pdo,'UPDATE','import_batches',$batchId,null,['status'=>'completed','account_imported'=>$accountImported,'product_imported'=>$productImported]);
   $pdo->commit();$message="Aktarım tamamlandı: {$accountImported} cari, {$productImported} ürün.";
  }
 }catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage();}
}

$batches=$pdo->query("SELECT * FROM import_batches ORDER BY batch_id DESC")->fetchAll(PDO::FETCH_ASSOC);
$selected=filter_input(INPUT_GET,'batch_id',FILTER_VALIDATE_INT);
if(!$selected&&isset($batches[0]))$selected=(int)$batches[0]['batch_id'];
$rows=[];
if($selected){
$s=$pdo->prepare("SELECT * FROM import_rows WHERE batch_id=? AND review_status='manual_review' ORDER BY source_sheet,source_row_number LIMIT 300");
$s->execute([$selected]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Veri Aktarım Yönetimi</title><style>body{margin:0;font-family:Arial;background:#f3f5f9}.wrap{max-width:1200px;margin:auto;padding:24px}.box{background:#fff;border-radius:9px;padding:20px;margin-bottom:16px}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ddd;padding:8px}button{padding:8px 12px;border:0;border-radius:5px;background:#17365d;color:#fff}.error{color:#b91c1c}</style></head><body><div class="wrap"><div class="box"><a href="aktarim-raporu.php">← Aktarım raporu</a><h1>Veri Aktarım Yönetimi</h1><?php if($message):?><p style="color:#166534"><?=htmlspecialchars($message)?></p><?php endif?><?php if($error):?><p class="error"><?=htmlspecialchars($error)?></p><?php endif?></div>
<div class="box"><form method="post"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>"><select name="batch_id"><?php foreach($batches as$b):?><option value="<?=$b['batch_id']?>" <?=$selected==$b['batch_id']?'selected':''?>><?=$b['source_file']?> #<?=$b['batch_id']?></option><?php endforeach?></select><input type="hidden" name="action" value="import"><button>Onaylı Verileri Aktar</button></form></div>
<div class="box"><h2>Manuel İnceleme Bekleyen Satırlar</h2><table><thead><tr><th>Sayfa</th><th>Satır</th><th>Anahtar</th><th>Gerekçe</th><th></th></tr></thead><tbody><?php foreach($rows as$r):?><tr><td><?=htmlspecialchars($r['source_sheet'])?></td><td><?=$r['source_row_number']?></td><td><?=htmlspecialchars($r['source_key'])?></td><td><?=htmlspecialchars($r['review_note'])?></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>"><input type="hidden" name="batch_id" value="<?=$selected?>"><input type="hidden" name="import_row_id" value="<?=$r['import_row_id']?>"><input type="hidden" name="action" value="approve_row"><button>İncelendi, Onayla</button></form></td></tr><?php endforeach?></tbody></table></div></div></body></html>
