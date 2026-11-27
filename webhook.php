<?php
/**
 * InvoQuick — webhook.php
 * LemonSqueezy webhook handler.
 * Handles: subscription_created, subscription_updated,
 *          subscription_cancelled, subscription_expired, order_created
 *
 * NO session_start — this is a server-to-server endpoint.
 */

declare(strict_types=1);

// Load config (defines DB constants + LS_WEBHOOK_SECRET)
// We must NOT call session_start here, so we load config with a guard.
define('WEBHOOK_MODE', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';

// ── Read raw body ────────────────────────────────────────────
$payload = file_get_contents('php://input');

if (empty($payload)) {
    http_response_code(400);
    echo 'Bad Request: empty payload';
    exit;
}

// ── Verify signature ─────────────────────────────────────────
$signature = $_SERVER['HTTP_X_SIGNATURE'] ?? '';

if (empty($signature)) {
    http_response_code(401);
    echo 'Unauthorized: missing signature';
    exit;
}

$expected = hash_hmac('sha256', $payload, LS_WEBHOOK_SECRET);

if (!hash_equals($expected, $signature)) {
    http_response_code(401);
    echo 'Unauthorized: invalid signature';
    exit;
}

// ── Decode ───────────────────────────────────────────────────
$data = json_decode($payload, true);

if (!is_array($data)) {
    http_response_code(400);
    echo 'Bad Request: invalid JSON';
    exit;
}

// ── Process event ─────────────────────────────────────────────
try {
    $db    = getDB();
    $event = $data['meta']['event_name'] ?? '';

    switch ($event) {

        /* ── New subscription ──────────────────────────────── */
        case 'subscription_created':
        case 'subscription_updated': {
            $attrs    = $data['data']['attributes'] ?? [];
            $email    = $attrs['user_email']   ?? '';
            $status   = $attrs['status']        ?? 'active';
            $subId    = (string)($data['data']['id'] ?? '');
            $custId   = (string)($attrs['customer_id'] ?? '');
            $endsAt   = $attrs['renews_at']     ?? null;
            $variant  = $attrs['variant_name']  ?? '';

            // Determine plan from variant name
            $plan = str_contains(strtolower($variant), 'business') ? 'business' : 'pro';

            // Normalise renewal timestamp
            $endsAtFormatted = null;
            if ($endsAt) {
                $ts = strtotime($endsAt);
                if ($ts) {
                    $endsAtFormatted = date('Y-m-d H:i:s', $ts);
                }
            }

            if ($email) {
                $db->prepare(
                    "UPDATE users
                     SET plan                = ?,
                         subscription_status = 'active',
                         ls_subscription_id  = ?,
                         ls_customer_id      = ?,
                         subscription_ends_at = ?,
                         updated_at          = NOW()
                     WHERE email = ?"
                )->execute([$plan, $subId, $custId, $endsAtFormatted, $email]);
            }
            break;
        }

        /* ── Subscription cancelled ────────────────────────── */
        case 'subscription_cancelled': {
            $attrs = $data['data']['attributes'] ?? [];
            $subId = (string)($data['data']['id'] ?? '');
            $endsAt = $attrs['ends_at'] ?? null;

            $endsAtFormatted = null;
            if ($endsAt) {
                $ts = strtotime($endsAt);
                if ($ts) {
                    $endsAtFormatted = date('Y-m-d H:i:s', $ts);
                }
            }

            if ($subId) {
                $db->prepare(
                    "UPDATE users
                     SET subscription_status = 'cancelled',
                         subscription_ends_at = COALESCE(?, subscription_ends_at),
                         updated_at = NOW()
                     WHERE ls_subscription_id = ?"
                )->execute([$endsAtFormatted, $subId]);
            }
            break;
        }

        /* ── Subscription expired (downgrade to free) ──────── */
        case 'subscription_expired': {
            $subId = (string)($data['data']['id'] ?? '');

            if ($subId) {
                $db->prepare(
                    "UPDATE users
                     SET plan                = 'free',
                         subscription_status = 'inactive',
                         ls_subscription_id  = NULL,
                         ls_customer_id      = NULL,
                         subscription_ends_at = NULL,
                         updated_at          = NOW()
                     WHERE ls_subscription_id = ?"
                )->execute([$subId]);
            }
            break;
        }

        /* ── One-time order created ────────────────────────── */
        case 'order_created': {
            // Log for future use — one-time orders don't affect plan status
            $orderId = $data['data']['id'] ?? '';
            $email   = $data['data']['attributes']['user_email'] ?? '';
            error_log("InvoQuick webhook: order_created #{$orderId} for {$email}");
            break;
        }

        default: {
            // Unknown event — log and ignore
            error_log("InvoQuick webhook: unhandled event '{$event}'");
            break;
        }
    }

} catch (\Throwable $e) {
    error_log('InvoQuick webhook exception: ' . $e->getMessage() . ' | Trace: ' . $e->getTraceAsString());
    http_response_code(500);
    echo 'Internal Server Error';
    exit;
}

http_response_code(200);
echo 'OK';
