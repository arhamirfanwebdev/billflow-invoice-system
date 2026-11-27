<?php
/**
 * InvoQuick — includes/auth.php
 * Authentication helpers.
 */

declare(strict_types=1);

/**
 * Redirect to login if user is not authenticated.
 * Also handles remember-me cookie auto-login.
 */
function requireLogin(): void
{
    // Auto-login via remember-me cookie
    if (empty($_SESSION['user_id']) && !empty($_COOKIE['remember_token'])) {
        $token = $_COOKIE['remember_token'];
        $db    = getDB();
        $stmt  = $db->prepare(
            "SELECT id FROM users WHERE remember_token = ? AND remember_expires > NOW() LIMIT 1"
        );
        // remember_token column may not exist yet — wrap in try
        try {
            $stmt->execute([$token]);
            $row = $stmt->fetch();
            if ($row) {
                $_SESSION['user_id'] = $row['id'];
            }
        } catch (\PDOException $e) {
            // Column doesn't exist — ignore
        }
    }

    if (empty($_SESSION['user_id'])) {
        flash('warning', 'Please log in to continue.');
        header('Location: ' . APP_URL . '/login.php');
        exit;
    }
}

/**
 * Return current user row + settings, with static cache.
 */
function getCurrentUser(): ?array
{
    static $cache = null;

    if ($cache !== null) {
        return $cache;
    }

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $db   = getDB();
    $stmt = $db->prepare(
        "SELECT u.id, u.name, u.email, u.plan, u.ls_customer_id,
                u.ls_subscription_id, u.subscription_status,
                u.subscription_ends_at, u.created_at,
                s.company_name, s.company_email, s.company_phone,
                s.company_address, s.company_city, s.company_country,
                s.logo_path, s.default_currency, s.default_tax_rate,
                s.default_payment_terms, s.invoice_prefix,
                s.invoice_next_number, s.bank_name, s.bank_account,
                s.bank_iban, s.payoneer_email, s.footer_notes, s.issuer_ntn
         FROM users u
         LEFT JOIN user_settings s ON s.user_id = u.id
         WHERE u.id = ?
         LIMIT 1"
    );
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $cache = $row;
    return $cache;
}

/**
 * True if current plan is pro OR business.
 */
function isPro(): bool
{
    $user = getCurrentUser();
    return $user && in_array($user['plan'], ['pro', 'business'], true);
}

/**
 * True if current plan is business.
 */
function isBusiness(): bool
{
    $user = getCurrentUser();
    return $user && $user['plan'] === 'business';
}

/**
 * Verify CSRF token from POST, die with 403 on failure.
 */
function checkCsrf(): void
{
    $posted = $_POST['csrf_token'] ?? '';
    $stored = $_SESSION['csrf_token'] ?? '';

    if (!hash_equals($stored, $posted)) {
        http_response_code(403);
        die('<h1>403 — Invalid CSRF Token</h1><p>Please go back and try again.</p>');
    }
}

/**
 * Render hidden CSRF token input field for forms.
 */
function csrfField(): string
{
    $token = $_SESSION['csrf_token'] ?? '';
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
}
