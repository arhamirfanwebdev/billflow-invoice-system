<?php
/**
 * InvoQuick — register.php
 * User registration page.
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

$errors = [];
$name   = '';
$email  = '';
$db = getDB();
$clientIp = getClientIp();

// Rate limit: max 5 registrations per hour per IP (Bot defense)
$rateLimit = checkRateLimit($db, $clientIp, 'register', 5, 60);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $name         = trim($_POST['name']     ?? '');
    $email        = trim($_POST['email']    ?? '');
    $password     = $_POST['password']      ?? '';
    $confirm      = $_POST['confirm']       ?? '';
    $captchaInput = trim($_POST['captcha']  ?? '');

    if (!$rateLimit['allowed']) {
        $errors[] = "Too many registration attempts from your IP. Please try again in {$rateLimit['locked_for_minutes']} minute(s).";
    }

    if (!verifyCaptcha($captchaInput)) {
        $errors[] = 'Invalid CAPTCHA security answer. Please solve the puzzle.';
        hitRateLimit($db, $clientIp, 'register', 5, 60);
    }

    // Validate
    if ($name === '') {
        $errors[] = 'Full name is required.';
    } elseif (mb_strlen($name) > 150) {
        $errors[] = 'Name is too long.';
    }

    if ($email === '') {
        $errors[] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    // Check email uniqueness
    if (empty($errors)) {
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors[] = 'An account with this email already exists. Please log in.';
        }
    }

    // Insert user
    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $db->prepare(
            "INSERT INTO users (name, email, password, plan) VALUES (?, ?, ?, 'free')"
        );
        $stmt->execute([$name, $email, $hash]);
        $userId = (int)$db->lastInsertId();

        clearRateLimit($db, $clientIp, 'register');
        $_SESSION['user_id'] = $userId;

        flash('success', 'Welcome to InvoQuick! Start by setting up your business profile.');
        header('Location: ' . APP_URL . '/settings.php');
        exit;
    }
}

// Generate new CAPTCHA
$captchaData = generateCaptcha('math');

// Set noindex for auth pages
$pageTitle = 'Create Free Account';
$metaDesc  = 'Sign up for InvoQuick and start creating professional invoices in seconds.';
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

    <h1>Create Your Account</h1>
    <p class="auth-sub">Free forever — no credit card required</p>

    <!-- Errors -->
    <?php if (!empty($errors)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
      <i class="bi bi-exclamation-triangle-fill me-2"></i>
      <?php foreach ($errors as $err): ?>
        <div><?= e($err) ?></div>
      <?php endforeach; ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <form method="POST" action="" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

      <!-- Full Name -->
      <div class="mb-3">
        <label class="form-label" for="name">Full Name</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-person"></i></span>
          <input type="text" id="name" name="name" class="form-control"
                 placeholder="John Doe" value="<?= e($name) ?>"
                 autocomplete="name" required autofocus>
        </div>
      </div>

      <!-- Email -->
      <div class="mb-3">
        <label class="form-label" for="email">Email Address</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-envelope"></i></span>
          <input type="email" id="email" name="email" class="form-control"
                 placeholder="you@example.com" value="<?= e($email) ?>"
                 autocomplete="email" required>
        </div>
      </div>

      <!-- Password -->
      <div class="mb-3">
        <label class="form-label" for="password">Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-lock"></i></span>
          <input type="password" id="password" name="password" class="form-control"
                 placeholder="Min. 8 characters" autocomplete="new-password" required>
          <button class="btn btn-outline-secondary" type="button" id="togglePwd"
                  onclick="togglePassword('password', this)">
            <i class="bi bi-eye"></i>
          </button>
        </div>
        <div class="strength-bar mt-2">
          <div class="strength-fill" id="strengthFill"></div>
        </div>
        <div class="d-flex justify-content-between mt-1">
          <span class="form-text">Use 8+ characters with uppercase, numbers, symbols</span>
          <span class="form-text fw-semibold" id="strengthText"></span>
        </div>
      </div>

      <!-- Confirm Password -->
      <div class="mb-3">
        <label class="form-label" for="confirm">Confirm Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
          <input type="password" id="confirm" name="confirm" class="form-control"
                 placeholder="Repeat your password" autocomplete="new-password" required>
        </div>
      </div>

      <!-- Security CAPTCHA Challenge -->
      <div class="mb-4">
        <label class="form-label d-flex justify-content-between align-items-center mb-1" for="captchaInput">
          <span class="fw-semibold"><i class="bi bi-shield-check text-primary me-1"></i>Bot Verification</span>
          <a href="javascript:void(0)" onclick="refreshCaptcha()" class="text-decoration-none small text-primary" title="Generate new puzzle">
            <i class="bi bi-arrow-repeat me-1"></i>Refresh
          </a>
        </label>
        <div class="d-flex align-items-center gap-2 mb-2">
          <div id="captchaSvgContainer" class="shadow-sm rounded overflow-hidden">
            <?= $captchaData['svg'] ?>
          </div>
          <div class="small text-muted flex-grow-1" style="font-size:0.8rem;line-height:1.3">
            Solve to prevent automated spambots and brute-force abuse.
          </div>
        </div>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-key-fill"></i></span>
          <input type="text" id="captchaInput" name="captcha" class="form-control"
                 placeholder="Enter result / answer" autocomplete="off" required>
        </div>
      </div>

      <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
        <i class="bi bi-rocket-takeoff-fill me-2"></i>Create Free Account
      </button>

      <p class="text-center text-muted small mt-3 mb-0">
        By signing up you agree to our
        <a href="#" class="footer-link">Terms of Service</a> &amp;
        <a href="#" class="footer-link">Privacy Policy</a>.
      </p>
    </form>

    <hr class="my-4">

    <p class="text-center mb-0" style="font-size:.9rem">
      Already have an account?
      <a href="<?= APP_URL ?>/login.php" class="fw-semibold" style="color:var(--primary)">Sign In</a>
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
