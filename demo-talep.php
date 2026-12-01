
<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: tanitim.php');
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    die('Güvenlik doğrulaması başarısız.');
}

$ad = trim($_POST['ad_soyad'] ?? '');
$isletme = trim($_POST['isletme'] ?? '');
$telefon = trim($_POST['telefon'] ?? '');
$email = trim($_POST['email'] ?? '');
$mesaj = trim($_POST['mesaj'] ?? '');

if ($ad === '' || $isletme === '' || $telefon === '' || $email === '') {
    die('Lütfen zorunlu alanları doldurun.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die('Geçerli bir e-posta adresi girin.');
}

try {
    $sql = "INSERT INTO demo_requests
            (full_name, business_name, phone, email, message)
            VALUES (?, ?, ?, ?, ?)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ad, $isletme, $telefon, $email, $mesaj]);

    echo "<h2>Talebiniz başarıyla alındı!</h2>";
    echo "<p>En kısa sürede sizinle iletişime geçeceğiz.</p>";
    echo '<a href="tanitim.php">Ana sayfaya dön</a>';
} catch (PDOException $e) {
    error_log($e->getMessage());
    die('Talebiniz kaydedilemedi. Lütfen daha sonra tekrar deneyin.');
}
