<?php
/**
 * InvoQuick — security_2fa.php
 * Two-Factor Authentication (2FA / TOTP) Setup & Management.
 *
 * Supports:
 * - Google Authenticator, Microsoft Authenticator, Authy, Apple Keychain
 * - Instant QR code scanning & manual secret key entry
 * - 8 Emergency Single-Use Recovery Codes
 * - Safe Disable with password verification
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/totp.php';

requireLogin();
$user   = getCurrentUser();
$db     = getDB();
$userId = (int)$user['id'];

// Refresh user record from DB for 2FA state
$uStmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
$uStmt->execute([$userId]);
$userData = $uStmt->fetch();
$is2faEnabled = !empty($userData['two_factor_enabled']);

// Handle POST actions
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    checkCsrf();

    // ── 1. Enable 2FA (Verify code & activate) ─────────────────
    if (isset($_POST['enable_2fa'])) {
        $code   = trim($_POST['totp_code'] ?? '');
        $secret = trim($_POST['secret'] ?? '');

        if (empty($secret)) {
            flash('danger', 'Invalid session setup. Please try again.');
            header('Location: ' . APP_URL . '/security_2fa.php');
            exit;
        }

        if (InvoQuickTOTP::verifyCode($secret, $code)) {
            // Generate recovery codes
            $recoveryCodes = InvoQuickTOTP::generateRecoveryCodes(8);
            $recoveryJson  = json_encode($recoveryCodes);

            $stmt = $db->prepare(
                "UPDATE users
                 SET two_factor_enabled = 1,
                     two_factor_secret = ?,
                     two_factor_recovery_codes = ?,
                     two_factor_confirmed_at = NOW()
                 WHERE id = ?"
            );
            $stmt->execute([$secret, $recoveryJson, $userId]);

            // Save in session to show once to user
            $_SESSION['new_recovery_codes'] = $recoveryCodes;

            flash('success', '🎉 Two-Factor Authentication (2FA) is now ACTIVE on your account!');
            header('Location: ' . APP_URL . '/security_2fa.php?show_codes=1');
            exit;
        } else {
            flash('danger', '❌ Invalid 6-digit code. Please check the current time on your phone and try again.');
            header('Location: ' . APP_URL . '/security_2fa.php?retry=1');
            exit;
        }
    }

    // ── 2. Disable 2FA (Require current password for security) ──
    if (isset($_POST['disable_2fa'])) {
        $password = $_POST['current_password'] ?? '';

        if (!password_verify($password, $userData['password'])) {
            flash('danger', 'Incorrect password. Cannot disable 2FA.');
            header('Location: ' . APP_URL . '/security_2fa.php');
            exit;
        }

        $stmt = $db->prepare(
            "UPDATE users
             SET two_factor_enabled = 0,
                 two_factor_secret = NULL,
                 two_factor_recovery_codes = NULL,
                 two_factor_confirmed_at = NULL
             WHERE id = ?"
        );
        $stmt->execute([$userId]);

        flash('warning', 'Two-Factor Authentication has been disabled.');
        header('Location: ' . APP_URL . '/security_2fa.php');
        exit;
    }

    // ── 3. Regenerate Recovery Codes ───────────────────────────
    if (isset($_POST['regenerate_codes']) && $is2faEnabled) {
        $password = $_POST['confirm_password'] ?? '';
        if (!password_verify($password, $userData['password'])) {
            flash('danger', 'Incorrect password. Cannot regenerate recovery codes.');
            header('Location: ' . APP_URL . '/security_2fa.php');
            exit;
        }

        $newCodes = InvoQuickTOTP::generateRecoveryCodes(8);
        $db->prepare("UPDATE users SET two_factor_recovery_codes = ? WHERE id = ?")
           ->execute([json_encode($newCodes), $userId]);

        $_SESSION['new_recovery_codes'] = $newCodes;
        flash('success', 'New emergency recovery codes generated!');
        header('Location: ' . APP_URL . '/security_2fa.php?show_codes=1');
        exit;
    }
}

// Generate new pending secret if not active
$pendingSecret = InvoQuickTOTP::generateSecret();
$otpUri = InvoQuickTOTP::getProvisioningUri(APP_NAME, $userData['email'], $pendingSecret);
$qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . urlencode($otpUri);

$savedRecoveryCodes = !empty($userData['two_factor_recovery_codes']) ? json_decode($userData['two_factor_recovery_codes'], true) : [];
$justEnabledCodes = $_SESSION['new_recovery_codes'] ?? null;
unset($_SESSION['new_recovery_codes']);

$pageTitle = 'Two-Factor Authentication (2FA)';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
  <?php showFlash(); ?>

  <!-- Header -->
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
    <div>
      <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-1">
          <li class="breadcrumb-item"><a href="<?= APP_URL ?>/dashboard.php">Dashboard</a></li>
          <li class="breadcrumb-item"><a href="<?= APP_URL ?>/settings.php?tab=account">Account</a></li>
          <li class="breadcrumb-item active">Two-Factor Authentication</li>
        </ol>
      </nav>
      <h1 class="page-title mb-0">Two-Factor Authentication (2FA)</h1>
      <p class="text-muted small mb-0">Add an extra layer of bank-grade security to your account using TOTP.</p>
    </div>
    <div>
      <a href="<?= APP_URL ?>/settings.php?tab=account" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Back to Settings
      </a>
    </div>
  </div>

  <?php if (!empty($justEnabledCodes)): ?>
  <!-- Fresh Recovery Codes Alert Modal / Banner -->
  <div class="card border-0 shadow-sm mb-4 border-start border-4 border-warning" style="border-radius:14px;background:#FFFBEB;">
    <div class="card-body p-4">
      <div class="d-flex align-items-start gap-3">
        <div class="fs-2 text-warning"><i class="bi bi-shield-exclamation"></i></div>
        <div class="flex-grow-1">
          <h5 class="fw-bold text-dark mb-1">Save Your Emergency Recovery Codes!</h5>
          <p class="small text-muted mb-3">
            If you lose access to your phone or authenticator app, these one-time codes are the <strong>only way</strong> to regain access to your InvoQuick account. Store them in a secure password manager.
          </p>
          <div class="row g-2 mb-3">
            <?php foreach ($justEnabledCodes as $rCode): ?>
            <div class="col-6 col-sm-3">
              <div class="p-2 bg-white rounded border text-center font-monospace fw-bold text-dark small">
                <?= e($rCode) ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <button type="button" class="btn btn-sm btn-dark" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Print / Save as PDF
          </button>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="row g-4">
    <!-- Left: Setup or Status -->
    <div class="col-12 col-lg-7">
      <?php if ($is2faEnabled): ?>
        <!-- ACTIVE STATUS CARD -->
        <div class="card border-0 shadow-sm mb-4" style="border-radius:14px;">
          <div class="card-body p-4">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div style="width:52px;height:52px;border-radius:12px;background:#ECFDF5;color:#059669;display:flex;align-items:center;justify-content:center;font-size:1.8rem">
                <i class="bi bi-shield-fill-check"></i>
              </div>
              <div>
                <h5 class="fw-bold text-dark mb-0">Two-Factor Authentication is ACTIVE</h5>
                <span class="badge bg-success mt-1">
                  <i class="bi bi-check-circle-fill me-1"></i>Protected by TOTP Authenticator
                </span>
              </div>
            </div>
            <p class="text-muted small mb-4" style="line-height:1.6">
              Your account is fortified with Time-Based One-Time Passwords (TOTP). Every time you log in from an unrecognized device, you will be prompted for a 6-digit code from your authenticator app.
            </p>

            <div class="p-3 bg-light rounded mb-4" style="border:1px solid #E2E8F0;font-size:0.88rem;">
              <div class="d-flex justify-content-between align-items-center">
                <span class="text-muted">Confirmed Activated:</span>
                <strong class="text-dark"><?= fmtDate($userData['two_factor_confirmed_at'] ?? date('Y-m-d')) ?></strong>
              </div>
              <div class="d-flex justify-content-between align-items-center mt-2">
                <span class="text-muted">Unused Recovery Codes Remaining:</span>
                <strong class="text-dark"><?= is_array($savedRecoveryCodes) ? count($savedRecoveryCodes) : 0 ?> / 8</strong>
              </div>
            </div>

            <!-- Action buttons -->
            <div class="d-flex gap-2 flex-wrap">
              <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#disable2faModal">
                <i class="bi bi-shield-x me-1"></i>Disable 2FA
              </button>
              <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#regenCodesModal">
                <i class="bi bi-arrow-repeat me-1"></i>Regenerate Recovery Codes
              </button>
            </div>
          </div>
        </div>

      <?php else: ?>
        <!-- SETUP 2FA CARD -->
        <div class="card border-0 shadow-sm mb-4" style="border-radius:14px;">
          <div class="card-body p-4">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div style="width:52px;height:52px;border-radius:12px;background:#EEF2FF;color:#4F46E5;display:flex;align-items:center;justify-content:center;font-size:1.8rem">
                <i class="bi bi-phone-vibrate"></i>
              </div>
              <div>
                <h5 class="fw-bold text-dark mb-0">Set Up Authenticator App</h5>
                <span class="badge bg-secondary-subtle text-secondary mt-1">2FA Currently Disabled</span>
              </div>
            </div>

            <p class="text-muted small mb-4" style="line-height:1.6">
              Use any standard authenticator app (Google Authenticator, Microsoft Authenticator, Authy, Apple Keychain, or 1Password) on your mobile device.
            </p>

            <!-- Step 1: Scan QR Code -->
            <div class="mb-4 p-3 bg-light rounded" style="border:1px dashed #CBD5E1">
              <div class="fw-bold text-dark mb-2">
                <span class="badge bg-primary rounded-pill me-1">1</span> Scan this QR Code:
              </div>
              <div class="d-flex flex-column flex-sm-row align-items-center gap-3">
                <div class="p-2 bg-white rounded shadow-sm border text-center">
                  <img src="<?= e($qrCodeUrl) ?>" alt="2FA QR Code" width="160" height="160" class="img-fluid" style="image-rendering:pixelated">
                </div>
                <div class="small text-muted">
                  <p class="mb-2">Open your Authenticator app, tap <strong>"+"</strong> or <strong>Add Account</strong>, and scan the QR code.</p>
                  <div class="fw-semibold text-dark mb-1">Cannot scan? Enter key manually:</div>
                  <div class="font-monospace p-2 bg-white rounded border text-break select-all fw-bold text-primary" style="font-size:0.85rem">
                    <?= e($pendingSecret) ?>
                  </div>
                </div>
              </div>
            </div>

            <!-- Step 2: Verification Form -->
            <form method="POST" action="">
              <?= csrfField() ?>
              <input type="hidden" name="enable_2fa" value="1">
              <input type="hidden" name="secret" value="<?= e($pendingSecret) ?>">

              <div class="mb-3">
                <label class="form-label fw-bold text-dark" for="totp_code">
                  <span class="badge bg-primary rounded-pill me-1">2</span> Enter the 6-Digit Code from App:
                </label>
                <div class="input-group input-group-lg" style="max-width:320px">
                  <span class="input-group-text"><i class="bi bi-shield-lock"></i></span>
                  <input type="text" id="totp_code" name="totp_code" class="form-control font-monospace fw-bold text-center letter-spacing-lg"
                         placeholder="000 000" maxlength="6" inputmode="numeric" autocomplete="one-time-code" required autofocus>
                </div>
                <div class="form-text small">Enter the current 6-digit rolling code displayed on your screen.</div>
              </div>

              <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                <i class="bi bi-check2-circle me-1"></i>Verify &amp; Activate 2FA
              </button>
            </form>

          </div>
        </div>
      <?php endif; ?>
    </div>

    <!-- Right: Informational & Supported Apps -->
    <div class="col-12 col-lg-5">
      <div class="card border-0 shadow-sm mb-4" style="border-radius:14px;background:#F8FAFC;">
        <div class="card-body p-4">
          <h6 class="fw-bold text-dark mb-3"><i class="bi bi-info-circle-fill text-primary me-2"></i>Why use Two-Factor Authentication?</h6>
          <ul class="text-muted small ps-3 mb-0" style="line-height:1.75">
            <li><strong>Shield Against Stolen Passwords:</strong> Even if someone learns your password, they cannot log in without your physical device.</li>
            <li><strong>Protection for Invoicing &amp; Bank Records:</strong> Prevents unauthorized client data tampering or invoice manipulation.</li>
            <li><strong>Zero SMS Dependence:</strong> SMS codes can be intercepted via SIM swapping. App-based TOTP codes work 100% offline and cannot be intercepted.</li>
          </ul>
        </div>
      </div>

      <div class="card border-0 shadow-sm" style="border-radius:14px;">
        <div class="card-body p-4">
          <h6 class="fw-bold text-dark mb-3">Supported Authenticator Apps</h6>
          <div class="d-flex flex-column gap-2">
            <div class="d-flex align-items-center gap-3 p-2 rounded bg-light">
              <i class="bi bi-google fs-4 text-primary"></i>
              <div>
                <strong class="d-block small text-dark">Google Authenticator</strong>
                <span class="text-muted" style="font-size:0.75rem">Available on Android &amp; iOS</span>
              </div>
            </div>
            <div class="d-flex align-items-center gap-3 p-2 rounded bg-light">
              <i class="bi bi-microsoft fs-4 text-info"></i>
              <div>
                <strong class="d-block small text-dark">Microsoft Authenticator</strong>
                <span class="text-muted" style="font-size:0.75rem">Available on Android &amp; iOS</span>
              </div>
            </div>
            <div class="d-flex align-items-center gap-3 p-2 rounded bg-light">
              <i class="bi bi-apple fs-4 text-dark"></i>
              <div>
                <strong class="d-block small text-dark">Apple Keychain &amp; Authy</strong>
                <span class="text-muted" style="font-size:0.75rem">Built-in to iOS Settings &amp; Mac</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</main>

<!-- Modal: Disable 2FA -->
<div class="modal fade" id="disable2faModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <form method="POST" action="">
        <?= csrfField() ?>
        <input type="hidden" name="disable_2fa" value="1">
        <div class="modal-header bg-danger-subtle">
          <h6 class="modal-title fw-bold text-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i>Disable 2FA Protection?</h6>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-4">
          <p class="small text-muted mb-3">
            Disabling Two-Factor Authentication will reduce your account security. Please confirm your current password to proceed:
          </p>
          <div class="mb-3">
            <label class="form-label small fw-bold text-dark">Your Current Password</label>
            <input type="password" name="current_password" class="form-control" required placeholder="Enter password">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-sm btn-danger fw-bold">Disable 2FA Now</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal: Regenerate Recovery Codes -->
<div class="modal fade" id="regenCodesModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <form method="POST" action="">
        <?= csrfField() ?>
        <input type="hidden" name="regenerate_codes" value="1">
        <div class="modal-header">
          <h6 class="modal-title fw-bold">Regenerate Recovery Codes</h6>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-4">
          <p class="small text-muted mb-3">
            Regenerating will invalidate your old recovery codes. Enter your password to generate a fresh set:
          </p>
          <div class="mb-3">
            <label class="form-label small fw-bold text-dark">Confirm Password</label>
            <input type="password" name="confirm_password" class="form-control" required placeholder="Enter password">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-sm btn-primary fw-bold">Generate New Codes</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
