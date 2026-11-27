<?php
/**
 * InvoQuick — settings.php
 * 5-tab settings page: Business Profile, Invoice Defaults,
 * Payment Details, Account & Password, Billing.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user = getCurrentUser();
$db   = getDB();

// Determine active tab
$tab = $_GET['tab'] ?? 'profile';
$validTabs = ['profile', 'invoice', 'payment', 'account', 'billing'];
if (!in_array($tab, $validTabs, true)) $tab = 'profile';

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $postedTab = $_POST['tab'] ?? 'profile';

    /* ── TAB 1: Business Profile ──────────────────────────── */
    if ($postedTab === 'profile') {
        $companyName    = trim($_POST['company_name']    ?? '');
        $companyEmail   = trim($_POST['company_email']   ?? '');
        $companyPhone   = trim($_POST['company_phone']   ?? '');
        $companyAddress = trim($_POST['company_address'] ?? '');
        $companyCity    = trim($_POST['company_city']    ?? '');
        $companyCountry = trim($_POST['company_country'] ?? '');
        $issuerNtn      = trim($_POST['issuer_ntn']      ?? '');
        $fbrStrn        = trim($_POST['fbr_strn']        ?? '');
        $isPseb         = isset($_POST['is_pseb_registered']) ? 1 : 0;
        $logoPath       = $user['logo_path'] ?? '';

        // Logo upload (Hardened with secureUploadFile)
        if (!empty($_FILES['logo']['name'])) {
            $uploadRes = secureUploadFile(
                file: $_FILES['logo'],
                type: 'image',
                subDir: 'logos',
                filenamePrefix: 'logo_' . (int)$user['id'],
                maxBytes: 2 * 1024 * 1024
            );
            if ($uploadRes['success']) {
                $logoPath = $uploadRes['path'];
            } else {
                flash('danger', $uploadRes['error']);
            }
        }

        $db->prepare(
            "UPDATE user_settings
             SET company_name=?, company_email=?, company_phone=?,
                 company_address=?, company_city=?, company_country=?, logo_path=?,
                 issuer_ntn=?, fbr_strn=?, is_pseb_registered=?
             WHERE user_id=?"
        )->execute([
            $companyName, $companyEmail, $companyPhone,
            $companyAddress, $companyCity, $companyCountry,
            $logoPath, $issuerNtn, $fbrStrn, $isPseb, $user['id']
        ]);

        // Update user name
        $name = trim($_POST['name'] ?? $user['name']);
        if ($name !== '') {
            $db->prepare("UPDATE users SET name=? WHERE id=?")->execute([$name, $user['id']]);
        }

        flash('success', 'Business profile saved.');
        header('Location: ' . APP_URL . '/settings.php?tab=profile');
        exit;
    }

    /* ── TAB 2: Invoice Defaults ──────────────────────────── */
    if ($postedTab === 'invoice') {
        $currency    = trim($_POST['default_currency']      ?? 'PKR');
        $taxRate     = (float)($_POST['default_tax_rate']   ?? 0);
        $defaultWht  = (float)($_POST['default_wht_rate']   ?? 0);
        $terms       = (int)($_POST['default_payment_terms'] ?? 30);
        $prefix      = trim($_POST['invoice_prefix']        ?? 'INV');
        $nextNum     = max(1, (int)($_POST['invoice_next_number'] ?? 1001));
        $footerNotes = trim($_POST['footer_notes']          ?? '');

        $db->prepare(
            "UPDATE user_settings
             SET default_currency=?, default_tax_rate=?, default_payment_terms=?,
                 invoice_prefix=?, invoice_next_number=?, footer_notes=?, default_wht_rate=?
             WHERE user_id=?"
        )->execute([
            $currency, $taxRate, $terms,
            $prefix, $nextNum, $footerNotes, $defaultWht,
            $user['id']
        ]);

        flash('success', 'Invoice defaults saved.');
        header('Location: ' . APP_URL . '/settings.php?tab=invoice');
        exit;
    }

    /* ── TAB 3: Payment Details ───────────────────────────── */
    if ($postedTab === 'payment') {
        $payoneerEmail = trim($_POST['payoneer_email'] ?? '');
        $bankName      = trim($_POST['bank_name']      ?? '');
        $bankAccount   = trim($_POST['bank_account']   ?? '');
        $bankIban      = trim($_POST['bank_iban']      ?? '');
        $jazzcashNo    = trim($_POST['jazzcash_no']    ?? '');
        $jazzcashTitle = trim($_POST['jazzcash_title'] ?? '');
        $easypaisaNo   = trim($_POST['easypaisa_no']   ?? '');
        $easypaisaTitle= trim($_POST['easypaisa_title']?? '');
        $paypalMe      = trim($_POST['paypal_me']      ?? '');
        $payfastMid    = trim($_POST['payfast_merchant_id'] ?? '');
        $payfastKey    = trim($_POST['payfast_secured_key'] ?? '');

        $db->prepare(
            "UPDATE user_settings
             SET payoneer_email=?, bank_name=?, bank_account=?, bank_iban=?,
                 jazzcash_no=?, jazzcash_title=?, easypaisa_no=?, easypaisa_title=?,
                 paypal_me=?, payfast_merchant_id=?, payfast_secured_key=?
             WHERE user_id=?"
        )->execute([
            $payoneerEmail, $bankName, $bankAccount, $bankIban,
            $jazzcashNo, $jazzcashTitle, $easypaisaNo, $easypaisaTitle,
            $paypalMe, $payfastMid, $payfastKey,
            $user['id']
        ]);

        flash('success', 'Payment details saved. They will appear on all future invoices.');
        header('Location: ' . APP_URL . '/settings.php?tab=payment');
        exit;
    }

    /* ── TAB 4: Account & Password ────────────────────────── */
    if ($postedTab === 'account') {
        $action = $_POST['account_action'] ?? '';

        // Update name/email
        if ($action === 'update_profile') {
            $newName  = trim($_POST['name']  ?? '');
            $newEmail = trim($_POST['email'] ?? '');

            if ($newName === '') {
                flash('danger', 'Name cannot be empty.');
            } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                flash('danger', 'Invalid email address.');
            } else {
                // Check email uniqueness
                $chk = $db->prepare("SELECT id FROM users WHERE email=? AND id != ? LIMIT 1");
                $chk->execute([$newEmail, $user['id']]);
                if ($chk->fetch()) {
                    flash('danger', 'That email is already in use by another account.');
                } else {
                    $db->prepare("UPDATE users SET name=?, email=? WHERE id=?")->execute([$newName, $newEmail, $user['id']]);
                    flash('success', 'Account details updated.');
                }
            }
        }

        // Change password
        if ($action === 'change_password') {
            $currentPwd = $_POST['current_password'] ?? '';
            $newPwd     = $_POST['new_password']     ?? '';
            $confPwd    = $_POST['confirm_password'] ?? '';

            $row = $db->prepare("SELECT password FROM users WHERE id=? LIMIT 1");
            $row->execute([$user['id']]);
            $row = $row->fetch();

            if (!password_verify($currentPwd, $row['password'])) {
                flash('danger', 'Current password is incorrect.');
            } elseif (strlen($newPwd) < 8) {
                flash('danger', 'New password must be at least 8 characters.');
            } elseif ($newPwd !== $confPwd) {
                flash('danger', 'New passwords do not match.');
            } else {
                $hash = password_hash($newPwd, PASSWORD_BCRYPT);
                $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hash, $user['id']]);
                flash('success', 'Password changed successfully.');
            }
        }

        // Delete account
        if ($action === 'delete_account') {
            $confirm = trim($_POST['delete_confirm'] ?? '');
            if ($confirm !== 'DELETE') {
                flash('danger', 'You must type DELETE to confirm account deletion.');
            } else {
                $db->prepare("DELETE FROM users WHERE id=?")->execute([$user['id']]);
                session_destroy();
                header('Location: ' . APP_URL . '/?deleted=1');
                exit;
            }
        }

        header('Location: ' . APP_URL . '/settings.php?tab=account');
        exit;
    }
}

