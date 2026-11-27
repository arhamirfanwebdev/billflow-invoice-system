<?php
/**
 * InvoQuick — payment_success.php
 * Stripe redirects client here after successful payment.
 * Verifies the session, marks invoice paid, sends confirmation email.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/stripe.php';

$token     = trim($_GET['token']      ?? '');
$sessionId = trim($_GET['session_id'] ?? '');

if ($token === '' || $sessionId === '') {
    header('Location: ' . APP_URL . '/');
    exit;
}

$db = getDB();

// ── Load invoice ─────────────────────────────────────────────
$stmt = $db->prepare(
    "SELECT i.*, u.name AS owner_name, u.email AS owner_email,
            s.company_name, s.company_email, s.payoneer_email
     FROM invoices i
     JOIN users u ON u.id = i.user_id
     JOIN user_settings s ON s.user_id = i.user_id
     WHERE i.public_token = ?
     LIMIT 1"
);
$stmt->execute([$token]);
$invoice = $stmt->fetch();

if (!$invoice) {
    http_response_code(404);
    die('<h2>Invoice not found.</h2>');
}

$paid = false;
$errorMsg = '';

// ── Verify with Stripe ────────────────────────────────────────
if (STRIPE_ENABLED) {
    $result = stripeGetSession($sessionId);

    if ($result['success']) {
        $session = $result['data'];
        $paymentStatus = $session['payment_status'] ?? '';

        if ($paymentStatus === 'paid') {
            $paid = true;

            // Mark invoice as paid
            if ($invoice['status'] !== 'paid') {
                $paymentIntentId = $session['payment_intent'] ?? null;
                $db->prepare(
                    "UPDATE invoices
                     SET status = 'paid',
                         stripe_session_id = ?,
                         stripe_payment_intent = ?,
                         paid_at = NOW(),
                         updated_at = NOW()
                     WHERE id = ?"
                )->execute([$sessionId, $paymentIntentId, $invoice['id']]);

                // Update payment_requests record
                $db->prepare(
                    "UPDATE payment_requests
                     SET status = 'completed', payment_intent_id = ?, paid_at = NOW()
                     WHERE session_id = ?"
                )->execute([$paymentIntentId, $sessionId]);

                // Record in payments table
                $db->prepare(
                    "INSERT INTO payments (invoice_id, amount, payment_date, method, reference, notes)
                     VALUES (?, ?, NOW(), 'Stripe Card', ?, 'Auto-recorded via Stripe Checkout')"
                )->execute([$invoice['id'], $invoice['total'], $sessionId]);

                // Send confirmation emails
                $client = $db->prepare("SELECT * FROM clients WHERE id = ? LIMIT 1");
                $client->execute([$invoice['client_id']]);
                $clientRow = $client->fetch();
                if ($clientRow) {
                    sendPaymentConfirmationMail($invoice, $clientRow);
                }
            }
        } else {
            $errorMsg = 'Payment not completed. Status: ' . $paymentStatus;
        }
    } else {
        $errorMsg = 'Could not verify payment: ' . ($result['error'] ?? 'Stripe error');
    }
} else {
    // Stripe disabled — just mark paid based on URL visit (demo mode)
    $paid = true;
    if ($invoice['status'] !== 'paid') {
        $db->prepare("UPDATE invoices SET status='paid', paid_at=NOW(), updated_at=NOW() WHERE id=?")
           ->execute([$invoice['id']]);
    }
}

$companyName = $invoice['company_name'] ?: $invoice['owner_name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $paid ? 'Payment Successful' : 'Payment Failed' ?> — <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
  <style>
    body { background: var(--bg); display: flex; align-items: center; justify-content: center; min-height: 100vh; }
    .success-card {
      background: #fff; border-radius: 20px; padding: 3rem 2.5rem;
      text-align: center; max-width: 480px; width: 100%;
      box-shadow: 0 20px 60px rgba(0,0,0,.12);
    }
    .success-icon {
      width: 90px; height: 90px; border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      font-size: 2.5rem; margin: 0 auto 1.5rem;
    }
    .success-icon.ok  { background: #D1FAE5; color: #10B981; }
    .success-icon.err { background: #FEE2E2; color: #EF4444; }
    .amount-display {
      font-family: 'JetBrains Mono', monospace;
      font-size: 2.2rem; font-weight: 800;
      color: var(--primary); margin: .5rem 0 1.5rem;
    }
    @keyframes bounceIn {
      0%  { transform: scale(0.5); opacity: 0; }
      60% { transform: scale(1.1); }
      100%{ transform: scale(1);   opacity: 1; }
    }
    .success-icon.ok { animation: bounceIn .5s ease forwards; }
  </style>
</head>
<body>
<div class="success-card">

  <?php if ($paid): ?>
  <div class="success-icon ok"><i class="bi bi-check-lg"></i></div>

  <h1 style="font-family:'Plus Jakarta Sans',sans-serif;font-size:1.75rem;font-weight:800;margin-bottom:.35rem">
    Payment Successful! 🎉
  </h1>
  <p class="text-muted mb-2">Invoice <?= e($invoice['invoice_number']) ?> has been paid.</p>

  <div class="amount-display"><?= fmtMoney((float)$invoice['total'], $invoice['currency']) ?></div>

  <div style="background:#F8FAFC;border-radius:12px;padding:1.25rem;margin-bottom:1.75rem;text-align:left">
    <table style="width:100%;font-size:.875rem">
      <tr>
        <td class="text-muted py-1">Invoice #</td>
        <td class="fw-semibold text-end"><?= e($invoice['invoice_number']) ?></td>
      </tr>
      <tr>
        <td class="text-muted py-1">Paid To</td>
        <td class="fw-semibold text-end"><?= e($companyName) ?></td>
      </tr>
      <tr>
        <td class="text-muted py-1">Amount</td>
        <td class="fw-semibold text-end"><?= fmtMoney((float)$invoice['total'], $invoice['currency']) ?></td>
      </tr>
      <tr>
        <td class="text-muted py-1">Status</td>
        <td class="text-end"><span class="badge bg-success">PAID</span></td>
      </tr>
      <?php if (!empty($sessionId)): ?>
      <tr>
        <td class="text-muted py-1">Reference</td>
        <td class="fw-semibold text-end" style="font-size:.75rem;font-family:monospace">
          <?= e(substr($sessionId, 0, 24)) ?>…
        </td>
      </tr>
      <?php endif; ?>
    </table>
  </div>

  <a href="<?= APP_URL ?>/invoice_view.php?token=<?= urlencode($token) ?>"
     class="btn btn-primary w-100 mb-2 py-2">
    <i class="bi bi-file-earmark-check-fill me-2"></i>View Invoice Receipt
  </a>
  <a href="<?= APP_URL ?>/" class="btn btn-outline-secondary w-100">
    <i class="bi bi-house-fill me-1"></i>Back to <?= APP_NAME ?>
  </a>

  <p class="text-muted small mt-3 mb-0">
    <i class="bi bi-envelope me-1"></i>
    A payment confirmation has been sent to your email address.
  </p>

  <?php else: ?>
  <div class="success-icon err"><i class="bi bi-x-lg"></i></div>

  <h1 style="font-family:'Plus Jakarta Sans',sans-serif;font-size:1.75rem;font-weight:800;margin-bottom:.35rem">
    Payment Not Completed
  </h1>
  <p class="text-muted mb-3">
    <?= $errorMsg ? e($errorMsg) : 'Your payment could not be processed. Please try again.' ?>
  </p>

  <a href="<?= APP_URL ?>/invoice_view.php?token=<?= urlencode($token) ?>"
     class="btn btn-primary w-100 mb-2">
    <i class="bi bi-arrow-left me-1"></i>Back to Invoice
  </a>
  <?php endif; ?>

</div>
</body>
</html>
