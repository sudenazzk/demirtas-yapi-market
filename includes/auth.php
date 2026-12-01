<?php

declare(strict_types=1);

// Guvenli oturum ayarlari
if (session_status() === PHP_SESSION_NONE) {

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_name('demirtas_session');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/demirtas-yapi-market/',
        'secure' => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// Oturumdaki kullaniciyi getir
function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

// Giris yapilmis mi?
function isLoggedIn(): bool
{
    return currentUser() !== null;
}

// CSRF token olustur
function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

// CSRF dogrula
function verifyCsrfToken(mixed $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

// Güvenlik ve değişiklik kayıtları için ortak işlem kaydı.
function auditLog(PDO $pdo, string $action, string $entityType, mixed $entityId = null, mixed $oldValue = null, mixed $newValue = null): void
{
    $user = currentUser();
    $userId = $user ? (int)$user['user_id'] : null;
    $encode = static fn(mixed $value): ?string => $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs
         (user_id, action_type, table_name, record_id, old_values, new_values, description, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $stmt->execute([
        $userId,
        in_array($action, ['INSERT', 'UPDATE', 'DELETE', 'LOGIN', 'LOGOUT'], true) ? $action : 'UPDATE',
        $entityType,
        $entityId === null ? null : (string)$entityId,
        $encode($oldValue),
        $encode($newValue),
        $entityType . ' kaydı değişti',
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

// Giris zorunlulugu
function requireLogin(): void
{
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

// Kullanici yetkisini kontrol et
function hasPermission(PDO $pdo, string $permissionCode): bool
{
    $user = currentUser();

    if (!$user) {
        return false;
    }

    $stmt = $pdo->prepare(
        "SELECT 1
         FROM role_permissions rp
         JOIN permissions p
            ON p.permission_id = rp.permission_id
         WHERE rp.role_id = :role_id
         AND p.permission_code = :permission_code
         LIMIT 1"
    );

    $stmt->execute([
        'role_id' => $user['role_id'],
        'permission_code' => $permissionCode
    ]);

    return $stmt->fetchColumn() !== false;
}

// Yetki zorunlulugu
function requirePermission(PDO $pdo, string $permissionCode): void
{
    requireLogin();

    if (!hasPermission($pdo, $permissionCode)) {
        http_response_code(403);
        exit('Bu islemi gerceklestirmek icin yetkiniz yok.');
    }
}
