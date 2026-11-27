<?php
/**
 * InvoQuick — upgrade.php
 * Handles Plan Upgrade requests via Stripe Checkout OR Direct Bank Transfer (Habib Metro / Mobile Wallets).
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/stripe.php';

$plan    = strtolower(trim($_GET['plan'] ?? 'pro'));
$billing = strtolower(trim($_GET['billing'] ?? 'monthly'));

if (!in_array($plan, ['pro', 'business'], true)) {
    $plan = 'pro';
}
if (!in_array($billing, ['monthly', 'yearly'], true)) {
    $billing = 'monthly';
}

// Check if user is logged in
$user = getCurrentUser();
if (!$user) {
    $_SESSION['upgrade_intent'] = ['plan' => $plan, 'billing' => $billing];
    flash('info', 'Please sign in or create an account to upgrade to ' . ucfirst($plan) . '.');
    header('Location: ' . APP_URL . '/register.php?plan=' . urlencode($plan) . '&billing=' . urlencode($billing));
    exit;
}

$db = getDB();

// Handle instant test activation if requested
if (isset($_POST['instant_test_upgrade'])) {
    checkCsrf();
    $db->prepare("UPDATE users SET plan = ?, subscription_status = 'active' WHERE id = ?")
       ->execute([$plan, $user['id']]);
    flash('success', "🎉 Your account has been upgraded to InvoQuick " . ucfirst($plan) . "!");
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

// Handle Manual Bank Proof Submission
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['submit_membership_proof'])) {
    checkCsrf();
    $method = trim($_POST['payment_method'] ?? 'Habib Metro Bank');
    $ref    = trim($_POST['payment_ref'] ?? '');
    $amount = (float)($_POST['amount'] ?? 150);
    $notes  = trim($_POST['payment_notes'] ?? '');

    if ($ref === '') {
        flash('danger', 'Please provide your Transaction Reference / Trx ID.');
    } else {
        $receiptPath = null;
        if (!empty($_FILES['receipt']['name'])) {
            $up = secureUploadFile(
                file: $_FILES['receipt'],
                type: 'document',
                subDir: 'receipts',
                filenamePrefix: 'membership_' . (int)$user['id'],
                maxBytes: 5 * 1024 * 1024
            );
            if ($up['success']) {
                $receiptPath = $up['path'];
            } else {
                flash('danger', $up['error']);
                header('Location: ' . APP_URL . '/upgrade.php?plan=' . $plan);
                exit;
            }
        }

        $db->prepare(
            "INSERT INTO membership_requests (user_id, plan, billing, amount, currency, payment_method, payment_ref, receipt_path, notes, status, created_at)
             VALUES (?, ?, ?, ?, 'PKR', ?, ?, ?, ?, 'pending', NOW())"
        )->execute([$user['id'], $plan, $billing, $amount, $method, $ref, $receiptPath, $notes]);

        flash('success', '✅ Payment proof submitted for ' . ucfirst($plan) . ' plan! Reference: ' . $ref . '. We will verify and activate your membership shortly.');
        header('Location: ' . APP_URL . '/dashboard.php');
        exit;
    }
}

// Handle Online Stripe Checkout Redirect
if (isset($_GET['action']) && $_GET['action'] === 'stripe') {
    if (!STRIPE_ENABLED) {
        flash('danger', 'Online card checkout is being configured.');
        header('Location: ' . APP_URL . '/upgrade.php?plan=' . $plan);
        exit;
    }

    $successUrl = APP_URL . '/upgrade_success.php?session_id={CHECKOUT_SESSION_ID}';
    $cancelUrl  = APP_URL . '/upgrade.php?plan=' . $plan . '&msg=cancelled';

    $result = stripeCreatePlanCheckoutSession(
        (int)$user['id'],
        (string)$user['email'],
        $plan,
        $billing,
        $successUrl,
        $cancelUrl
    );

    if ($result['success'] && !empty($result['data']['url'])) {
        header('Location: ' . $result['data']['url']);
        exit;
    } else {
        flash('danger', 'Stripe checkout could not be created: ' . ($result['error'] ?? 'Unknown error'));
    }
}

$planPricePKR = ($plan === 'pro') ? 999 : 1999;
$planPriceUSD = ($plan === 'pro') ? 6 : 12;

$pageTitle = 'Upgrade to ' . ucfirst($plan) . ' — ' . APP_NAME;
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-5" style="max-width:850px">
  <?php showFlash(); ?>

  <div class="text-center mb-4">
    <div class="badge bg-primary px-3 py-2 text-uppercase mb-2" style="letter-spacing:1px;font-size:.75rem">
      InvoQuick Membership
    </div>
    <h2 class="fw-bold" style="font-family:var(--font-display)">
      Upgrade to InvoQuick <?= ucfirst($plan) ?>
    </h2>
    <p class="text-muted">
      All payments (Card &amp; Bank Transfer) settle directly into our Pakistani Bank Account (Habib Metro Bank).
    </p>
  </div>

  <div class="card shadow-sm border-0 mb-4" style="border-radius:var(--radius)">
    <div class="card-body p-4 p-md-5">

      <!-- Plan summary box -->
      <div class="p-3 mb-4 rounded-3 d-flex justify-content-between align-items-center flex-wrap gap-2"
           style="background:linear-gradient(135deg, #EEF2FF, #F8FAFC);border:1px solid #C7D2FE">
        <div>
          <h5 class="fw-bold mb-1 text-primary">InvoQuick <?= ucfirst($plan) ?> Plan</h5>
          <div class="small text-muted">
            Unlimited Invoices &bull; Custom Branding &bull; WhatsApp 1-Click Sharing &bull; Card &amp; Bank Payments
          </div>
        </div>
        <div class="text-end">
          <div class="fs-3 fw-bold text-dark">Rs. <?= number_format($planPricePKR) ?> <span class="fs-6 text-muted">/mo</span></div>
          <div class="small text-muted">or $<?= $planPriceUSD ?> USD via Card</div>
        </div>
      </div>

      <!-- Payment Tabs -->
      <ul class="nav nav-pills nav-fill mb-4 p-1 rounded-3" style="background:#F1F5F9" id="upgradeTabs" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active fw-bold py-2" id="card-upgrade-tab" data-bs-toggle="pill" data-bs-target="#tab-card-upgrade" type="button" role="tab">
            <i class="bi bi-credit-card-2-front-fill me-1"></i>Pay with Card (International / Stripe)
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link fw-bold py-2" id="bank-upgrade-tab" data-bs-toggle="pill" data-bs-target="#tab-bank-upgrade" type="button" role="tab">
            <i class="bi bi-bank2 me-1"></i>Direct Habib Metro Bank &amp; Wallets
          </button>
        </li>
      </ul>

      <div class="tab-content" id="upgradeTabsContent">

        <!-- Tab 1: Stripe Card -->
        <div class="tab-pane fade show active" id="tab-card-upgrade" role="tabpanel">
          <div class="p-4 rounded-3 text-center" style="background:#FAFAFC;border:1px solid #E2E8F0">
            <i class="bi bi-shield-check text-primary fs-1 mb-2"></i>
            <h5 class="fw-bold">Secure Card Checkout</h5>
            <p class="text-muted small mb-4" style="max-width:500px;margin:0 auto">
              Pay using Visa, MasterCard, American Express, Apple Pay, or Google Pay from Pakistan or anywhere in the world.
            </p>

            <div class="d-flex justify-content-center flex-wrap gap-2 mb-3">
              <a href="<?= APP_URL ?>/upgrade.php?plan=<?= e($plan) ?>&billing=<?= e($billing) ?>&action=stripe&wallet=apple_pay"
                 class="btn btn-dark btn-lg px-4 py-2 fw-bold shadow-sm d-inline-flex align-items-center">
                <i class="bi bi-apple fs-5 me-2"></i>Pay with Apple Pay
              </a>
              <a href="<?= APP_URL ?>/upgrade.php?plan=<?= e($plan) ?>&billing=<?= e($billing) ?>&action=stripe"
                 class="btn btn-primary btn-lg px-4 py-2 fw-bold shadow-sm d-inline-flex align-items-center">
                <i class="bi bi-credit-card-fill me-2"></i>Pay Rs. <?= number_format($planPricePKR) ?> via Card
              </a>
            </div>

            <div class="mt-3 text-muted" style="font-size:.78rem">
              <i class="bi bi-lock-fill text-success me-1"></i>256-Bit SSL Encrypted &bull; Direct Settlement to Habib Metro Bank
            </div>
          </div>
        </div>

        <!-- Tab 2: Direct Habib Metro Bank & Wallets -->
        <div class="tab-pane fade" id="tab-bank-upgrade" role="tabpanel">
          <div class="p-4 rounded-3 mb-3" style="background:#F8FAFC;border:1px solid #E2E8F0">
            <h6 class="fw-bold mb-3"><i class="bi bi-building me-2 text-primary"></i>Habib Metropolitan Bank Details</h6>
            
            <div class="row g-2 mb-3" style="font-size:.88rem">
              <div class="col-12 col-sm-6">
                <span class="text-muted">Bank Name:</span>
                <strong class="d-block">Habib Metropolitan Bank (Habib Metro)</strong>
              </div>
              <div class="col-12 col-sm-6">
                <span class="text-muted">Account Title:</span>
                <strong class="d-block">Syed Muhammad Arham Irfan</strong>
              </div>
              <div class="col-12 col-sm-6">
                <span class="text-muted">Account Number:</span>
                <strong class="d-block text-primary">29306714587799</strong>
              </div>
              <div class="col-12 col-sm-6">
                <span class="text-muted">IBAN Number:</span>
                <strong class="d-block font-monospace">PK63MPBL9964627140587799</strong>
              </div>
            </div>

            <div class="border-top pt-3">
              <h6 class="fw-bold mb-2 small text-uppercase" style="letter-spacing:.5px">Submit Proof of Payment:</h6>
              <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="submit_membership_proof" value="1">
                <input type="hidden" name="amount" value="<?= $planPricePKR ?>">

                <div class="row g-2 mb-3">
                  <div class="col-12 col-md-6">
                    <label class="form-label small fw-bold">Payment Method</label>
                    <select name="payment_method" class="form-select form-select-sm">
                      <option value="Habib Metropolitan Bank">Habib Metropolitan Bank</option>
                      <option value="Other Pakistani Bank">Other Pakistani Bank</option>
                      <option value="JazzCash">JazzCash</option>
                      <option value="Easypaisa">Easypaisa</option>
                      <option value="Payoneer">Payoneer</option>
                    </select>
                  </div>
                  <div class="col-12 col-md-6">
                    <label class="form-label small fw-bold">Transaction Reference / Trx ID <span class="text-danger">*</span></label>
                    <input type="text" name="payment_ref" class="form-control form-control-sm" placeholder="e.g. 0987654321" required>
                  </div>
                  <div class="col-12 col-md-6">
                    <label class="form-label small fw-bold">Receipt Screenshot</label>
                    <input type="file" name="receipt" class="form-control form-control-sm" accept="image/*,.pdf">
                  </div>
                  <div class="col-12 col-md-6">
                    <label class="form-label small fw-bold">Sender Name / Note</label>
                    <input type="text" name="payment_notes" class="form-control form-control-sm" placeholder="Your name or bank branch">
                  </div>
                </div>

                <button type="submit" class="btn btn-success fw-bold btn-sm">
                  <i class="bi bi-check-circle-fill me-1"></i>Submit Membership Payment Proof
                </button>
              </form>
            </div>
          </div>
        </div>

      </div>

    </div>
  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
