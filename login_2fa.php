<?php
/**
 * InvoQuick — login_2fa.php
 * Two-Factor Authentication (2FA) Verification Gate during Login.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/totp.php';
require_once __DIR__ . '/includes/captcha.php';

// If already fully logged in, redirect to dashboard
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

// User must have passed password check in login.php
$twoFactorUserId = $_SESSION['2fa_pending_user_id'] ?? null;
if (!$twoFactorUserId) {
    header('Location: ' . APP_URL . '/login.php');
    exit;
}

$db = getDB();
$clientIp = getClientIp();

// Rate limit 2FA checks (max 6 attempts in 15 mins)
$rateLimit = checkRateLimit($db, $clientIp, '2fa_verify', 6, 15);
$isLocked = !$rateLimit['allowed'];

$error = '';
$mode  = $_GET['mode'] ?? 'totp'; // 'totp' or 'recovery'

$stmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$twoFactorUserId]);
$user = $stmt->fetch();

if (!$user || empty($user['two_factor_enabled'])) {
    // If user somehow doesn't have 2FA enabled, log them in directly
    $_SESSION['user_id'] = $twoFactorUserId;
    unset($_SESSION['2fa_pending_user_id']);
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    checkCsrf();

    if ($isLocked) {
        $error = "Too many failed attempts. Locked for {$rateLimit['locked_for_minutes']} minutes.";
    } elseif (isset($_POST['verify_totp'])) {
        $code = trim($_POST['code'] ?? '');

        if (InvoQuickTOTP::verifyCode((string)$user['two_factor_secret'], $code)) {
            // Success! Complete login
            clearRateLimit($db, $clientIp, '2fa_verify');
            $_SESSION['user_id'] = $user['id'];
            unset($_SESSION['2fa_pending_user_id']);

            session_regenerate_id(true);

            // Handle Remember Me if requested from login
            if (!empty($_SESSION['2fa_remember_me'])) {
                $token   = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', time() + 30 * 24 * 3600);
                try {
                    $db->prepare("UPDATE users SET remember_token = ?, remember_expires = ? WHERE id = ?")
                       ->execute([$token, $expires, $user['id']]);
                } catch (\PDOException $e) {}
                setcookie('remember_token', $token, [
                    'expires'  => time() + 30 * 24 * 3600,
                    'path'     => '/',
                    'httponly' => true,
                    'secure'   => false,
                    'samesite' => 'Lax',
                ]);
                unset($_SESSION['2fa_remember_me']);
            }

            flash('success', 'Logged in successfully with Two-Factor Authentication.');
            header('Location: ' . APP_URL . '/dashboard.php');
            exit;
        } else {
            hitRateLimit($db, $clientIp, '2fa_verify', 6, 15);
            $check = checkRateLimit($db, $clientIp, '2fa_verify', 6, 15);
            $error = "Invalid 6-digit verification code. ({$check['remaining']} attempt(s) remaining).";
        }
    } elseif (isset($_POST['verify_recovery'])) {
        $recInput = strtoupper(trim($_POST['recovery_code'] ?? ''));
        $savedCodes = !empty($user['two_factor_recovery_codes']) ? json_decode($user['two_factor_recovery_codes'], true) : [];

        $matchIndex = array_search($recInput, $savedCodes, true);
        if ($matchIndex !== false) {
            // Remove used code (Single-use consumption)
            unset($savedCodes[$matchIndex]);
            $updatedCodes = array_values($savedCodes);

            $db->prepare("UPDATE users SET two_factor_recovery_codes = ? WHERE id = ?")
               ->execute([json_encode($updatedCodes), $user['id']]);

            clearRateLimit($db, $clientIp, '2fa_verify');
            $_SESSION['user_id'] = $user['id'];
            unset($_SESSION['2fa_pending_user_id']);

            session_regenerate_id(true);

            flash('warning', '⚠️ You used an Emergency Recovery Code to log in. Remaining recovery codes: ' . count($updatedCodes));
            header('Location: ' . APP_URL . '/dashboard.php');
            exit;
        } else {
            hitRateLimit($db, $clientIp, '2fa_verify', 6, 15);
            $error = 'Invalid emergency recovery code. Check spelling or hyphen.';
        }
    }
}

$pageTitle = 'Two-Factor Authentication Verification';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
  <style>
    .letter-spacing-lg { letter-spacing: 6px; font-size: 1.5rem !important; }
  </style>
</head>
<body class="bg-light">

<div class="auth-page d-flex align-items-center justify-content-center min-vh-100 py-5">
  <div class="auth-card card border-0 shadow-lg p-4 p-md-5" style="max-width:440px;width:100%;border-radius:18px;">

    <!-- Logo / Shield Icon -->
    <div class="text-center mb-4">
      <div style="width:64px;height:64px;border-radius:18px;background:linear-gradient(135deg,#4F46E5,#7C3AED);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:2rem;box-shadow:0 8px 20px rgba(79,70,229,0.3)">
        <i class="bi bi-shield-lock-fill"></i>
      </div>
      <h3 class="fw-bold text-dark mt-3 mb-1">Two-Step Verification</h3>
      <p class="text-muted small mb-0">Hi <strong><?= e($user['name']) ?></strong>, please verify your identity.</p>
    </div>

    <?php if (!empty($error)): ?>
    <div class="alert alert-danger py-2 px-3 small mb-3">
      <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($error) ?>
    </div>
    <?php endif; ?>

    <?php if ($mode === 'totp'): ?>
      <!-- Mode 1: TOTP Code -->
      <form method="POST" action="" novalidate>
        <?= csrfField() ?>
        <input type="hidden" name="verify_totp" value="1">

        <div class="mb-4">
          <label class="form-label small fw-bold text-dark" for="totpInput">
            Enter 6-Digit Authenticator Code
          </label>
          <div class="input-group">
            <span class="input-group-text bg-white"><i class="bi bi-phone-vibrate text-primary"></i></span>
            <input type="text" id="totpInput" name="code" class="form-control font-monospace fw-bold text-center letter-spacing-lg"
                   placeholder="000000" maxlength="6" inputmode="numeric" autocomplete="one-time-code" required autofocus>
          </div>
          <div class="form-text small mt-1">Open Google Authenticator, Microsoft Authenticator or Authy.</div>
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2 fw-bold shadow-sm">
          <i class="bi bi-box-arrow-in-right me-1"></i>Verify &amp; Continue
        </button>
      </form>

      <div class="text-center mt-4 pt-3 border-top">
        <a href="?mode=recovery" class="text-decoration-none small text-muted">
          <i class="bi bi-key me-1"></i>Lost phone? Use an Emergency Recovery Code
        </a>
      </div>

    <?php else: ?>
      <!-- Mode 2: Emergency Recovery Code -->
      <form method="POST" action="" novalidate>
        <?= csrfField() ?>
        <input type="hidden" name="verify_recovery" value="1">

        <div class="mb-4">
          <label class="form-label small fw-bold text-dark" for="recInput">
            Emergency Recovery Code
          </label>
          <div class="input-group">
            <span class="input-group-text bg-white"><i class="bi bi-shield-slash text-warning"></i></span>
            <input type="text" id="recInput" name="recovery_code" class="form-control font-monospace fw-bold text-center"
                   placeholder="XXXX-XXXX" maxlength="12" autocomplete="off" required autofocus>
          </div>
          <div class="form-text small mt-1">Enter one of the 8 recovery backup codes saved during 2FA setup.</div>
        </div>

        <button type="submit" class="btn btn-warning text-dark w-100 py-2 fw-bold shadow-sm">
          <i class="bi bi-shield-check me-1"></i>Verify Recovery Code
        </button>
      </form>

      <div class="text-center mt-4 pt-3 border-top">
        <a href="?mode=totp" class="text-decoration-none small text-primary fw-semibold">
          <i class="bi bi-arrow-left me-1"></i>Back to Authenticator App code
        </a>
      </div>
    <?php endif; ?>

    <div class="text-center mt-3">
      <a href="<?= APP_URL ?>/login.php" class="small text-muted text-decoration-none">
        <i class="bi bi-x-circle me-1"></i>Cancel &amp; Sign In with another account
      </a>
    </div>

  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
