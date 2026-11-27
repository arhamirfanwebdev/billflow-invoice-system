<?php
/**
 * InvoQuick — includes/stripe.php
 * Pure PHP Stripe API wrapper — NO Composer, NO libraries.
 * Uses PHP cURL directly against Stripe REST API v1.
 */

declare(strict_types=1);

// ── Core HTTP Helper ─────────────────────────────────────────

/**
 * Make an authenticated request to the Stripe API.
 */
function stripeRequest(string $method, string $endpoint, array $data = []): array
{
    if (!defined('STRIPE_SECRET_KEY') || STRIPE_SECRET_KEY === 'sk_test_YOUR_STRIPE_SECRET_KEY') {
        return ['success' => false, 'error' => 'Stripe is not configured. Add your API keys to config.php.', 'data' => null];
    }

    $url = 'https://api.stripe.com/v1/' . ltrim($endpoint, '/');

    $ch = curl_init();
    $headers = [
        'Authorization: Bearer ' . STRIPE_SECRET_KEY,
        'Stripe-Version: 2023-10-16',
    ];

    if (strtoupper($method) === 'POST') {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        curl_setopt($ch, CURLOPT_POST, true);
        // Flatten nested arrays for Stripe's form encoding
        curl_setopt($ch, CURLOPT_POSTFIELDS, stripeEncodeData($data));
    } elseif (strtoupper($method) === 'GET' && !empty($data)) {
        $url .= '?' . http_build_query($data);
    }

    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_USERAGENT      => 'InvoQuick/2.0 PHP/' . PHP_VERSION,
    ]);

    $body    = curl_exec($ch);
    $code    = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        error_log('Stripe cURL error: ' . $curlErr);
        return ['success' => false, 'error' => 'Network error connecting to Stripe.', 'data' => null, 'code' => 0];
    }

    $decoded = json_decode($body, true);
    $success = $code >= 200 && $code < 300;

    return [
        'success' => $success,
        'code'    => $code,
        'data'    => $decoded,
        'error'   => !$success ? ($decoded['error']['message'] ?? 'Stripe error ' . $code) : null,
    ];
}

/**
 * Flatten nested PHP array into Stripe's bracket notation.
 * e.g. ['line_items' => [['price_data' => [...]]]] → 'line_items[0][price_data][...]'
 */
function stripeEncodeData(array $data, string $prefix = ''): string
{
    $parts = [];
    foreach ($data as $key => $value) {
        $fullKey = $prefix !== '' ? $prefix . '[' . $key . ']' : (string)$key;
        if (is_array($value)) {
            $parts[] = stripeEncodeData($value, $fullKey);
        } else {
            $parts[] = urlencode($fullKey) . '=' . urlencode((string)$value);
        }
    }
    return implode('&', $parts);
}

// ── Checkout Session ─────────────────────────────────────────

/**
 * Create a Stripe Checkout Session for an invoice.
 * Supports: card, Apple Pay, Google Pay (all via "card" type).
 */
function stripeCreateCheckoutSession(array $invoice, array $client, string $successUrl, string $cancelUrl): array
{
    // Convert total to smallest currency unit (cents for USD/GBP/EUR, etc.)
    $zeroDecimalCurrencies = ['JPY', 'KRW', 'MGA', 'PYG', 'VND', 'XOF'];
    $currency = strtolower($invoice['currency']);
    $unitAmount = in_array(strtoupper($invoice['currency']), $zeroDecimalCurrencies)
        ? (int)$invoice['total']
        : (int)round((float)$invoice['total'] * 100);

    $data = [
        'mode'                 => 'payment',
        'payment_method_types' => ['card'],
        'managed_payments'     => ['enabled' => 'false'],
        'success_url'          => $successUrl,
        'cancel_url'           => $cancelUrl,
        'line_items'           => [
            [
                'price_data' => [
                    'currency'     => $currency,
                    'unit_amount'  => $unitAmount,
                    'product_data' => [
                        'name'        => 'Invoice ' . ($invoice['invoice_number'] ?? ''),
                        'description' => 'Payment for services — ' . ($invoice['company_name'] ?? APP_NAME),
                    ],
                ],
                'quantity' => 1,
            ]
        ],
        'metadata' => [
            'invoice_id'    => (string)($invoice['id'] ?? ''),
            'invoice_token' => $invoice['public_token'] ?? '',
            'invoice_num'   => $invoice['invoice_number'] ?? '',
        ],
        'payment_intent_data' => [
            'metadata' => [
                'invoice_id'    => (string)($invoice['id'] ?? ''),
                'invoice_token' => $invoice['public_token'] ?? '',
            ],
        ],
    ];

    // Pre-fill customer email
    if (!empty($client['email'])) {
        $data['customer_email'] = $client['email'];
    }

    // Add billing address collection
    $data['billing_address_collection'] = 'auto';

    // Automatic tax (if Stripe Tax is enabled on your account)
    // $data['automatic_tax']['enabled'] = 'true';

    return stripeRequest('POST', 'checkout/sessions', $data);
}

