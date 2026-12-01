<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
requirePermission($pdo,'stock.view');

$warehouseId=filter_input(INPUT_GET,'warehouse_id',FILTER_VALIDATE_INT);
$warehouseFilter=$warehouseId?(int)$warehouseId:null;
$warehouses=$pdo->query("SELECT warehouse_id,warehouse_name FROM warehouses WHERE is_active=1 ORDER BY warehouse_name")->fetchAll(PDO::FETCH_ASSOC);

$params=[];$where=$warehouseFilter?' WHERE sm.warehouse_id=?':'';
if($warehouseFilter)$params[]=$warehouseFilter;
$stockSql="SELECT sm.warehouse_id,w.warehouse_name,sm.product_id,p.product_code,p.product_name,p.critical_stock,
SUM(CASE WHEN sm.movement_type IN ('opening','receipt','transfer_in') THEN sm.quantity WHEN sm.movement_type IN ('issue','transfer_out') THEN -sm.quantity ELSE 0 END) stock
FROM stock_movements sm JOIN warehouses w ON w.warehouse_id=sm.warehouse_id JOIN products p ON p.product_id=sm.product_id$where
GROUP BY sm.warehouse_id,w.warehouse_name,sm.product_id,p.product_code,p.product_name,p.critical_stock
HAVING stock<0 OR (p.critical_stock IS NOT NULL AND stock<=p.critical_stock)
ORDER BY stock ASC";
$s=$pdo->prepare($stockSql);$s->execute($params);$critical=$s->fetchAll(PDO::FETCH_ASSOC);

$historyParams=[];$historyWhere=$warehouseFilter?'WHERE sm.warehouse_id=?':'';
if($warehouseFilter)$historyParams[]=$warehouseFilter;
$h=$pdo->prepare("SELECT sm.*,p.product_name,w.warehouse_name FROM stock_movements sm JOIN products p ON p.product_id=sm.product_id JOIN warehouses w ON w.warehouse_id=sm.warehouse_id $historyWhere ORDER BY sm.movement_date DESC,sm.movement_id DESC LIMIT 200");
$h->execute($historyParams);$history=$h->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Stok Raporu</title><style>body{margin:0;font-family:Arial;background:#f3f5f9}.wrap{max-width:1200px;margin:auto;padding:24px}.box{background:#fff;border-radius:9px;padding:20px;margin-bottom:16px}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ddd;padding:8px}.bad{color:#b91c1c;font-weight:bold}select{padding:8px}</style></head><body><div class="wrap"><div class="box"><a href="index.php">← Ana panel</a><h1>Kritik Stok ve Hareketler</h1><form><select name="warehouse_id"><option value="">Tüm depolar</option><?php foreach($warehouses as$w):?><option value="<?=$w['warehouse_id']?>" <?=$warehouseFilter==(int)$w['warehouse_id']?'selected':''?>><?=htmlspecialchars($w['warehouse_name'])?></option><?php endforeach?></select><button>Filtrele</button></form></div>
<div class="box"><h2>Kritik / Negatif Stok</h2><table><thead><tr><th>Depo</th><th>Kod</th><th>Ürün</th><th>Stok</th><th>Kritik</th></tr></thead><tbody><?php foreach($critical as$r):?><tr><td><?=htmlspecialchars($r['warehouse_name'])?></td><td><?=htmlspecialchars($r['product_code'])?></td><td><?=htmlspecialchars($r['product_name'])?></td><td class="bad"><?=number_format((float)$r['stock'],3,',','.')?></td><td><?=htmlspecialchars($r['critical_stock'])?></td></tr><?php endforeach?></tbody></table></div>
<div class="box"><h2>Son Stok Hareketleri</h2><table><thead><tr><th>Tarih</th><th>Depo</th><th>Ürün</th><th>Tür</th><th>Miktar</th><th>Açıklama</th></tr></thead><tbody><?php foreach($history as$r):?><tr><td><?=$r['movement_date']?></td><td><?=htmlspecialchars($r['warehouse_name'])?></td><td><?=htmlspecialchars($r['product_name'])?></td><td><?=$r['movement_type']?></td><td><?=number_format((float)$r['quantity'],3,',','.')?></td><td><?=htmlspecialchars($r['description'])?></td></tr><?php endforeach?></tbody></table></div></div></body></html>
