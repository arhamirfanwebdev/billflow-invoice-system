<?php
/**
 * InvoQuick — upgrade_success.php
 * Handles return from Stripe Checkout after plan upgrade payment.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/stripe.php';

$sessionId = trim($_GET['session_id'] ?? '');

if ($sessionId === '') {
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

$db = getDB();
$upgraded = false;
$planName = 'Pro';
$errorMsg = '';

// Retrieve session from Stripe
$result = stripeGetSession($sessionId);

if ($result['success']) {
    $session       = $result['data'];
    $paymentStatus = $session['payment_status'] ?? '';
    $metadata      = $session['metadata'] ?? [];
    $type          = $metadata['type'] ?? '';
    $userId        = (int)($metadata['user_id'] ?? 0);
    $plan          = strtolower($metadata['plan'] ?? 'pro');
    $billing       = strtolower($metadata['billing'] ?? 'monthly');

    if ($paymentStatus === 'paid' && $userId > 0) {
        $upgraded = true;
        $planName = ucfirst($plan);

        // Calculate subscription expiry (1 month or 1 year)
        $duration = $billing === 'yearly' ? '+1 year' : '+1 month';
        $endsAt   = date('Y-m-d H:i:s', strtotime($duration));

        // Update user plan in DB
        $db->prepare(
            "UPDATE users
             SET plan = ?,
                 subscription_status = 'active',
                 subscription_ends_at = ?,
                 updated_at = NOW()
             WHERE id = ?"
        )->execute([$plan, $endsAt, $userId]);

        // If current session belongs to this user, refresh
        if (!empty($_SESSION['user_id']) && (int)$_SESSION['user_id'] === $userId) {
            flash('success', '🎉 Welcome to InvoQuick ' . $planName . '! Your account has been upgraded successfully.');
        }

        // Log activity
        logActivity($userId, 'subscription', null, 'plan_upgraded', 'Upgraded to ' . $planName . ' (' . $billing . ')');
    } else {
        $errorMsg = 'Payment was not marked as paid. Status: ' . $paymentStatus;
    }
} else {
    $errorMsg = 'Could not verify payment session: ' . ($result['error'] ?? 'Unknown error');
}

$pageTitle = $upgraded ? 'Upgrade Successful!' : 'Upgrade Status';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-5" style="max-width:600px">
  <div class="card text-center p-4 p-md-5 shadow-sm" style="border-radius:var(--radius)">

    <?php if ($upgraded): ?>
    <div style="width:80px;height:80px;border-radius:50%;background:#D1FAE5;color:#10B981;display:flex;align-items:center;justify-content:center;font-size:2.5rem;margin:0 auto 1.5rem">
      <i class="bi bi-patch-check-fill"></i>
    </div>

    <h1 style="font-family:var(--font-display);font-size:1.75rem;font-weight:800;margin-bottom:.5rem">
      You're now on InvoQuick <?= e($planName) ?>! 🎉
    </h1>
    <p class="text-muted mb-4">
      Your payment was processed successfully via Stripe. All premium features including unlimited invoices, custom branding, and client card payments are now active on your account.
    </p>

    <div class="d-flex gap-2 justify-content-center flex-wrap">
      <a href="<?= APP_URL ?>/invoice_form.php" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1"></i>Create New Invoice
      </a>
      <a href="<?= APP_URL ?>/dashboard.php" class="btn btn-outline-secondary">
        <i class="bi bi-grid-1x2-fill me-1"></i>Go to Dashboard
      </a>
    </div>

    <?php else: ?>
    <div style="width:80px;height:80px;border-radius:50%;background:#FEE2E2;color:#EF4444;display:flex;align-items:center;justify-content:center;font-size:2.5rem;margin:0 auto 1.5rem">
      <i class="bi bi-exclamation-triangle-fill"></i>
    </div>

    <h2 style="font-family:var(--font-display);font-size:1.5rem;font-weight:800;margin-bottom:.5rem">
      Upgrade Verification Notice
    </h2>
    <p class="text-muted mb-4">
      <?= $errorMsg ? e($errorMsg) : 'We could not confirm the completion of your upgrade.' ?>
    </p>

    <div class="d-flex gap-2 justify-content-center">
      <a href="<?= APP_URL ?>/pricing.php" class="btn btn-primary">
        <i class="bi bi-arrow-left me-1"></i>Back to Plans
      </a>
    </div>
    <?php endif; ?>

  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
