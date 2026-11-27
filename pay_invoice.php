<?php
/**
 * InvoQuick — pay_invoice.php
 * Creates a Stripe Checkout session and redirects the client.
 * Accessible publicly via invoice public token.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/stripe.php';

$token = trim($_GET['token'] ?? '');

if ($token === '') {
    header('Location: ' . APP_URL . '/');
    exit;
}

$db = getDB();

// ── Fetch invoice ────────────────────────────────────────────
$stmt = $db->prepare(
    "SELECT i.*,
            s.company_name, s.company_email
     FROM invoices i
     JOIN user_settings s ON s.user_id = i.user_id
     WHERE i.public_token = ?
     LIMIT 1"
);
$stmt->execute([$token]);
$invoice = $stmt->fetch();

if (!$invoice) {
    http_response_code(404);
    die('<h2>Invoice not found.</h2><p>This payment link is invalid or has expired.</p>');
}

// Already paid?
if ($invoice['status'] === 'paid') {
    header('Location: ' . APP_URL . '/invoice_view.php?token=' . urlencode($token) . '&msg=already_paid');
    exit;
}

// Stripe enabled?
if (!STRIPE_ENABLED) {
    header('Location: ' . APP_URL . '/invoice_view.php?token=' . urlencode($token) . '&msg=stripe_disabled');
    exit;
}

// ── Fetch client ─────────────────────────────────────────────
$cStmt = $db->prepare("SELECT * FROM clients WHERE id = ? LIMIT 1");
$cStmt->execute([$invoice['client_id']]);
$client = $cStmt->fetch() ?: [];

// ── Create Stripe Checkout Session ───────────────────────────
$successUrl = APP_URL . '/payment_success.php?token=' . urlencode($token) . '&session_id={CHECKOUT_SESSION_ID}';
$cancelUrl  = APP_URL . '/invoice_view.php?token='    . urlencode($token) . '&msg=payment_cancelled';

$result = stripeCreateCheckoutSession($invoice, $client, $successUrl, $cancelUrl);

if ($result['success'] && !empty($result['data']['url'])) {
    $sessionId = $result['data']['id'];

    // Save session ID to invoice
    $db->prepare("UPDATE invoices SET stripe_session_id = ?, updated_at = NOW() WHERE id = ?")
       ->execute([$sessionId, $invoice['id']]);

    // Log payment request
    $db->prepare(
        "INSERT INTO payment_requests (invoice_id, provider, session_id, amount, currency, status)
         VALUES (?, 'stripe', ?, ?, ?, 'pending')"
    )->execute([$invoice['id'], $sessionId, $invoice['total'], $invoice['currency']]);

    // Redirect to Stripe-hosted checkout page
    header('Location: ' . $result['data']['url']);
    exit;

} else {
    // Stripe error — go back with error message
    error_log('InvoQuick Stripe error for invoice ' . $invoice['id'] . ': ' . ($result['error'] ?? 'unknown'));
    header('Location: ' . APP_URL . '/invoice_view.php?token=' . urlencode($token) . '&msg=stripe_error');
    exit;
}
