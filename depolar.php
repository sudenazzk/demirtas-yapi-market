<?php
declare(strict_types=1);
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/auth.php';
requireLogin();
requirePermission($pdo,'warehouses.view');
$canManage=hasPermission($pdo,'stock.manage');
$message='';$error='';
if($_SERVER['REQUEST_METHOD']==='POST'&&$canManage){
 try{
  if(!verifyCsrfToken($_POST['csrf_token']??null))throw new RuntimeException('Güvenlik doğrulaması.');
  $warehouseId=(int)($_POST['warehouse_id']??0);$name=trim($_POST['warehouse_name']??'');$code=trim($_POST['warehouse_code']??'');$address=trim($_POST['address']??'');
  if($name===''||$code==='')throw new RuntimeException('Depo adı ve kodu zorunlu.');
  if($warehouseId>0)$pdo->prepare("UPDATE warehouses SET warehouse_name=?,warehouse_code=?,address=? WHERE warehouse_id=?")->execute([$name,$code,$address,$warehouseId]);
  else $pdo->prepare("INSERT INTO warehouses(warehouse_code,warehouse_name,address,is_active) VALUES(?,?,?,1)")->execute([$code,$name,$address]);
  $message='Depo kaydedildi.';
 }catch(Throwable$e){$error=$e->getMessage();}
}
$rows=$pdo->query("SELECT * FROM warehouses ORDER BY warehouse_name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Depo Yönetimi</title><style>body{margin:0;font-family:Arial;background:#f3f5f9}.wrap{max-width:900px;margin:auto;padding:24px}.box{background:#fff;border-radius:9px;padding:20px;margin-bottom:16px}input{padding:9px;margin:4px;border:1px solid #cbd5e1;border-radius:5px}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ddd;padding:8px}button{padding:8px 12px;border:0;border-radius:5px;background:#17365d;color:#fff}.error{color:#b91c1c}</style></head><body><div class="wrap"><div class="box"><a href="index.php">← Ana panel</a><h1>Depo Yönetimi</h1><?php if($message):?><p style="color:#166534"><?=htmlspecialchars($message)?></p><?php endif?><?php if($error):?><p class="error"><?=htmlspecialchars($error)?></p><?php endif?></div>
<?php if($canManage):?><div class="box"><form method="post"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>"><input name="warehouse_code" placeholder="Depo kodu" required><input name="warehouse_name" placeholder="Depo adı" required><input name="address" placeholder="Adres"><button>Depo Oluştur</button></form></div><?php endif?>
<div class="box"><table><thead><tr><th>Kod</th><th>Ad</th><th>Adres</th><th>Durum</th></tr></thead><tbody><?php foreach($rows as$r):?><tr><td><?=htmlspecialchars($r['warehouse_code'])?></td><td><?=htmlspecialchars($r['warehouse_name'])?></td><td><?=htmlspecialchars($r['address'])?></td><td><?=$r['is_active']?'Aktif':'Pasif'?></td></tr><?php endforeach?></tbody></table></div></div></body></html>
