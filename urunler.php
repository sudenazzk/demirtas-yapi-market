<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
requirePermission($pdo,'products.view');
$canManage=hasPermission($pdo,'products.manage');
$message='';$error='';

if($_SERVER['REQUEST_METHOD']==='POST' && $canManage){
 try{
  if(!verifyCsrfToken($_POST['csrf_token']??null))throw new RuntimeException('Güvenlik doğrulaması başarısız.');
  $productId=(int)($_POST['product_id']??0);
  $purchase=(float)str_replace(',','.',trim($_POST['purchase_price']??'0'));
  $sale=(float)str_replace(',','.',trim($_POST['sale_price']??'0'));
  $vat=(float)str_replace(',','.',trim($_POST['vat_rate']??'20'));
  $critical=(float)str_replace(',','.',trim($_POST['critical_stock']??'0'));
  if($sale<0||$purchase<0||!in_array($vat,[1,10,18,20],true)||$critical<0)throw new RuntimeException('Ürün değerleri geçersiz.');
  $stmt=$pdo->prepare("UPDATE products SET purchase_price=?,sale_price=?,vat_rate=?,critical_stock=? WHERE product_id=?");
  $stmt->execute([$purchase,$sale,$vat,$critical,$productId]);
  auditLog($pdo,'UPDATE','products',$productId,null,['purchase_price'=>$purchase,'sale_price'=>$sale,'vat_rate'=>$vat,'critical_stock'=>$critical]);
  $message='Ürün güncellendi.';
 }catch(Throwable$e){$error=$e->getMessage();}
}

$search=trim($_GET['search']??'');
$sql="SELECT p.*,c.category_name,u.unit_name FROM products p LEFT JOIN product_categories c ON c.category_id=p.category_id LEFT JOIN units u ON u.unit_id=p.unit_id";
$params=[];
if($search!==''){$sql.=" WHERE p.product_name LIKE ? OR p.product_code LIKE ? OR p.barcode LIKE ?";$params=['%'.$search.'%','%'.$search.'%','%'.$search.'%'];}
$sql.=" ORDER BY p.product_name LIMIT 300";
$s=$pdo->prepare($sql);$s->execute($params);$products=$s->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Ürün Yönetimi</title><style>body{margin:0;font-family:Arial;background:#f3f5f9}.wrap{max-width:1300px;margin:auto;padding:24px}.box{background:#fff;border-radius:9px;padding:20px;margin-bottom:16px}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ddd;padding:8px}input{padding:7px;width:100px}.error{color:#b91c1c}.search{width:260px}button{padding:8px 12px;border:0;border-radius:5px;background:#17365d;color:#fff}</style></head><body><div class="wrap"><div class="box"><a href="index.php">← Ana panel</a><h1>Ürün Yönetimi</h1><?php if($message):?><p style="color:#166534"><?=htmlspecialchars($message)?></p><?php endif?><?php if($error):?><p class="error"><?=htmlspecialchars($error)?></p><?php endif?><form><input class="search" name="search" value="<?=htmlspecialchars($search)?>" placeholder="Ürün kodu, ad veya barkod"><button type="submit">Ara</button></form></div>
<div class="box"><table><thead><tr><th>Kod</th><th>Ürün</th><th>Kategori</th><th>Birim</th><th>Alış</th><th>Satış</th><th>KDV</th><th>Kritik stok</th><th></th></tr></thead><tbody>
<?php foreach($products as$p):?><tr><td><?=htmlspecialchars($p['product_code'])?></td><td><?=htmlspecialchars($p['product_name'])?></td><td><?=htmlspecialchars($p['category_name'])?></td><td><?=htmlspecialchars($p['unit_name'])?></td>
<form method="post"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>"><input type="hidden" name="product_id" value="<?=$p['product_id']?>">
<td><input name="purchase_price" value="<?=number_format((float)$p['purchase_price'],4,'.','')?>"></td><td><input name="sale_price" value="<?=number_format((float)$p['sale_price'],4,'.','')?>"></td><td><input name="vat_rate" value="<?=htmlspecialchars($p['vat_rate'])?>"></td><td><input name="critical_stock" value="<?=htmlspecialchars($p['critical_stock'])?>"></td><td><?php if($canManage):?><button>Kaydet</button><?php endif?></td></form></tr><?php endforeach?>
</tbody></table></div></div></body></html>
