<?php

declare(strict_types=1);

session_start();

require __DIR__ . '/config/database.php';

// Bu kurulum sayfasına yalnızca yerel bilgisayardan erişilsin.
$allowedAddresses = ['127.0.0.1', '::1'];

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', $allowedAddresses, true)) {
    http_response_code(403);
    exit('Bu sayfaya erisim izniniz yok.');
}

// Patron rolünün ID değerini bul.
$roleQuery = $pdo->prepare(
    'SELECT role_id FROM roles WHERE role_code = :role_code'
);

$roleQuery->execute(['role_code' => 'owner']);

$ownerRoleId = $roleQuery->fetchColumn();

if ($ownerRoleId === false) {
    http_response_code(500);
    exit('Patron rolu bulunamadi.');
}

// Daha once patron hesabi olusturulmus mu?
$checkQuery = $pdo->prepare(
    'SELECT COUNT(*) FROM users WHERE role_id = :role_id'
);

$checkQuery->execute(['role_id' => $ownerRoleId]);

$ownerExists = (int) $checkQuery->fetchColumn() > 0;

$errors = [];
$created = false;

// Form gonderildiginde calisir.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$ownerExists) {

    $token = $_POST['csrf_token'] ?? '';

    // CSRF token kontrolu.
    if (
        !is_string($token) ||
        !isset($_SESSION['setup_token']) ||
        !hash_equals($_SESSION['setup_token'], $token)
    ) {
        $errors[] = 'Gecersiz istek. Sayfayi yenileyip tekrar deneyin.';
    } else {

        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');

        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['password_confirm'] ?? '';

        // Form kontrolleri.
        if ($fullName === '') {
            $errors[] = 'Ad soyad zorunludur.';
        }

        if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $username)) {
            $errors[] = 'Kullanici adi 3-60 karakter olmali.';
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Gecerli bir e-posta adresi girin.';
        }

        if (strlen($password) < 12) {
            $errors[] = 'Parola en az 12 karakter olmali.';
        }

        if ($password !== $passwordConfirm) {
            $errors[] = 'Parolalar birbiriyle eslesmiyor.';
        }

        // Butun kontroller gectiyse kayit olustur.
        if (empty($errors)) {

            try {

                $passwordHash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $insertQuery = $pdo->prepare(
                    'INSERT INTO users
                    (role_id, full_name, username, email, password_hash)
                    VALUES
                    (:role_id, :full_name, :username, :email, :password_hash)'
                );

                $insertQuery->execute([
                    'role_id' => $ownerRoleId,
                    'full_name' => $fullName,
                    'username' => $username,
                    'email' => $email !== '' ? $email : null,
                    'password_hash' => $passwordHash
                ]);

                $created = true;

                unset($_SESSION['setup_token']);
            } catch (Throwable $e) {

                error_log((string) $e);

                $errors[] = 'Hesap olusturulamadi. Kullanici adi veya e-posta kontrol edilmeli.';
            }
        }
    }
}

// Form icin CSRF token olustur.
if (!$ownerExists && !$created && !isset($_SESSION['setup_token'])) {
    $_SESSION['setup_token'] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patron Hesabi Olustur</title>
</head>

<body>

    <h1>Demirtas Yapi Market</h1>

    <?php if ($created): ?>

        <h2>Patron hesabi basariyla olusturuldu!</h2>
        <p>Simdi giris sistemimizi gelistirebiliriz.</p>

    <?php elseif ($ownerExists): ?>

        <h2>Patron hesabi zaten mevcut.</h2>
        <p>Bu kurulum dosyasini artik silebilirsiniz.</p>

    <?php else: ?>

        <h2>Ilk Patron Hesabini Olustur</h2>

        <?php foreach ($errors as $error): ?>
            <p style="color: red;">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endforeach; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['setup_token'], ENT_QUOTES, 'UTF-8') ?>">

            <label>Ad Soyad</label><br>
            <input type="text" name="full_name" required><br><br>

            <label>Kullanici Adi</label><br>
            <input type="text" name="username" required><br><br>

            <label>E-posta</label><br>
            <input type="email" name="email"><br><br>

            <label>Parola</label><br>
            <input type="password" name="password" minlength="12" required><br><br>

            <label>Parola Tekrar</label><br>
            <input type="password" name="password_confirm" minlength="12" required><br><br>

            <button type="submit">Patron Hesabi Olustur</button>

        </form>

    <?php endif; ?>

</body>

</html>