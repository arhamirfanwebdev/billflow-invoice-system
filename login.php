<?php
/**
 * InvoQuick — login.php
 * User login with remember-me cookie.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/captcha.php';

// Already logged in
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

$error = '';
$email = '';
$db = getDB();
$clientIp = getClientIp();

// Rate limit check: 5 attempts in 15 minutes
$rateLimit = checkRateLimit($db, $clientIp, 'login', 5, 15);
$isLocked = !$rateLimit['allowed'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $email        = trim($_POST['email'] ?? '');
    $password     = $_POST['password'] ?? '';
    $captchaInput = trim($_POST['captcha'] ?? '');
    $rememberMe   = !empty($_POST['remember_me']);

    if ($isLocked) {
        $error = "Too many failed login attempts. Your IP has been temporarily locked for {$rateLimit['locked_for_minutes']} minute(s) to protect your account.";
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } elseif (!verifyCaptcha($captchaInput)) {
        $error = 'Invalid CAPTCHA answer. Please solve the security puzzle.';
        hitRateLimit($db, $clientIp, 'login', 5, 15);
    } else {
        $stmt = $db->prepare("SELECT id, password, two_factor_enabled FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            hitRateLimit($db, $clientIp, 'login', 5, 15);
            $checkAgain = checkRateLimit($db, $clientIp, 'login', 5, 15);
            if (!$checkAgain['allowed']) {
                $error = "Too many failed attempts! Your IP is now locked for {$checkAgain['locked_for_minutes']} minutes.";
            } else {
                $error = "Invalid email or password. ({$checkAgain['remaining']} attempt(s) remaining before security lockout).";
            }
        } else {
            // Clear rate limits on successful password check
            clearRateLimit($db, $clientIp, 'login');

            // ── CHECK IF TWO-FACTOR AUTHENTICATION IS ENABLED ──
            if (!empty($user['two_factor_enabled'])) {
                $_SESSION['2fa_pending_user_id'] = (int)$user['id'];
                $_SESSION['2fa_remember_me']       = $rememberMe;
                header('Location: ' . APP_URL . '/login_2fa.php');
                exit;
            }

            // Normal login (2FA not enabled)
            $_SESSION['user_id'] = $user['id'];

            // Regenerate session ID to prevent fixation
            session_regenerate_id(true);

            // Remember Me cookie (30 days)
            if ($rememberMe) {
                $token   = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', time() + 30 * 24 * 3600);

                try {
                    $db->prepare(
                        "UPDATE users SET remember_token = ?, remember_expires = ? WHERE id = ?"
                    )->execute([$token, $expires, $user['id']]);
                } catch (\PDOException $e) {
                    // Column may not exist on first run — ignore
                }

                setcookie('remember_token', $token, [
                    'expires'  => time() + 30 * 24 * 3600,
                    'path'     => '/',
                    'httponly' => true,
                    'secure'   => false,
                    'samesite' => 'Lax',
                ]);
            }

            $redirect = $_GET['redirect'] ?? '';
            $redirect = filter_var($redirect, FILTER_SANITIZE_URL);
            if ($redirect && str_starts_with($redirect, APP_URL)) {
                header('Location: ' . $redirect);
            } else {
                header('Location: ' . APP_URL . '/dashboard.php');
            }
            exit;
        }
    }
}

// Generate new fresh CAPTCHA challenge
$captchaData = generateCaptcha('math');

$pageTitle = 'Login';
$metaDesc  = 'Log in to your InvoQuick account to manage invoices and clients.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?= e($metaDesc) ?>">
  <title><?= e($pageTitle) ?> — <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>

<div class="auth-page">
  <div class="auth-card">

    <!-- Logo -->
    <div class="auth-logo">
      <a href="<?= APP_URL ?>/" class="brand-logo text-decoration-none">
        <span class="brand-icon"><i class="bi bi-lightning-fill"></i></span>
        <span class="brand-text"><?= APP_NAME ?></span>
      </a>
    </div>

    <h1>Welcome Back</h1>
    <p class="auth-sub">Sign in to your account</p>

    <?php if (!empty($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
      <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($error) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php showFlash(); ?>

    <form method="POST" action="" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

      <!-- Email -->
      <div class="mb-3">
        <label class="form-label" for="email">Email Address</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-envelope"></i></span>
          <input type="email" id="email" name="email" class="form-control"
                 placeholder="you@example.com" value="<?= e($email) ?>"
                 autocomplete="email" required autofocus>
        </div>
      </div>

      <!-- Password -->
      <div class="mb-3">
        <div class="d-flex justify-content-between align-items-center">
          <label class="form-label mb-0" for="password">Password</label>
          <a href="#" class="footer-link" style="font-size:.8rem">Forgot password?</a>
        </div>
        <div class="input-group mt-1">
          <span class="input-group-text"><i class="bi bi-lock"></i></span>
          <input type="password" id="password" name="password" class="form-control"
                 placeholder="Your password" autocomplete="current-password" required>
          <button class="btn btn-outline-secondary" type="button"
                  onclick="togglePassword('password', this)">
            <i class="bi bi-eye"></i>
          </button>
        </div>
      </div>

      <!-- Security CAPTCHA Challenge -->
      <div class="mb-3">
        <label class="form-label d-flex justify-content-between align-items-center mb-1" for="captchaInput">
          <span class="fw-semibold"><i class="bi bi-shield-check text-primary me-1"></i>Security Verification</span>
          <a href="javascript:void(0)" onclick="refreshCaptcha()" class="text-decoration-none small text-primary" title="Generate new puzzle">
            <i class="bi bi-arrow-repeat me-1"></i>Refresh
          </a>
        </label>
        <div class="d-flex align-items-center gap-2 mb-2">
          <div id="captchaSvgContainer" class="shadow-sm rounded overflow-hidden">
            <?= $captchaData['svg'] ?>
          </div>
          <div class="small text-muted flex-grow-1" style="font-size:0.8rem;line-height:1.3">
            Solve the calculation or code to verify you are human.
          </div>
        </div>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-key-fill"></i></span>
          <input type="text" id="captchaInput" name="captcha" class="form-control"
                 placeholder="Enter result / answer" autocomplete="off" required>
        </div>
      </div>

      <!-- Remember Me -->
      <div class="mb-4">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="remember_me" name="remember_me" value="1">
          <label class="form-check-label" for="remember_me" style="font-size:.9rem">
            Remember me for 30 days
          </label>
        </div>
      </div>

      <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
      </button>
    </form>

    <hr class="my-4">

    <p class="text-center mb-0" style="font-size:.9rem">
      Don't have an account?
      <a href="<?= APP_URL ?>/register.php" class="fw-semibold" style="color:var(--primary)">Create Free Account</a>
    </p>

  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>
<script>
function togglePassword(inputId, btn) {
  const input = document.getElementById(inputId);
  const icon  = btn.querySelector('i');
  if (input.type === 'password') {
    input.type = 'text';
    icon.className = 'bi bi-eye-slash';
  } else {
    input.type = 'password';
    icon.className = 'bi bi-eye';
  }
}

function refreshCaptcha() {
  const container = document.getElementById('captchaSvgContainer');
  const input = document.getElementById('captchaInput');
  if (container) {
    container.style.opacity = '0.5';
    fetch('<?= APP_URL ?>/captcha_gen.php')
      .then(res => res.json())
      .then(data => {
        if (data.success && data.svg) {
          container.innerHTML = data.svg;
          container.style.opacity = '1';
          if (input) {
            input.value = '';
            input.focus();
          }
        }
      })
      .catch(() => {
        container.style.opacity = '1';
      });
  }
}
</script>
</body>
</html>
