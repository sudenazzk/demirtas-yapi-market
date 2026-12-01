<?php

declare(strict_types=1);

// Veritabanı ayarlarını yükle
$config = require __DIR__ . '/database.local.php';

// MySQL bağlantı adresi
$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
    $config['host'],
    $config['port'],
    $config['database']
);

try {

    // PDO ile MySQL bağlantısını kur
    $pdo = new PDO(
        $dsn,
        $config['username'],
        $config['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {

    error_log($e->getMessage());

    throw new RuntimeException(
        'Veritabanı bağlantısı kurulamadı. Ayarları kontrol edin.'
    );
}