// Refresh user after possible update
$user = getCurrentUser();
$pageTitle = 'Settings';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4" style="max-width:860px">
  <?php showFlash(); ?>

  <!-- Header -->
  <div class="mb-4">
    <h1 class="page-title">Settings</h1>
    <p class="page-subtitle">Manage your account, invoicing preferences and payment details.</p>
  </div>

  <!-- Tab Navigation -->
  <ul class="nav settings-nav border-bottom mb-4" id="settingsTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <a class="nav-link <?= $tab === 'profile' ? 'active' : '' ?>"
         href="<?= APP_URL ?>/settings.php?tab=profile">
        <i class="bi bi-building me-1"></i>Business Profile
      </a>
    </li>
    <li class="nav-item" role="presentation">
      <a class="nav-link <?= $tab === 'invoice' ? 'active' : '' ?>"
         href="<?= APP_URL ?>/settings.php?tab=invoice">
        <i class="bi bi-file-earmark-text me-1"></i>Invoice Defaults
      </a>
    </li>
    <li class="nav-item" role="presentation">
      <a class="nav-link <?= $tab === 'payment' ? 'active' : '' ?>"
         href="<?= APP_URL ?>/settings.php?tab=payment">
        <i class="bi bi-credit-card me-1"></i>Payment Details
      </a>
    </li>
    <li class="nav-item" role="presentation">
      <a class="nav-link <?= $tab === 'account' ? 'active' : '' ?>"
         href="<?= APP_URL ?>/settings.php?tab=account">
        <i class="bi bi-person-gear me-1"></i>Account
      </a>
    </li>
    <li class="nav-item" role="presentation">
      <a class="nav-link <?= $tab === 'billing' ? 'active' : '' ?>"
         href="<?= APP_URL ?>/settings.php?tab=billing">
        <i class="bi bi-receipt me-1"></i>Billing
      </a>
    </li>
    <li class="nav-item ms-md-auto" role="presentation">
      <a class="nav-link text-primary fw-semibold"
         href="<?= APP_URL ?>/backup.php">
        <i class="bi bi-hdd-network-fill me-1"></i>Offline Backup &amp; Export
      </a>
    </li>
  </ul>

  <!-- ═══════════════════════════════════════════════════════
       TAB 1: Business Profile
       ═══════════════════════════════════════════════════════ -->
  <?php if ($tab === 'profile'): ?>
  <div class="card">
    <div class="card-header py-3 px-4">
      <h5 class="mb-0" style="font-family:var(--font-display);font-weight:700">
        <i class="bi bi-building me-2 text-primary"></i>Business Profile
      </h5>
    </div>
    <div class="card-body p-4">
      <form method="POST" action="?tab=profile" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="tab" value="profile">

        <div class="row g-3">

          <!-- Your Name (account) -->
          <div class="col-12 col-md-6">
            <label class="form-label" for="name">Your Full Name</label>
            <input type="text" id="name" name="name" class="form-control"
                   value="<?= e($user['name']) ?>" required>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="company_name">Company / Business Name</label>
            <input type="text" id="company_name" name="company_name" class="form-control"
                   value="<?= e($user['company_name']) ?>"
                   placeholder="Leave blank to use your name">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="company_email">Business Email</label>
            <input type="email" id="company_email" name="company_email" class="form-control"
                   value="<?= e($user['company_email']) ?>"
                   placeholder="billing@yourcompany.com">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="company_phone">Business Phone</label>
            <input type="tel" id="company_phone" name="company_phone" class="form-control"
                   value="<?= e($user['company_phone']) ?>"
                   placeholder="+92 300 0000000">
          </div>
          <div class="col-12">
            <label class="form-label" for="company_address">Business Address</label>
            <textarea id="company_address" name="company_address" class="form-control"
                      rows="2" placeholder="Street address…"><?= e($user['company_address']) ?></textarea>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="company_city">City</label>
            <input type="text" id="company_city" name="company_city" class="form-control"
                   value="<?= e($user['company_city']) ?>" placeholder="Karachi">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="company_country">Country</label>
            <select id="company_country" name="company_country" class="form-select">
              <option value="">Select country…</option>
              <?php foreach (countries() as $ctry): ?>
              <option value="<?= e($ctry) ?>" <?= $user['company_country'] === $ctry ? 'selected' : '' ?>>
                <?= e($ctry) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Business NTN / Tax ID -->
          <div class="col-12 col-md-6">
            <label class="form-label" for="issuer_ntn">NTN (National Tax Number)</label>
            <input type="text" id="issuer_ntn" name="issuer_ntn" class="form-control"
                   value="<?= e($user['issuer_ntn'] ?? '') ?>"
                   placeholder="e.g. 4240146-2">
            <div class="form-text">Shown on invoice "Issued By" card.</div>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="fbr_strn">STRN (Sales Tax Registration No.)</label>
            <input type="text" id="fbr_strn" name="fbr_strn" class="form-control"
                   value="<?= e($user['fbr_strn'] ?? '') ?>"
                   placeholder="e.g. 03-00-1234-001-12">
            <div class="form-text">Your Sales Tax Registration No. shown alongside NTN on invoices.</div>
          </div>
          <div class="col-12">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" role="switch"
                     id="is_pseb_registered" name="is_pseb_registered"
                     <?= !empty($user['is_pseb_registered']) ? 'checked' : '' ?>>
              <label class="form-check-label fw-semibold" for="is_pseb_registered">
                <i class="bi bi-patch-check-fill text-success me-1"></i>
                PSEB Registered (IT/ITeS Freelancer — 0.25% tax rate on foreign income)
              </label>
            </div>
            <div class="form-text ms-4">
              Enables the PSEB exemption note on invoices billed in foreign currency (Section 154A).
            </div>
          </div>

          <!-- Logo -->
          <div class="col-12">
            <label class="form-label">Company Logo</label>
            <div class="d-flex align-items-center gap-3 flex-wrap">
              <?php if (!empty($user['logo_path']) && file_exists(UPLOADS_DIR . $user['logo_path'])): ?>
              <img id="logoPreview"
                   src="<?= UPLOADS_URL . e($user['logo_path']) ?>?v=<?= time() ?>"
                   alt="Current logo"
                   style="max-height:60px;max-width:160px;object-fit:contain;
                          border:1px solid var(--border);border-radius:var(--radius-sm);
                          padding:.35rem;background:#fff">
              <?php else: ?>
              <img id="logoPreview"
                   src="" alt="Logo preview"
                   style="max-height:60px;max-width:160px;object-fit:contain;
                          border:1px dashed var(--border);border-radius:var(--radius-sm);
                          padding:.35rem;display:none">
              <?php endif; ?>
              <div>
                <input type="file" id="logo_input" name="logo" class="form-control"
                       accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml"
                       style="max-width:300px">
                <div class="form-text">Max 2 MB. JPG, PNG, GIF, WEBP, SVG accepted.</div>
              </div>
            </div>
          </div>

        </div>

        <div class="mt-4">
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-floppy-fill me-1"></i>Save Profile
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- ═══════════════════════════════════════════════════════
       TAB 2: Invoice Defaults
       ═══════════════════════════════════════════════════════ -->
  <?php elseif ($tab === 'invoice'): ?>
  <div class="card">
    <div class="card-header py-3 px-4">
      <h5 class="mb-0" style="font-family:var(--font-display);font-weight:700">
        <i class="bi bi-file-earmark-text me-2 text-primary"></i>Invoice Defaults
      </h5>
    </div>
    <div class="card-body p-4">
      <form method="POST" action="?tab=invoice">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="tab" value="invoice">

        <div class="row g-3">
          <div class="col-12 col-md-6">
            <label class="form-label" for="default_currency">Default Currency</label>
            <select id="default_currency" name="default_currency" class="form-select">
              <?php foreach (currencies() as $code => $label): ?>
              <option value="<?= e($code) ?>" <?= ($user['default_currency'] ?? 'PKR') === $code ? 'selected' : '' ?>>
                <?= e($label) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="default_tax_rate">Default Tax Rate (%)</label>
            <input type="number" id="default_tax_rate" name="default_tax_rate"
                   class="form-control" min="0" max="100" step="0.01"
                   value="<?= e($user['default_tax_rate'] ?? 0) ?>"
                   placeholder="0">
            <div class="form-text">Applied automatically to new invoices. Can be changed per-invoice.</div>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="default_payment_terms">Default Payment Terms</label>
            <select id="default_payment_terms" name="default_payment_terms" class="form-select">
              <?php foreach ([7, 14, 30, 45, 60] as $d): ?>
              <option value="<?= $d ?>" <?= (int)($user['default_payment_terms'] ?? 30) === $d ? 'selected' : '' ?>>
                Net <?= $d ?> days
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-3">
            <label class="form-label" for="invoice_prefix">Invoice Prefix</label>
            <input type="text" id="invoice_prefix" name="invoice_prefix"
                   class="form-control" maxlength="20"
                   value="<?= e($user['invoice_prefix'] ?? 'INV') ?>"
                   placeholder="INV">
          </div>
          <div class="col-12 col-md-3">
            <label class="form-label" for="invoice_next_number">Next Invoice Number</label>
            <input type="number" id="invoice_next_number" name="invoice_next_number"
                   class="form-control" min="1"
                   value="<?= e($user['invoice_next_number'] ?? 1001) ?>">
            <div class="form-text">e.g. <?= e($user['invoice_prefix'] ?? 'INV') ?>-<?= e($user['invoice_next_number'] ?? 1001) ?></div>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="default_wht_rate">Default WHT Rate (%)</label>
            <input type="number" id="default_wht_rate" name="default_wht_rate"
                   class="form-control" min="0" max="100" step="0.01"
                   value="<?= e($user['default_wht_rate'] ?? 0) ?>"
                   placeholder="0">
            <div class="form-text">Withholding Tax (Section 153). Pre-filled on new invoices. Common: 4.5% (services filer), 8% (services non-filer). Set 0 if not applicable.</div>
          </div>
          <div class="col-12">
            <label class="form-label" for="footer_notes">Default Invoice Notes / Footer</label>
            <textarea id="footer_notes" name="footer_notes" class="form-control" rows="3"
                      placeholder="Thank you for your business! Payment due within 30 days."><?= e($user['footer_notes'] ?? '') ?></textarea>
            <div class="form-text">Pre-filled on every new invoice. You can edit per-invoice.</div>
          </div>
        </div>

        <div class="mt-4">
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-floppy-fill me-1"></i>Save Defaults
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- ═══════════════════════════════════════════════════════
       TAB 3: Payment Details
       ═══════════════════════════════════════════════════════ -->
  <?php elseif ($tab === 'payment'): ?>
  <div class="card">
    <div class="card-header py-3 px-4">
      <h5 class="mb-0" style="font-family:var(--font-display);font-weight:700">
        <i class="bi bi-credit-card me-2 text-primary"></i>Payment Details
      </h5>
    </div>
    <div class="card-body p-4">
      <div class="alert alert-primary mb-4" style="border-left:4px solid var(--primary)">
        <i class="bi bi-info-circle-fill me-2"></i>
        <strong>These details appear on every invoice you send.</strong>
        Fill in your Payoneer email for international clients and your bank details for local clients.
      </div>

      <form method="POST" action="?tab=payment">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="tab" value="payment">

        <!-- Payoneer -->
        <h6 style="font-family:var(--font-display);font-weight:700;margin-bottom:1rem;
                   padding-bottom:.5rem;border-bottom:1px solid var(--border)">
          <i class="bi bi-globe2 me-2 text-primary"></i>Payoneer (International Payments)
        </h6>
        <div class="row g-3 mb-4">
          <div class="col-12 col-md-8">
            <label class="form-label" for="payoneer_email">Payoneer Email Address</label>
            <input type="email" id="payoneer_email" name="payoneer_email"
                   class="form-control" placeholder="your.name@payoneer.com"
                   value="<?= e($user['payoneer_email'] ?? '') ?>">
          </div>
          <div class="col-12">
            <div class="p-3" style="background:var(--primary-light);border-radius:var(--radius-sm);font-size:.85rem">
              <p class="mb-1">
                <i class="bi bi-arrow-right-circle-fill me-1 text-primary"></i>
                <strong>How it works:</strong> International clients (USA, UK, Canada) pay to your Payoneer email.
              </p>
              <p class="mb-1">
                <i class="bi bi-arrow-right-circle-fill me-1 text-primary"></i>
                Payoneer pays out to your Pakistani bank (HBL, UBL, MCB, Meezan Bank) every 2 weeks.
              </p>
              <p class="mb-0 text-muted">
                <i class="bi bi-link-45deg me-1"></i>
                Don't have Payoneer?
                <a href="https://www.payoneer.com" target="_blank" rel="noopener" class="footer-link fw-semibold">
                  Sign up free at payoneer.com
                </a>
              </p>
            </div>
          </div>
        </div>

        <!-- Pakistani Bank -->
        <h6 style="font-family:var(--font-display);font-weight:700;margin-bottom:1rem;
                   padding-bottom:.5rem;border-bottom:1px solid var(--border)">
          <i class="bi bi-bank2 me-2" style="color:var(--accent)"></i>Pakistani Bank Account (Local Payments)
        </h6>
        <div class="row g-3">
          <div class="col-12 col-md-6">
            <label class="form-label" for="bank_name">Bank Name</label>
            <select id="bank_name" name="bank_name" class="form-select">
              <option value="">Select bank…</option>
              <?php
              $allBanks = pakistaniBanks();
              if (!empty($user['bank_name']) && !in_array($user['bank_name'], $allBanks, true)) {
                  $allBanks[] = $user['bank_name'];
              }
              foreach ($allBanks as $b): ?>
              <option value="<?= e($b) ?>" <?= ($user['bank_name'] ?? '') === $b ? 'selected' : '' ?>>
                <?= e($b) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="bank_account">Account Title &amp; Number</label>
            <input type="text" id="bank_account" name="bank_account" class="form-control"
                   placeholder="Ahmed Ali — 0123-4567890-01"
                   value="<?= e($user['bank_account'] ?? '') ?>">
          </div>
          <div class="col-12">
            <label class="form-label" for="bank_iban">IBAN</label>
            <input type="text" id="bank_iban" name="bank_iban" class="form-control"
                   placeholder="PK36SCBL0000001123456702"
                   value="<?= e($user['bank_iban'] ?? '') ?>"
                   style="font-family:var(--font-mono)">
            <div class="form-text">
              Pakistani IBAN format: PK followed by 22 digits. For international wire transfers.
            </div>
          </div>
          <div class="col-12">
            <div class="p-3" style="background:#F0FDF4;border-radius:var(--radius-sm);font-size:.85rem;color:var(--text-muted)">
              <i class="bi bi-info-circle me-1 text-success"></i>
              For local Pakistani clients, share your bank account directly.
              For international clients, use your Payoneer email above.
            </div>
          </div>
        </div>

        <!-- Mobile Wallets (Pakistan) -->
        <h6 style="font-family:var(--font-display);font-weight:700;margin-bottom:1rem;margin-top:1.5rem;
                   padding-bottom:.5rem;border-bottom:1px solid var(--border)">
          <i class="bi bi-phone-fill me-2 text-danger"></i>Mobile Wallets (JazzCash &amp; Easypaisa)
        </h6>
        <div class="row g-3 mb-4">
          <!-- JazzCash -->
          <div class="col-12 col-md-6">
            <label class="form-label" for="jazzcash_no">JazzCash Mobile Number</label>
            <input type="text" id="jazzcash_no" name="jazzcash_no" class="form-control"
                   placeholder="0300-1234567" value="<?= e($user['jazzcash_no'] ?? '') ?>">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="jazzcash_title">JazzCash Account Title</label>
            <input type="text" id="jazzcash_title" name="jazzcash_title" class="form-control"
                   placeholder="Muhammad Arham" value="<?= e($user['jazzcash_title'] ?? '') ?>">
          </div>
          <!-- Easypaisa -->
          <div class="col-12 col-md-6">
            <label class="form-label" for="easypaisa_no">Easypaisa Mobile Number</label>
            <input type="text" id="easypaisa_no" name="easypaisa_no" class="form-control"
                   placeholder="0345-1234567" value="<?= e($user['easypaisa_no'] ?? '') ?>">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="easypaisa_title">Easypaisa Account Title</label>
            <input type="text" id="easypaisa_title" name="easypaisa_title" class="form-control"
                   placeholder="Muhammad Arham" value="<?= e($user['easypaisa_title'] ?? '') ?>">
          </div>
        </div>

        <!-- PayPal & Online Gateways -->
        <h6 style="font-family:var(--font-display);font-weight:700;margin-bottom:1rem;margin-top:1.5rem;
                   padding-bottom:.5rem;border-bottom:1px solid var(--border)">
          <i class="bi bi-lightning-charge-fill me-2 text-primary"></i>Online Gateways &amp; Links
        </h6>
        <div class="row g-3 mb-4">
          <div class="col-12 col-md-6">
            <label class="form-label" for="paypal_me">PayPal.me Username</label>
            <div class="input-group">
              <span class="input-group-text">paypal.me/</span>
              <input type="text" id="paypal_me" name="paypal_me" class="form-control"
                     placeholder="yourusername" value="<?= e($user['paypal_me'] ?? '') ?>">
            </div>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="payfast_merchant_id">PayFast Merchant ID (Pakistan APG)</label>
            <input type="text" id="payfast_merchant_id" name="payfast_merchant_id" class="form-control"
                   placeholder="e.g. 12345" value="<?= e($user['payfast_merchant_id'] ?? '') ?>">
          </div>
          <div class="col-12">
            <label class="form-label" for="payfast_secured_key">PayFast Secured Key</label>
            <input type="password" id="payfast_secured_key" name="payfast_secured_key" class="form-control"
                   placeholder="Secret key from PayFast portal" value="<?= e($user['payfast_secured_key'] ?? '') ?>">
          </div>
        </div>

        <div class="mt-4">
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-floppy-fill me-1"></i>Save Payment Details
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- ═══════════════════════════════════════════════════════
       TAB 4: Account & Password
       ═══════════════════════════════════════════════════════ -->
  <?php elseif ($tab === 'account'): ?>

  <!-- Update name / email -->
  <div class="card mb-4">
    <div class="card-header py-3 px-4">
      <h5 class="mb-0" style="font-family:var(--font-display);font-weight:700">
        <i class="bi bi-person me-2 text-primary"></i>Account Details
      </h5>
    </div>
    <div class="card-body p-4">
      <form method="POST" action="?tab=account">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="tab" value="account">
        <input type="hidden" name="account_action" value="update_profile">
        <div class="row g-3">
          <div class="col-12 col-md-6">
            <label class="form-label" for="acc_name">Full Name</label>
            <input type="text" id="acc_name" name="name" class="form-control"
                   value="<?= e($user['name']) ?>" required>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="acc_email">Email Address</label>
            <input type="email" id="acc_email" name="email" class="form-control"
                   value="<?= e($user['email']) ?>" required>
          </div>
        </div>
        <div class="mt-3">
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-floppy-fill me-1"></i>Update Details
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Change Password -->
  <div class="card mb-4">
    <div class="card-header py-3 px-4">
      <h5 class="mb-0" style="font-family:var(--font-display);font-weight:700">
        <i class="bi bi-key me-2 text-primary"></i>Change Password
      </h5>
    </div>
    <div class="card-body p-4">
      <form method="POST" action="?tab=account">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="tab" value="account">
        <input type="hidden" name="account_action" value="change_password">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label" for="current_password">Current Password</label>
            <input type="password" id="current_password" name="current_password"
                   class="form-control" required autocomplete="current-password">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="new_password">New Password</label>
            <input type="password" id="new_password" name="new_password"
                   class="form-control" required autocomplete="new-password"
                   minlength="8">
            <div class="form-text">Minimum 8 characters.</div>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="confirm_password">Confirm New Password</label>
            <input type="password" id="confirm_password" name="confirm_password"
                   class="form-control" required autocomplete="new-password">
          </div>
        </div>
        <div class="mt-3">
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-shield-lock-fill me-1"></i>Change Password
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Two-Factor Authentication (2FA) Security Card -->
  <?php
  $twoFaCheck = $db->prepare("SELECT two_factor_enabled FROM users WHERE id = ? LIMIT 1");
  $twoFaCheck->execute([$user['id']]);
  $has2faActive = !empty($twoFaCheck->fetchColumn());
  ?>
  <div class="card mb-4 border-0 shadow-sm" style="border-radius:14px;border-left:5px solid <?= $has2faActive ? '#059669' : '#4F46E5' ?>!important;">
    <div class="card-body p-4">
      <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div class="d-flex align-items-center gap-3">
          <div style="width:48px;height:48px;border-radius:12px;background:<?= $has2faActive ? '#ECFDF5' : '#EEF2FF' ?>;color:<?= $has2faActive ? '#059669' : '#4F46E5' ?>;display:flex;align-items:center;justify-content:center;font-size:1.6rem">
            <i class="bi bi-shield-lock-fill"></i>
          </div>
          <div>
            <h5 class="fw-bold mb-1" style="font-family:var(--font-display)">Two-Factor Authentication (2FA)</h5>
            <p class="text-muted small mb-0">
              <?= $has2faActive ? '<span class="badge bg-success me-1">Active</span> Protects account with Google Authenticator / TOTP verification codes.' : '<span class="badge bg-secondary me-1">Disabled</span> Add bank-grade security to your invoicing account using an authenticator app.' ?>
            </p>
          </div>
        </div>
        <div>
          <a href="<?= APP_URL ?>/security_2fa.php" class="btn <?= $has2faActive ? 'btn-outline-primary' : 'btn-primary' ?> px-4 fw-semibold">
            <i class="bi bi-shield-check me-1"></i><?= $has2faActive ? 'Manage 2FA &amp; Recovery Codes' : 'Enable 2FA Protection' ?>
          </a>
        </div>
      </div>
    </div>
  </div>

  <!-- Danger Zone -->
  <div class="danger-zone">
    <h5 style="font-family:var(--font-display);font-weight:700;color:var(--danger);margin-bottom:.5rem">
      <i class="bi bi-exclamation-triangle-fill me-2"></i>Danger Zone
    </h5>
    <p style="font-size:.875rem;margin-bottom:1.25rem">
      Permanently delete your account, all your invoices, clients and data. <strong>This cannot be undone.</strong>
    </p>
    <form method="POST" action="?tab=account">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="tab" value="account">
      <input type="hidden" name="account_action" value="delete_account">
      <div class="row g-2 align-items-end">
        <div class="col-12 col-md-6">
          <label class="form-label" for="deleteConfirmInput">
            Type <strong>DELETE</strong> to confirm
          </label>
          <input type="text" id="deleteConfirmInput" name="delete_confirm"
                 class="form-control border-danger" placeholder="DELETE"
                 autocomplete="off">
        </div>
        <div class="col-12 col-md-3">
          <button type="submit" id="deleteAccountBtn"
                  class="btn btn-danger w-100" disabled>
            <i class="bi bi-trash3 me-1"></i>Delete My Account
          </button>
        </div>
      </div>
    </form>
  </div>

  <!-- ═══════════════════════════════════════════════════════
       TAB 5: Billing
       ═══════════════════════════════════════════════════════ -->
  <?php elseif ($tab === 'billing'): ?>
  <div class="card">
    <div class="card-header py-3 px-4">
      <h5 class="mb-0" style="font-family:var(--font-display);font-weight:700">
        <i class="bi bi-receipt me-2 text-primary"></i>Billing &amp; Subscription
      </h5>
    </div>
    <div class="card-body p-4">

      <?php if ($user['plan'] === 'free'): ?>
      <!-- Free plan: show upgrade prompt -->
      <div class="text-center py-3">
        <div style="width:72px;height:72px;border-radius:50%;
                    background:var(--primary-light);color:var(--primary);
                    display:flex;align-items:center;justify-content:center;
                    font-size:2rem;margin:0 auto 1rem">
          <i class="bi bi-stars"></i>
        </div>
        <h4 style="font-family:var(--font-display);font-weight:700">You're on the Free Plan</h4>
        <p class="text-muted mb-4">
          <?= countInvoices((int)$user['id']) ?> / <?= FREE_INVOICE_LIMIT ?> invoices used.
          Upgrade to Pro for unlimited invoices, email sending, shareable links and more.
        </p>
        <div class="d-flex gap-3 justify-content-center flex-wrap">
          <a href="<?= APP_URL ?>/upgrade.php?plan=pro&billing=monthly"
             class="btn btn-primary">
            <i class="bi bi-lightning-fill me-1"></i>Upgrade to Pro — $9/mo
          </a>
          <a href="<?= APP_URL ?>/pricing.php" class="btn btn-outline-primary">
            Compare All Plans
          </a>
        </div>
      </div>

      <?php else: ?>
      <!-- Paid plan: show subscription info -->
      <div class="row g-3 mb-4">
        <div class="col-12 col-md-6">
          <div style="background:var(--primary-light);border-radius:var(--radius-sm);padding:1.25rem">
            <div class="text-muted small fw-semibold text-uppercase mb-1">Current Plan</div>
            <div style="font-family:var(--font-display);font-size:1.35rem;font-weight:800;color:var(--primary)">
              <?= ucfirst($user['plan']) ?> Plan
            </div>
            <span class="badge mt-1" style="background:var(--primary);color:#fff">
              <?= ucfirst($user['subscription_status'] ?? 'active') ?>
            </span>
          </div>
        </div>
        <?php if ($user['subscription_ends_at']): ?>
        <div class="col-12 col-md-6">
          <div style="background:#F8FAFC;border-radius:var(--radius-sm);padding:1.25rem;border:1px solid var(--border)">
            <div class="text-muted small fw-semibold text-uppercase mb-1">
              <?= $user['subscription_status'] === 'cancelled' ? 'Access Until' : 'Renews / Active Until' ?>
            </div>
            <div style="font-family:var(--font-display);font-size:1.15rem;font-weight:700">
              <?= date('M j, Y', strtotime($user['subscription_ends_at'])) ?>
            </div>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <div class="d-flex gap-2 flex-wrap">
        <?php if ($user['plan'] === 'pro'): ?>
        <a href="<?= APP_URL ?>/upgrade.php?plan=business&billing=monthly"
           class="btn btn-primary">
          <i class="bi bi-arrow-up-circle-fill me-1"></i>Upgrade to Business (Rs. 1,999/mo)
        </a>
        <?php endif; ?>
        <a href="<?= APP_URL ?>/pricing.php" class="btn btn-outline-secondary">
          <i class="bi bi-eye me-1"></i>View All Plan Features
        </a>
      </div>

      <hr class="my-4">
      <p class="text-muted small mb-0">
        <i class="bi bi-shield-check me-1 text-success"></i>
        Plan billing & payments processed securely via Stripe.
      </p>
      <?php endif; ?>

    </div>
  </div>
  <?php endif; ?>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
