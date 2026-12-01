<?php
declare(strict_types=1);
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/auth.php';
requireLogin();
$user=currentUser();
$accounts=$pdo->query("SELECT account_id,account_name,risk_limit,risk_limit_mode FROM accounts WHERE account_type IN ('customer','both') AND is_active=1 ORDER BY account_name")->fetchAll(PDO::FETCH_ASSOC);
$products=$pdo->query("SELECT product_id,product_code,product_name,sale_price,vat_rate FROM products WHERE is_active=1 ORDER BY product_name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>YapıRota Saha Satış</title><link rel="manifest" href="manifest.webmanifest"><meta name="theme-color" content="#17365d"><style>body{margin:0;font-family:Arial;background:#f3f5f9;color:#263238}.wrap{max-width:700px;margin:auto;padding:16px}.box{background:#fff;border-radius:10px;padding:16px;margin-bottom:12px}select,input,button{width:100%;box-sizing:border-box;padding:12px;margin:7px 0;border-radius:7px;border:1px solid #cbd5e1}button{border:0;background:#17365d;color:#fff;font-weight:bold}.status{font-size:13px}.line{display:grid;grid-template-columns:2fr 1fr 1fr;gap:6px}</style></head><body><div class="wrap"><div class="box"><strong>YapıRota Saha</strong><div class="status" id="status">Çevrimiçi kontrolü yapılıyor...</div></div>
<div class="box"><form id="orderForm"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>"><label>Cari<select id="account" name="account_id" required><option value="">Seçin</option><?php foreach($accounts as$a):?><option value="<?=$a['account_id']?>"><?=htmlspecialchars($a['account_name'])?></option><?php endforeach?></select></label><div id="risk"></div><label>Sipariş Tarihi<input type="date" name="order_date" value="<?=date('Y-m-d')?>"></label><div id="lines"><div class="line"><select name="product_id[]"><option value="">Ürün</option><?php foreach($products as$p):?><option value="<?=$p['product_id']?>" data-price="<?=$p['sale_price']?>"><?=htmlspecialchars($p['product_name'])?></option><?php endforeach?></select><input name="quantity[]" type="number" step="0.001" placeholder="Miktar"><input name="unit_price[]" type="number" step="0.01" placeholder="Fiyat"></div></div><button type="button" id="add">Satır ekle</button><button type="submit">Siparişi Kaydet / Gönder</button></form></div></div>
<script>
const status=document.getElementById('status');
function updateStatus(){status.textContent=navigator.onLine?'Çevrimiçi - sunucuya bağlanabilir':'Çevrimdışı - sipariş kuyruğa alınacak';}
window.addEventListener('online',updateStatus);window.addEventListener('offline',updateStatus);updateStatus();
if('serviceWorker'in navigator)navigator.serviceWorker.register('./sw.js');
document.getElementById('add').onclick=()=>{const f=document.querySelector('.line');document.getElementById('lines').appendChild(f.cloneNode(true));};
document.getElementById('orderForm').onsubmit=async e=>{
 e.preventDefault();const fd=new FormData(e.target);fd.append('source','offline-mobile');
 if(navigator.onLine){const r=await fetch('./api-offline-order.php',{method:'POST',body:fd});const data=await r.json().catch(()=>({ok:false,message:'Sunucu yanıtı okunamadı'}));alert(data.message||'İşlem tamamlandı');
 }else{const obj={id:'OFF-'+Date.now(),account_id:fd.get('account_id'),order_date:fd.get('order_date'),csrf_token:fd.get('csrf_token'),lines:[...document.querySelectorAll('#lines .line')].map(l=>({product_id:l.querySelector('[name="product_id[]"]').value,quantity:l.querySelector('[name="quantity[]"]').value,unit_price:l.querySelector('[name="unit_price[]"]').value}))};const q=JSON.parse(localStorage.getItem('yapirota_queue')||'[]');q.push(obj);localStorage.setItem('yapirota_queue',JSON.stringify(q));alert('Çevrimdışı kuyruğa alındı. Bağlantı gelince otomatik gönderilecek.');
 }
};
async function syncQueue(){if(!navigator.onLine)return;const q=JSON.parse(localStorage.getItem('yapirota_queue')||'[]');if(!q.length)return;for(const obj of q){const fd=new FormData();fd.set('csrf_token',obj.csrf_token);fd.set('account_id',obj.account_id);fd.set('order_date',obj.order_date);fd.set('idempotency_key',obj.id);for(const l of obj.lines){fd.append('product_id[]',l.product_id);fd.append('quantity[]',l.quantity);fd.append('unit_price[]',l.unit_price);fd.append('line_discount[]','0')}const r=await fetch('./api-offline-order.php',{method:'POST',body:fd});if(r.ok){} }localStorage.removeItem('yapirota_queue');}
window.addEventListener('online',syncQueue);syncQueue();
</script></body></html>
