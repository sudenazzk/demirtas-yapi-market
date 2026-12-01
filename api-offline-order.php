<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/auth.php';
requireLogin();

if($_SERVER['REQUEST_METHOD']!=='POST'){$httpCode=405;$data=['ok'=>false,'message'=>'Geçersiz istek'];}
elseif(!verifyCsrfToken($_POST['csrf_token']??null)){$httpCode=403;$data=['ok'=>false,'message'=>'CSRF doğrulaması başarısız'];}
else{
 $key=trim($_POST['idempotency_key']??'OFF-'.bin2hex(random_bytes(8)));
 $check=$pdo->prepare("SELECT order_id,order_no FROM sales_orders WHERE notes LIKE ?");
 $check->execute(['%'.$key.'%']);
 if($existing=$check->fetch(PDO::FETCH_ASSOC)){$httpCode=200;$data=['ok'=>true,'message'=>'Sipariş zaten oluşturulmuş','order_id'=>(int)$existing['order_id'],'order_no'=>$existing['order_no']];}
 else{
  try{
   $accountId=(int)($_POST['account_id']??0);$date=trim($_POST['order_date']??'');
   $ids=$_POST['product_id']??[];$qty=$_POST['quantity']??[];$prices=$_POST['unit_price']??[];$discounts=$_POST['line_discount']??[];
   if($accountId<1||count($ids)<1)throw new RuntimeException('Cari ve ürün zorunlu');
   $pdo->beginTransaction();
   $subtotal=0;$vat=0;$lines=[];
   foreach($ids as$i=>$pid){
    $q=(float)str_replace(',','.',(string)($qty[$i]??0));$price=(float)str_replace(',','.',(string)($prices[$i]??0));$d=(float)str_replace(',','.',(string)($discounts[$i]??0));
    if((int)$pid<1||$q<=0)continue;
    $st=$pdo->prepare("SELECT vat_rate FROM products WHERE product_id=? AND is_active=1");$st->execute([(int)$pid]);$vatRate=(float)$st->fetchColumn();
    $lineSubtotal=round($q*$price,4);$lineDiscount=round($lineSubtotal*$d/100,4);$net=$lineSubtotal-$lineDiscount;$lineVat=round($net*$vatRate/100,4);$total=$net+$lineVat;
    $subtotal+=$lineSubtotal;$vat+=$lineVat;$lines[]=[(int)$pid,$q,$price,$d,$vatRate,$lineSubtotal,$lineDiscount,$lineVat,$total];
   }
   if(!$lines)throw new RuntimeException('Geçerli satır yok');
   $grand=array_sum(array_column($lines,8));
   $count=(int)$pdo->query("SELECT COUNT(*) FROM sales_orders WHERE order_no LIKE ".$pdo->quote('OFF-'.$key.'-%'))->fetchColumn();
   $no='OFF-'.$key.'-'.str_pad((string)($count+1),4,'0',STR_PAD_LEFT);
   $ins=$pdo->prepare("INSERT INTO sales_orders(order_no,account_id,status,order_date,currency_code,subtotal,discount_total,vat_total,grand_total,notes,created_by) VALUES(?,?,'approved',?,'TRY',?,?,?,?,?,?)");
   $ins->execute([$no,$accountId,$date,$subtotal,0,$vat,$grand,'Offline mobile idempotency '.$key,(int)currentUser()['user_id']]);$orderId=(int)$pdo->lastInsertId();
   $li=$pdo->prepare("INSERT INTO sales_order_lines(order_id,product_id,quantity,unit_price,line_discount_percent,vat_rate,line_subtotal,line_discount,line_vat,line_total,shipped_quantity) VALUES(?,?,?,?,?,?,?,?,?,?,0)");
   foreach($lines as$l)$li->execute([$orderId,$l[0],$l[1],$l[2],$l[3],$l[4],$l[5],$l[6],$l[7],$l[8]]);
   auditLog($pdo,'INSERT','sales_orders',$orderId,null,['order_no'=>$no,'source'=>'mobile-offline','idempotency_key'=>$key]);
   $pdo->commit();$httpCode=200;$data=['ok'=>true,'message'=>'Sipariş sunucuya işlendi','order_id'=>$orderId,'order_no'=>$no];
  }catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();$httpCode=500;$data=['ok'=>false,'message'=>'Sipariş kaydedilemedi','error'=>$e->getMessage()];
  }
 }
}
http_response_code($httpCode);echo json_encode($data,JSON_UNESCAPED_UNICODE);