/**
 * Create a Stripe Checkout Session for a plan upgrade (Pro / Business).
 */
function stripeCreatePlanCheckoutSession(int $userId, string $userEmail, string $plan, string $billing, string $successUrl, string $cancelUrl): array
{
    $plan = strtolower($plan) === 'business' ? 'business' : 'pro';
    $billing = strtolower($billing) === 'yearly' ? 'yearly' : 'monthly';

    $prices = [
        'pro' => [
            'monthly' => ['amount' => 149900, 'currency' => 'pkr', 'name' => 'InvoQuick Pro Monthly', 'desc' => 'Unlimited invoices, custom logo, email invoices, shareable links, and analytics.'],
            'yearly'  => ['amount' => 1250000, 'currency' => 'pkr', 'name' => 'InvoQuick Pro Yearly',  'desc' => '1 Year of InvoQuick Pro — unlimited invoices & pro features.'],
        ],
        'business' => [
            'monthly' => ['amount' => 299900, 'currency' => 'pkr', 'name' => 'InvoQuick Business Monthly', 'desc' => 'All Pro features + priority support, bulk export, and advanced reporting.'],
            'yearly'  => ['amount' => 2500000, 'currency' => 'pkr', 'name' => 'InvoQuick Business Yearly',  'desc' => '1 Year of InvoQuick Business — priority support & premium features.'],
        ],
    ];

    $item = $prices[$plan][$billing];

    $data = [
        'mode'                 => 'payment',
        'payment_method_types' => ['card'],
        'managed_payments'     => ['enabled' => 'false'],
        'success_url'          => $successUrl,
        'cancel_url'           => $cancelUrl,
        'customer_email'       => $userEmail,
        'line_items'           => [
            [
                'price_data' => [
                    'currency'     => $item['currency'],
                    'unit_amount'  => $item['amount'],
                    'product_data' => [
                        'name'        => $item['name'],
                        'description' => $item['desc'],
                    ],
                ],
                'quantity' => 1,
            ]
        ],
        'metadata' => [
            'type'       => 'plan_upgrade',
            'user_id'    => (string)$userId,
            'plan'       => $plan,
            'billing'    => $billing,
        ],
        'payment_intent_data' => [
            'metadata' => [
                'type'    => 'plan_upgrade',
                'user_id' => (string)$userId,
                'plan'    => $plan,
                'billing' => $billing,
            ],
        ],
    ];

    return stripeRequest('POST', 'checkout/sessions', $data);
}

/**
 * Retrieve a Checkout Session by ID.
 */
function stripeGetSession(string $sessionId): array
{
    return stripeRequest('GET', 'checkout/sessions/' . $sessionId);
}

/**
 * Retrieve a Payment Intent by ID.
 */
function stripeGetPaymentIntent(string $paymentIntentId): array
{
    return stripeRequest('GET', 'payment_intents/' . $paymentIntentId);
}

// ── Webhook Verification ─────────────────────────────────────

/**
 * Verify Stripe webhook signature (Stripe-Signature header).
 * Returns decoded event array or throws RuntimeException.
 */
function stripeVerifyWebhook(string $payload, string $sigHeader): array
{
    if (!str_contains($sigHeader, 'v1=')) {
        throw new \RuntimeException('Invalid Stripe-Signature header format.');
    }

    // Extract timestamp and signatures
    $parts     = explode(',', $sigHeader);
    $timestamp = '';
    $signatures = [];

    foreach ($parts as $part) {
        [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
        if ($k === 't')  { $timestamp = $v; }
        if ($k === 'v1') { $signatures[] = $v; }
    }

    if (!$timestamp || empty($signatures)) {
        throw new \RuntimeException('Missing timestamp or signature in Stripe-Signature.');
    }

    // Replay attack protection: reject if timestamp > 5 minutes old
    if (abs(time() - (int)$timestamp) > 300) {
        throw new \RuntimeException('Stripe webhook timestamp too old (possible replay attack).');
    }

    $signedPayload = $timestamp . '.' . $payload;
    $expected      = hash_hmac('sha256', $signedPayload, STRIPE_WEBHOOK_SECRET);

    foreach ($signatures as $sig) {
        if (hash_equals($expected, $sig)) {
            $event = json_decode($payload, true);
            if (!is_array($event)) {
                throw new \RuntimeException('Invalid JSON in Stripe webhook payload.');
            }
            return $event;
        }
    }

    throw new \RuntimeException('Stripe webhook signature mismatch.');
}
