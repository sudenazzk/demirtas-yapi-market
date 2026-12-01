<?php

declare(strict_types=1);

require __DIR__ . '/includes/auth.php';
require __DIR__ . '/config/database.php';


if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Gecersiz istek. Sayfayi yenileyin.';
    } else {

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        try {

            $stmt = $pdo->prepare(
                "SELECT
                    u.user_id,
                    u.full_name,
                    u.username,
                    u.password_hash,
                    u.role_id,
                    u.is_active,
                    r.role_code,
                    r.role_name
                 FROM users u
                 JOIN roles r ON r.role_id = u.role_id
                 WHERE u.username = :username
                 LIMIT 1"
            );

            $stmt->execute(['username' => $username]);

            $user = $stmt->fetch();

            if (
                $user &&
                (int)$user['is_active'] === 1 &&
                password_verify($password, $user['password_hash'])
            ) {

                // Oturum kimligini yenile
                session_regenerate_id(true);

                $_SESSION['user'] = [
                    'user_id' => (int)$user['user_id'],
                    'full_name' => $user['full_name'],
                    'username' => $user['username'],
                    'role_id' => (int)$user['role_id'],
                    'role_code' => $user['role_code'],
                    'role_name' => $user['role_name']
                ];

                // Son giris zamanini kaydet
                $update = $pdo->prepare(
                    "UPDATE users
                     SET last_login_at = CURRENT_TIMESTAMP
                     WHERE user_id = :id"
                );

                $update->execute(['id' => $user['user_id']]);

                // CSRF token yenile
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: index.php');
                exit;
            } else {

                $error = 'Kullanici adi veya parola hatali.';
            }
        } catch (Throwable $e) {

            error_log((string)$e);
            $error = 'Giris sirasinda bir hata olustu.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demirtaş Yapı Market | Giriş</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f1f5f9;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
        }

        .login-box {
            background: white;
            padding: 35px;
            width: 340px;
            border-radius: 12px;
            box-shadow: 0 5px 25px #0001;
        }

        input {
            width: 100%;
            padding: 12px;
            margin: 8px 0 18px;
            box-sizing: border-box;
        }

        button {
            width: 100%;
            padding: 13px;
            background: #1e293b;
            color: white;
            border: 0;
            cursor: pointer;
        }

        .error {
            color: #dc2626;
        }
    </style>
</head>

<body>

    <div class="login-box">

        <h2>Demirtaş Yapı Market</h2>
        <p>Yönetim sistemine giriş yapın.</p>

        <?php if ($error): ?>
            <p class="error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

            <label>Kullanıcı Adı</label>

            <input
                type="text"
                name="username"
                required
                autocomplete="username">

            <label>Parola</label>

            <input
                type="password"
                name="password"
                required
                autocomplete="current-password">

            <button type="submit">Giriş Yap</button>

        </form>

    </div>

</body>

</html>