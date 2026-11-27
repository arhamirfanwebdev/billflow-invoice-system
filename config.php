<?php
/**
 * InvoQuick — config.php
 * Central configuration file.
 *
 * ═══════════════════════════════════════════════════════════
 * SETUP GUIDE
 * ═══════════════════════════════════════════════════════════
 * 1. Create MySQL DB 'invoquick', run sql/schema.sql then sql/schema_v2.sql
 * 2. Fill in DB credentials below
 * 3. Set APP_URL to your domain (no trailing slash)
 *
 * STRIPE SETUP (Card Payments):
 * 4. Register at stripe.com
 *    → Connect Payoneer Virtual US Bank as payout account
 *    → Payoneer gives you free US routing + account number
 * 5. Dashboard → Developers → API keys → copy Secret + Publishable
 * 6. Dashboard → Developers → Webhooks → Add endpoint:
 *    URL: https://yourdomain.com/stripe_webhook.php
 *    Events: checkout.session.completed, payment_intent.payment_failed
 *    Copy signing secret → paste below
 *
 * LEMONSQUEEZY (Your SaaS Subscriptions):
 * 7. Create 4 products at lemonsqueezy.com
 * 8. Settings → Payouts → Connect Payoneer
 * 9. Add webhook: https://yourdomain.com/webhook.php
 *
 * PAYMENT CHAIN (Pakistan):
 *   Client card → Stripe → Payoneer Virtual US Bank
 *   → Payoneer payout → HBL/UBL/MCB/Meezan every 2 weeks
 * ═══════════════════════════════════════════════════════════
 */

declare(strict_types=1);

// ── Hardened Security Headers ─────────────────────────────────
if (!headers_sent() && php_sapi_name() !== 'cli') {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

// ── Session ───────────────────────────────────────────────────
if (!defined('WEBHOOK_MODE') && session_status() === PHP_SESSION_NONE) {
    session_name('invoquick_sess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => false,    // → true on HTTPS
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ── Database (Primary Master) ─────────────────────────────────
define('DB_HOST',    'localhost');
define('DB_NAME',    'invoiceflow');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

// ── Database Replication & Read/Write Splitting (Enterprise Scaling)
// Set DB_REPLICATION_ENABLED to true in clustered/multi-DB setups
define('DB_REPLICATION_ENABLED', false);

// Read-Only Replica Slaves Pool (Round-Robin read queries offloading)
define('DB_REPLICAS', [
    // ['host' => '127.0.0.1:3307', 'name' => 'invoiceflow', 'user' => 'root', 'pass' => ''],
    // ['host' => '127.0.0.1:3308', 'name' => 'invoiceflow', 'user' => 'root', 'pass' => ''],
]);

// ── Global Token Bucket Rate Limiting (Anti-DDoS / API Throttling)
define('RATE_LIMIT_ENABLED',      true);
define('RATE_LIMIT_MAX_TOKENS',   120); // Maximum 120 requests per minute
define('RATE_LIMIT_REFILL_RATE',  2);   // Replenishes 2 tokens per second

// ── App Identity ──────────────────────────────────────────────
define('APP_NAME',    'InvoQuick');
define('APP_TAGLINE', 'Invoice Smarter. Get Paid Faster.');
define('APP_URL',     'http://localhost/invoice');   // ← edit this
define('APP_VERSION', '2.0.0');

// ── Uploads ───────────────────────────────────────────────────
define('UPLOADS_DIR', __DIR__ . '/uploads/');
define('UPLOADS_URL', APP_URL . '/uploads/');

// ── Limits ────────────────────────────────────────────────────
define('FREE_INVOICE_LIMIT', 5);

// ── Mail ──────────────────────────────────────────────────────
define('MAIL_FROM',      'noreply@invoquick.app');
define('MAIL_FROM_NAME', APP_NAME);

// ── Support & Customer Contact ────────────────────────────────
define('SUPPORT_WHATSAPP', '923001234567'); // Edit with your live WhatsApp number (no + or spaces)
define('SUPPORT_EMAIL',    'support@invoquick.app');

// ── Stripe (Card Payments) ────────────────────────────────────
define('STRIPE_SECRET_KEY',      getenv('STRIPE_SECRET_KEY') ?: 'sk_test_YOUR_STRIPE_SECRET_KEY');
define('STRIPE_PUBLISHABLE_KEY', getenv('STRIPE_PUBLISHABLE_KEY') ?: 'pk_test_YOUR_STRIPE_PUBLISHABLE_KEY');
define('STRIPE_WEBHOOK_SECRET',  'whsec_YOUR_STRIPE_WEBHOOK_SECRET');
define('STRIPE_ENABLED',         true); // Stripe is now enabled!

// ── PayFast Pakistan (Cards, Bank Direct Debit, JazzCash, Easypaisa) ──
define('PAYFAST_MERCHANT_ID', 'YOUR_PAYFAST_MERCHANT_ID');
define('PAYFAST_SECURED_KEY', 'YOUR_PAYFAST_SECURED_KEY');
define('PAYFAST_ENABLED',     false); // Set to true when live merchant ID is added

// ── PayPal ────────────────────────────────────────────────────
// Clients can also pay via PayPal.me link (set in user settings)
define('PAYPAL_ME_BASE', 'https://paypal.me/');

// ── LemonSqueezy (SaaS Subscriptions) ────────────────────────
define('LS_API_KEY',        'your_lemonsqueezy_api_key_here');
define('LS_WEBHOOK_SECRET', 'your_ls_webhook_signing_secret_here');

define('LS_PRO_MONTHLY_URL',      'https://invoquick.lemonsqueezy.com/checkout/buy/PRO_MONTHLY_ID');
define('LS_PRO_YEARLY_URL',       'https://invoquick.lemonsqueezy.com/checkout/buy/PRO_YEARLY_ID');
define('LS_BUSINESS_MONTHLY_URL', 'https://invoquick.lemonsqueezy.com/checkout/buy/BIZ_MONTHLY_ID');
define('LS_BUSINESS_YEARLY_URL',  'https://invoquick.lemonsqueezy.com/checkout/buy/BIZ_YEARLY_ID');

// ── CSRF Token ────────────────────────────────────────────────
if (!defined('WEBHOOK_MODE') && empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ── Enterprise Rate Limiter & Security Firewall Auto-Loader ───
if (!defined('WEBHOOK_MODE') && !defined('CLI_TEST_MODE')) {
    require_once __DIR__ . '/includes/db.php';
    require_once __DIR__ . '/includes/rate_limiter.php';
}
