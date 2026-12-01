<?php
declare(strict_types=1);
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/auth.php';
requireLogin();
requirePermission($pdo,'users.manage');
$message='';$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!verifyCsrfToken($_POST['csrf_token']??null))throw new RuntimeException('Güvenlik doğrulaması başarısız.');
  $action=$_POST['action']??'';
  if($action==='create'){
   $fullName=trim($_POST['full_name']??'');$username=trim($_POST['username']??'');$password=$_POST['password']??'';$roleId=(int)($_POST['role_id']??0);
   if($fullName===''||!preg_match('/^[A-Za-z0-9._-]{3,60}$/',$username)||strlen($password)<12||$roleId<1)throw new RuntimeException('Kullanıcı bilgileri veya parola geçersiz.');
   $hash=password_hash($password,PASSWORD_DEFAULT);
   $stmt=$pdo->prepare("INSERT INTO users(role_id,full_name,username,email,password_hash,is_active) VALUES(?,?,?,?,?,1)");
   $stmt->execute([$roleId,$fullName,$username,$_POST['email']??null,$hash]);auditLog($pdo,'INSERT','users',(int)$pdo->lastInsertId(),null,['username'=>$username,'role_id'=>$roleId]);$message='Kullanıcı oluşturuldu.';
  }elseif($action==='toggle'){
   $id=(int)$_POST['user_id'];$active=(int)$_POST['is_active']===1?0:1;$pdo->prepare("UPDATE users SET is_active=? WHERE user_id=?")->execute([$active,$id]);auditLog($pdo,'UPDATE','users',$id,['is_active'=>!$active],['is_active'=>$active]);$message='Kullanıcı durumu güncellendi.';
  }
 }catch(Throwable$e){$error=$e->getMessage();}
}
$roles=$pdo->query("SELECT role_id,role_code,role_name FROM roles ORDER BY role_id")->fetchAll(PDO::FETCH_ASSOC);
$users=$pdo->query("SELECT u.*,r.role_name,r.role_code FROM users u JOIN roles r ON r.role_id=u.role_id ORDER BY u.full_name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Kullanıcı Yönetimi</title><style>body{margin:0;font-family:Arial;background:#f3f5f9}.wrap{max-width:1000px;margin:auto;padding:24px}.box{background:#fff;border-radius:9px;padding:20px;margin-bottom:16px}input,select{padding:9px;margin:4px;border:1px solid #cbd5e1;border-radius:5px}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ddd;padding:8px}button{padding:8px 12px;border:0;border-radius:5px;background:#17365d;color:#fff}.error{color:#b91c1c}</style></head><body><div class="wrap"><div class="box"><a href="index.php">← Ana panel</a><h1>Kullanıcı Yönetimi</h1><?php if($message):?><p style="color:#166534"><?=htmlspecialchars($message)?></p><?php endif?><?php if($error):?><p class="error"><?=htmlspecialchars($error)?></p><?php endif?></div>
<div class="box"><h2>Yeni Kullanıcı</h2><form method="post"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>"><input type="hidden" name="action" value="create"><input name="full_name" placeholder="Ad soyad" required><input name="username" placeholder="Kullanıcı adı" required><input name="email" type="email" placeholder="E-posta"><input name="password" type="password" minlength="12" placeholder="En az 12 karakter" required><select name="role_id"><?php foreach($roles as$r):?><option value="<?=$r['role_id']?>"><?=htmlspecialchars($r['role_name'])?></option><?php endforeach?></select><button>Oluştur</button></form></div>
<div class="box"><table><thead><tr><th>Kullanıcı</th><th>Ad soyad</th><th>Rol</th><th>Durum</th><th></th></tr></thead><tbody><?php foreach($users as$u):?><tr><td><?=htmlspecialchars($u['username'])?></td><td><?=htmlspecialchars($u['full_name'])?></td><td><?=htmlspecialchars($u['role_name'])?></td><td><?=$u['is_active']?'Aktif':'Pasif'?></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrfToken())?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="<?=$u['user_id']?>"><input type="hidden" name="is_active" value="<?=$u['is_active']?>"><button><?=$u['is_active']?'Pasifleştir':'Aktifleştir'?></button></form></td></tr><?php endforeach?></tbody></table></div></div></body></html>
