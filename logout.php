<?php
/**
 * InvoQuick — logout.php
 * Destroy session and remove remember-me cookie.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';

// Clear remember-me cookie
if (isset($_COOKIE['remember_token'])) {
    setcookie('remember_token', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'httponly' => true,
        'secure'   => false,
        'samesite' => 'Lax',
    ]);
}

// Clear remember token from DB
if (!empty($_SESSION['user_id'])) {
    try {
        require_once __DIR__ . '/includes/db.php';
        $db = getDB();
        $db->prepare("UPDATE users SET remember_token = NULL, remember_expires = NULL WHERE id = ?")
           ->execute([$_SESSION['user_id']]);
    } catch (\Throwable $e) {
        // Silently ignore
    }
}

// Destroy session
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']
    );
}
session_destroy();

header('Location: ' . APP_URL . '/');
exit;
