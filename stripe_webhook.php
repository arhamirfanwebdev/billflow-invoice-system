<?php
/**
 * InvoQuick — stripe_webhook.php
 * Stripe sends events here automatically.
 * Auto-marks invoices as paid when Stripe confirms payment.
 * NO session_start.
 */

declare(strict_types=1);
define('WEBHOOK_MODE', true);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/stripe.php';

// ── Read raw payload ─────────────────────────────────────────
$payload   = file_get_contents('php://input');
$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

if (empty($payload) || empty($sigHeader)) {
    http_response_code(400);
    echo 'Bad Request';
    exit;
}

// ── Verify & parse ───────────────────────────────────────────
try {
    $event = stripeVerifyWebhook($payload, $sigHeader);
} catch (\RuntimeException $e) {
    error_log('InvoQuick Stripe webhook verify failed: ' . $e->getMessage());
    http_response_code(401);
    echo 'Unauthorized: ' . $e->getMessage();
    exit;
}

$eventType = $event['type']             ?? '';
$object    = $event['data']['object']   ?? [];
$db        = getDB();

try {
    switch ($eventType) {

        // ── Checkout completed (most important) ─────────────
        case 'checkout.session.completed': {
            $sessionId     = $object['id']              ?? '';
            $paymentStatus = $object['payment_status']  ?? '';
            $paymentIntent = $object['payment_intent']  ?? '';
            $type          = $metadata['type']          ?? '';
            $invoiceToken  = $metadata['invoice_token'] ?? '';
            $invoiceId     = (int)($metadata['invoice_id'] ?? 0);
            $amountTotal   = (float)(($object['amount_total'] ?? 0) / 100);
            $currency      = strtoupper($object['currency'] ?? 'USD');

            if ($paymentStatus !== 'paid') {
                break;
            }

            // ── Handle Plan Upgrade ─────────────────────────
            if ($type === 'plan_upgrade') {
                $userId  = (int)($metadata['user_id'] ?? 0);
                $plan    = strtolower($metadata['plan'] ?? 'pro');
                $billing = strtolower($metadata['billing'] ?? 'monthly');
                $endsAt  = date('Y-m-d H:i:s', strtotime($billing === 'yearly' ? '+1 year' : '+1 month'));

                if ($userId > 0) {
                    $db->prepare(
                        "UPDATE users
                         SET plan = ?,
                             subscription_status = 'active',
                             subscription_ends_at = ?,
                             updated_at = NOW()
                         WHERE id = ?"
                    )->execute([$plan, $endsAt, $userId]);
                    logActivity($userId, 'subscription', null, 'plan_upgraded_webhook', 'Upgraded to ' . ucfirst($plan) . ' via webhook');
                    error_log("InvoQuick: User #$userId upgraded to $plan via Stripe webhook");
                }
                break;
            }

            if (!$invoiceToken) {
                break;
            }

            // Load invoice
            $invStmt = $db->prepare(
                "SELECT i.*, u.name AS owner_name, u.email AS owner_email,
                        s.company_name, s.company_email
                 FROM invoices i
                 JOIN users u ON u.id = i.user_id
                 JOIN user_settings s ON s.user_id = i.user_id
                 WHERE i.public_token = ? LIMIT 1"
            );
            $invStmt->execute([$invoiceToken]);
            $invoice = $invStmt->fetch();

            if (!$invoice || $invoice['status'] === 'paid') {
                break;
            }

            // Mark as paid
            $db->prepare(
                "UPDATE invoices
                 SET status = 'paid',
                     stripe_session_id = ?,
                     stripe_payment_intent = ?,
                     paid_at = NOW(),
                     updated_at = NOW()
                 WHERE id = ?"
            )->execute([$sessionId, $paymentIntent, $invoice['id']]);

            // Update payment_requests
            $db->prepare(
                "UPDATE payment_requests
                 SET status = 'completed',
                     payment_intent_id = ?,
                     paid_at = NOW()
                 WHERE session_id = ?"
            )->execute([$paymentIntent, $sessionId]);

            // Insert into payments
            $db->prepare(
                "INSERT INTO payments (invoice_id, amount, payment_date, method, reference, notes)
                 VALUES (?, ?, NOW(), 'Stripe Card (Auto)', ?, 'Auto-recorded via Stripe webhook')"
            )->execute([$invoice['id'], $amountTotal, $sessionId]);

            // Send confirmation to client
            $cStmt = $db->prepare("SELECT * FROM clients WHERE id = ? LIMIT 1");
            $cStmt->execute([$invoice['client_id']]);
            $client = $cStmt->fetch();
            if ($client) {
                sendPaymentConfirmationMail($invoice, $client);
            }

            error_log("InvoQuick: Invoice #{$invoice['invoice_number']} marked PAID via Stripe webhook. Session: $sessionId");
            break;
        }

        // ── Payment intent succeeded (backup event) ─────────
        case 'payment_intent.succeeded': {
            $paymentIntentId = $object['id']      ?? '';
            $metadata        = $object['metadata'] ?? [];
            $invoiceToken    = $metadata['invoice_token'] ?? '';

            if (!$invoiceToken) break;

            $db->prepare(
                "UPDATE invoices
                 SET status = 'paid', stripe_payment_intent = ?, paid_at = NOW(), updated_at = NOW()
                 WHERE public_token = ? AND status != 'paid'"
            )->execute([$paymentIntentId, $invoiceToken]);

            break;
        }

        // ── Payment failed ───────────────────────────────────
        case 'payment_intent.payment_failed': {
            $sessionId    = $object['id'] ?? '';
            $failureMsg   = $object['last_payment_error']['message'] ?? 'Unknown reason';

            // Update payment_requests to failed
            $db->prepare(
                "UPDATE payment_requests SET status = 'failed' WHERE session_id = ?"
            )->execute([$sessionId]);

            error_log("InvoQuick: Stripe payment failed. Session: $sessionId. Reason: $failureMsg");
            break;
        }

        // ── Checkout expired ─────────────────────────────────
        case 'checkout.session.expired': {
            $sessionId = $object['id'] ?? '';
            $db->prepare(
                "UPDATE payment_requests SET status = 'cancelled' WHERE session_id = ?"
            )->execute([$sessionId]);
            break;
        }

        default:
            error_log("InvoQuick Stripe webhook: unhandled event type '{$eventType}'");
            break;
    }

} catch (\Throwable $e) {
    error_log('InvoQuick Stripe webhook exception: ' . $e->getMessage());
    http_response_code(500);
    echo 'Internal Server Error';
    exit;
}

http_response_code(200);
echo 'OK';
