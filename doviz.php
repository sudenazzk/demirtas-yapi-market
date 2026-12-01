<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/currency.php';

requireLogin();

$eur=tcmbTodayRate('EUR');
$usd=tcmbTodayRate('USD');
$eurText=$eur===null?'TCMB erişilemedi':number_format($eur,4,',','.').' TL';
$usdText=$usd===null?'TCMB erişilemedi':number_format($usd,4,',','.').' TL';
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Döviz Kurları</title><style>body{margin:0;font-family:Arial;background:#f3f5f9}.wrap{max-width:900px;margin:auto;padding:24px}.box{background:#fff;border-radius:9px;padding:20px;margin-bottom:15px}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:15px}.card{background:#eef3f8;padding:20px;border-radius:8px}.card strong{display:block;font-size:24px;color:#17365d;margin-top:8px}</style></head><body><div class="wrap"><div class="box"><a href="index.php">← Ana panel</a><h1>TCMB Döviz Kurları</h1></div><div class="cards"><div class="card">EUR<strong><?=$eurText?></strong></div><div class="card">USD<strong><?=$usdText?></strong></div></div></div></body></html>
