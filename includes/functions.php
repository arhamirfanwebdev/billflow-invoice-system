<?php
/**
 * InvoQuick — includes/functions.php
 * Global utility functions.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* ── Output Escaping ─────────────────────────────────────── */

/**
 * htmlspecialchars shorthand.
 */
function e(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * esc alias for template compatibility.
 */
function esc(mixed $v): string
{
    return e($v);
}

/* ── Money Formatting ────────────────────────────────────── */

/**
 * Format a monetary amount with its currency symbol.
 */
function fmtMoney(float|string $amount, string $currency = 'USD'): string
{
    $symbols = [
        'USD' => '$',   'EUR' => '€',   'GBP' => '£',
        'PKR' => 'Rs. ','CAD' => 'CA$ ','AUD' => 'A$ ',
        'AED' => 'AED ','SAR' => 'SAR ','INR' => '₹ ',
        'JPY' => '¥',   'CNY' => '¥',   'CHF' => 'CHF ',
        'SEK' => 'SEK ','NOK' => 'NOK ','DKK' => 'DKK ',
        'SGD' => 'SG$ ','HKD' => 'HK$ ','MYR' => 'RM ',
        'NZD' => 'NZ$ ','ZAR' => 'ZAR ',
    ];

    $sym = $symbols[$currency] ?? ($currency . ' ');
    $formatted = number_format((float)$amount, 2);

    return $sym . $formatted;
}

/* ── Flash Messages ──────────────────────────────────────── */

/**
 * Store a flash message in the session.
 * @param string $type  Bootstrap color: success|danger|warning|info
 */
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

/**
 * Render and clear all pending flash messages.
 */
function showFlash(): void
{
    if (empty($_SESSION['flash'])) {
        return;
    }

    foreach ($_SESSION['flash'] as $f) {
        $type = e($f['type']);
        $msg  = e($f['msg']);
        echo <<<HTML
<div class="alert alert-{$type} alert-dismissible fade show shadow-sm" role="alert">
  <i class="bi bi-info-circle-fill me-2"></i>{$msg}
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
HTML;
    }

    unset($_SESSION['flash']);
}

/* ── Status Badge ────────────────────────────────────────── */

/**
 * Return a Bootstrap badge HTML string for an invoice status.
 */
function statusBadge(string $status): string
{
    $map = [
        'draft'          => ['secondary',        'bi-pencil-fill',             'Draft'],
        'sent'           => ['primary',          'bi-send-fill',                'Sent'],
        'partially_paid' => ['warning text-dark', 'bi-pie-chart-fill',          'Partial'],
        'paid'           => ['success',          'bi-check-circle-fill',        'Paid'],
        'overdue'        => ['danger',           'bi-exclamation-circle-fill',  'Overdue'],
        'cancelled'      => ['dark',             'bi-x-circle-fill',            'Cancelled'],
    ];

    [$color, $icon, $label] = $map[$status] ?? ['secondary', 'bi-circle', ucfirst($status)];

    return sprintf(
        '<span class="badge bg-%s badge-status"><i class="bi %s me-1"></i>%s</span>',
        e($color), e($icon), e($label)
    );
}

/* ── Invoice Number ──────────────────────────────────────── */

/**
 * Build the next invoice number string and increment the DB counter.
 * Example: INV-1001
 */
function nextInvoiceNumber(array $user): string
{
    $db     = getDB();
    $prefix = $user['invoice_prefix'] ?: 'INV';
    $num    = (int)($user['invoice_next_number'] ?: 1001);

    // Increment counter
    $stmt = $db->prepare(
        "UPDATE user_settings SET invoice_next_number = invoice_next_number + 1
         WHERE user_id = ?"
    );
    $stmt->execute([$user['id']]);

    return $prefix . '-' . $num;
}

/* ── Invoice Count / Limits ─────────────────────────────── */

/**
 * Count total invoices for a user (all statuses).
 */
function countInvoices(int $userId): int
{
    $db   = getDB();
    $stmt = $db->prepare("SELECT COUNT(*) FROM invoices WHERE user_id = ?");
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

/**
 * True if user can create a new invoice (free plan limit check).
 */
function canCreate(array $user): bool
{
    if ($user['plan'] !== 'free') {
        return true;
    }
    return countInvoices((int)$user['id']) < FREE_INVOICE_LIMIT;
}

/* ── Token Generator ─────────────────────────────────────── */

/**
 * Generate a hex token from N random bytes.
 */
function makeToken(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

/* ── Email Sending ───────────────────────────────────────── */

/**
 * Send invoice notification email to client via PHP mail().
 */
function sendInvoiceMail(array $inv, array $client, array $user): bool
{
    $to      = $client['email'];
    $subject = APP_NAME . ' — Invoice ' . $inv['invoice_number'] . ' from ' . ($user['company_name'] ?: $user['name']);
    $link    = APP_URL . '/invoice_view.php?token=' . urlencode($inv['public_token']);

    $companyName = $user['company_name'] ?: $user['name'];
    $total       = fmtMoney((float)$inv['total'], $inv['currency']);
    $dueDate     = date('M j, Y', strtotime($inv['due_date']));

    $body = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Invoice {$inv['invoice_number']}</title>
<style>
  body{font-family:Arial,sans-serif;background:#F8FAFC;margin:0;padding:20px;color:#0F172A}
  .wrap{max-width:560px;margin:0 auto;background:#fff;border-radius:12px;
        box-shadow:0 2px 12px rgba(0,0,0,.08);overflow:hidden}
  .hdr{background:#4F46E5;padding:32px 36px;color:#fff;text-align:center}
  .hdr h1{margin:0;font-size:1.6rem;font-weight:700}
  .hdr p{margin:6px 0 0;opacity:.85;font-size:.9rem}
  .body{padding:32px 36px}
  .info{background:#F8FAFC;border-radius:8px;padding:20px;margin:20px 0}
  .info table{width:100%;border-collapse:collapse}
  .info td{padding:6px 0;font-size:.95rem}
  .info td:last-child{text-align:right;font-weight:600}
  .total-row td{border-top:2px solid #E2E8F0;padding-top:12px;font-size:1.1rem;color:#4F46E5}
  .btn{display:block;width:100%;max-width:280px;margin:24px auto 0;background:#4F46E5;
       color:#fff;text-decoration:none;padding:14px 0;border-radius:8px;
       text-align:center;font-weight:600;font-size:1rem}
  .footer{border-top:1px solid #E2E8F0;padding:20px 36px;text-align:center;
          font-size:.8rem;color:#94A3B8}
</style>
</head>
<body>
<div class="wrap">
  <div class="hdr">
    <h1>Invoice {$inv['invoice_number']}</h1>
    <p>From {$companyName}</p>
  </div>
  <div class="body">
    <p>Hi {$client['name']},</p>
    <p>Please find your invoice below. Click the button to view and download it.</p>
    <div class="info">
      <table>
        <tr><td>Invoice #</td><td>{$inv['invoice_number']}</td></tr>
        <tr><td>Invoice Date</td><td>{$inv['invoice_date']}</td></tr>
        <tr><td>Due Date</td><td>{$dueDate}</td></tr>
        <tr class="total-row"><td>Amount Due</td><td>{$total}</td></tr>
      </table>
    </div>
    <a href="{$link}" class="btn">View Invoice →</a>
  </div>
  <div class="footer">
    <p>This invoice was sent by {$companyName} via InvoQuick.</p>
    <p>If you have questions, reply to this email or contact the sender directly.</p>
  </div>
</div>
</body>
</html>
HTML;

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . ($user['company_email'] ?: $user['email']) . "\r\n";
    $headers .= "X-Mailer: InvoQuick/2.0\r\n";

    return mail($to, $subject, $body, $headers);
}

/* ── Currency List ───────────────────────────────────────── */

/**
 * Supported currencies: ISO code → display label.
 */
function currencies(): array
{
    return [
        'USD' => 'USD — US Dollar ($)',
        'EUR' => 'EUR — Euro (€)',
        'GBP' => 'GBP — British Pound (£)',
        'CAD' => 'CAD — Canadian Dollar (CA$)',
        'AUD' => 'AUD — Australian Dollar (A$)',
        'PKR' => 'PKR — Pakistani Rupee (₨)',
        'AED' => 'AED — UAE Dirham (د.إ)',
        'SAR' => 'SAR — Saudi Riyal (ر.س)',
        'INR' => 'INR — Indian Rupee (₹)',
        'SGD' => 'SGD — Singapore Dollar (S$)',
        'CHF' => 'CHF — Swiss Franc (Fr)',
        'JPY' => 'JPY — Japanese Yen (¥)',
        'HKD' => 'HKD — Hong Kong Dollar (HK$)',
        'MYR' => 'MYR — Malaysian Ringgit (RM)',
        'NZD' => 'NZD — New Zealand Dollar (NZ$)',
        'SEK' => 'SEK — Swedish Krona (kr)',
        'NOK' => 'NOK — Norwegian Krone (kr)',
        'ZAR' => 'ZAR — South African Rand (R)',
    ];
}

/* ── Country List ────────────────────────────────────────── */

/**
 * Common countries list for selects.
 */
function countries(): array
{
    return [
        'Pakistan','United States','United Kingdom','Canada','Australia',
        'United Arab Emirates','Saudi Arabia','India','Germany','France',
        'Netherlands','Sweden','Norway','Denmark','Switzerland','Singapore',
        'Malaysia','New Zealand','South Africa','Japan','China',
        'Bangladesh','Sri Lanka','Philippines','Kenya','Nigeria',
        'Egypt','Turkey','Brazil','Mexico','Argentina','Other',
    ];
}

/* ── Pakistani Banks List ────────────────────────────────── */

/**
 * Complete list of Pakistani commercial & Islamic banks + digital wallets.
 */
function pakistaniBanks(): array
{
    return [
        'Habib Metropolitan Bank (Habib Metro)',
        'HBL — Habib Bank Limited',
        'Bank AL Habib',
        'Meezan Bank',
        'UBL — United Bank Limited',
        'MCB — Muslim Commercial Bank',
        'Allied Bank Limited (ABL)',
        'Bank Alfalah',
        'Faysal Bank',
        'Standard Chartered Bank Pakistan',
        'National Bank of Pakistan (NBP)',
        'Askari Bank',
        'The Bank of Punjab (BOP)',
        'The Bank of Khyber (BOK)',
        'Soneri Bank',
        'JS Bank',
        'Silkbank',
        'Dubai Islamic Bank Pakistan (DIB)',
        'Al Baraka Bank Pakistan',
        'Samba Bank',
        'Sindh Bank',
        'First Women Bank',
        'Summit Bank',
        'SadaPay',
        'NayaPay',
        'Easypaisa / Telenor Bank',
        'JazzCash / Mobilink Microfinance Bank',
        'Other Bank / Custom',
    ];
}

/* ── Payment Confirmation Email ──────────────────────────── */

/**
 * Send a payment receipt email to the client after they pay.
 */
function sendPaymentConfirmationMail(array $inv, array $client): bool
{
    if (empty($client['email'])) return false;

    $to          = $client['email'];
    $companyName = $inv['company_name'] ?: ($inv['owner_name'] ?? APP_NAME);
    $total       = fmtMoney((float)$inv['total'], $inv['currency']);
    $subject     = APP_NAME . ' — Payment Receipt for Invoice ' . $inv['invoice_number'];
    $paidDate    = date('M j, Y');

    $body = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
  body{font-family:Arial,sans-serif;background:#F8FAFC;margin:0;padding:20px;color:#0F172A}
  .wrap{max-width:560px;margin:0 auto;background:#fff;border-radius:12px;
        box-shadow:0 2px 12px rgba(0,0,0,.08);overflow:hidden}
  .hdr{background:linear-gradient(135deg,#4F46E5,#7C3AED);padding:32px 36px;
       color:#fff;text-align:center}
  .hdr .icon{font-size:2.5rem;margin-bottom:.5rem}
  .hdr h1{margin:0;font-size:1.5rem;font-weight:700}
  .body{padding:32px 36px}
  .info{background:#F0FDF4;border-radius:8px;padding:20px;margin:20px 0;
        border-left:4px solid #10B981}
  .info table{width:100%;border-collapse:collapse}
  .info td{padding:6px 0;font-size:.9rem}
  .info td:last-child{text-align:right;font-weight:600}
  .total-row td{font-size:1.1rem;color:#10B981;font-weight:700;
                padding-top:10px;border-top:2px solid #D1FAE5}
  .badge-paid{display:inline-block;background:#10B981;color:#fff;
              padding:.25rem 1rem;border-radius:12px;font-weight:700;
              font-size:.85rem;margin:1rem 0}
  .footer{border-top:1px solid #E2E8F0;padding:20px 36px;text-align:center;
          font-size:.8rem;color:#94A3B8}
</style>
</head>
<body>
<div class="wrap">
  <div class="hdr">
    <div class="icon">✅</div>
    <h1>Payment Confirmed!</h1>
    <p style="opacity:.85;margin:.5rem 0 0">Invoice {$inv['invoice_number']}</p>
  </div>
  <div class="body">
    <p>Hi {$client['name']},</p>
    <p>We have received your payment. Thank you! Here's your receipt:</p>

    <div class="badge-paid">✓ PAID</div>

    <div class="info">
      <table>
        <tr><td>Invoice #</td><td>{$inv['invoice_number']}</td></tr>
        <tr><td>From</td><td>{$companyName}</td></tr>
        <tr><td>Payment Date</td><td>{$paidDate}</td></tr>
        <tr><td>Method</td><td>Credit/Debit Card (Stripe)</td></tr>
        <tr class="total-row"><td>Amount Paid</td><td>{$total}</td></tr>
      </table>
    </div>

    <p style="color:#64748B;font-size:.9rem">
      Please keep this email as your payment receipt.
      If you have any questions, contact {$companyName} directly.
    </p>
  </div>
  <div class="footer">
    <p>Payment processed securely via Stripe &amp; {$companyName}</p>
    <p>Powered by <strong>InvoQuick</strong></p>
  </div>
</div>
</body>
</html>
HTML;

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . ($inv['company_email'] ?? $inv['owner_email'] ?? MAIL_FROM) . "\r\n";
    $headers .= "X-Mailer: InvoQuick/2.0\r\n";

    return mail($to, $subject, $body, $headers);
}

/**
 * Send Subscription Activation confirmation email to user.
 */
function sendSubscriptionActivatedMail(array $targetUser, string $plan, string $billing, float $amount): bool
{
    if (empty($targetUser['email'])) return false;

    $to        = $targetUser['email'];
    $userName  = !empty($targetUser['name']) ? $targetUser['name'] : 'Valued Customer';
    $planName  = ucfirst($plan);
    $cycleName = ucfirst($billing);
    $priceFmt  = fmtMoney($amount, 'PKR');
    $dashUrl   = APP_URL . '/dashboard.php';
    $subject   = '🎉 Welcome to ' . APP_NAME . ' ' . $planName . '! Your Subscription is Active';

    $body = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
  body{font-family:'Segoe UI',Arial,sans-serif;background:#F8FAFC;margin:0;padding:20px;color:#0F172A}
  .wrap{max-width:560px;margin:0 auto;background:#fff;border-radius:14px;box-shadow:0 4px 20px rgba(0,0,0,.08);overflow:hidden;border:1px solid #E2E8F0}
  .hdr{background:linear-gradient(135deg,#4F46E5,#7C3AED);padding:36px 32px;color:#fff;text-align:center}
  .hdr h1{margin:0;font-size:1.6rem;font-weight:800;letter-spacing:-0.5px}
  .hdr p{margin:8px 0 0;font-size:0.95rem;opacity:0.9}
  .body{padding:32px}
  .info-box{background:#F8FAFC;border-radius:10px;padding:20px;margin:24px 0;border:1px solid #E2E8F0}
  .info-box table{width:100%;border-collapse:collapse}
  .info-box td{padding:8px 0;font-size:.9rem}
  .info-box td:last-child{text-align:right;font-weight:700;color:#0F172A}
  .badge-active{display:inline-block;background:#10B981;color:#fff;padding:4px 12px;border-radius:20px;font-weight:700;font-size:.8rem}
  .features{margin:24px 0;padding:0;list-style:none}
  .features li{padding:6px 0;font-size:0.9rem;display:flex;align-items:center;color:#334155}
  .features li span{color:#10B981;font-weight:bold;margin-right:8px}
  .btn{display:block;background:#4F46E5;color:#fff!important;text-decoration:none;padding:14px 28px;border-radius:8px;font-weight:700;text-align:center;font-size:1rem;margin:28px 0 10px}
  .footer{border-top:1px solid #E2E8F0;padding:20px 32px;text-align:center;font-size:.8rem;color:#94A3B8}
</style>
</head>
<body>
<div class="wrap">
  <div class="hdr">
    <div style="font-size:2.5rem;margin-bottom:8px">🎉</div>
    <h1>Welcome to {$planName}!</h1>
    <p>Your subscription is verified and now active.</p>
  </div>
  <div class="body">
    <p style="font-size:1rem;margin:0 0 16px">Assalam-o-Alaikum <strong>{$userName}</strong>,</p>
    <p style="color:#475569;line-height:1.6;margin:0 0 20px">
      Thank you for subscribing to InvoQuick! Your account has been upgraded to <strong>{$planName}</strong> plan. All premium business and invoicing features are now unlocked.
    </p>

    <div class="info-box">
      <table>
        <tr>
          <td style="color:#64748B">Plan</td>
          <td>{$planName}</td>
        </tr>
        <tr>
          <td style="color:#64748B">Billing Cycle</td>
          <td>{$cycleName}</td>
        </tr>
        <tr>
          <td style="color:#64748B">Amount Paid</td>
          <td>{$priceFmt}</td>
        </tr>
        <tr>
          <td style="color:#64748B">Status</td>
          <td><span class="badge-active">ACTIVE</span></td>
        </tr>
      </table>
    </div>

    <div style="font-weight:700;font-size:0.95rem;margin-bottom:10px">What's unlocked for you:</div>
    <ul class="features">
      <li><span>✓</span> Unlimited professional invoices &amp; clients</li>
      <li><span>✓</span> Built-in NTN, STRN &amp; FBR tax compliance</li>
      <li><span>✓</span> Automated WHT Section 153 tax deduction calculator</li>
      <li><span>✓</span> Party-wise Payment Ledger with FIFO oldest-bill settlement</li>
      <li><span>✓</span> Custom business logo, branding &amp; WhatsApp shareable links</li>
    </ul>

    <a href="{$dashUrl}" class="btn">Open My Dashboard &rarr;</a>
  </div>
  <div class="footer">
    Need assistance? Reply to this email or visit our help center.<br>
    &copy; InvoQuick. All rights reserved.
  </div>
</div>
</body>
</html>
HTML;

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . MAIL_FROM . "\r\n";
    $headers .= "X-Mailer: InvoQuick/2.0\r\n";

    return mail($to, $subject, $body, $headers);
}

/* ── Activity Logger ────────────────────────────────────── */

/**
 * Log a user action to the activity_log table.
 */
function logActivity(int $userId, string $entityType, ?int $entityId, string $action, string $details = ''): void
{
    try {
        $db   = getDB();
        $ip   = $_SERVER['REMOTE_ADDR'] ?? null;
        $stmt = $db->prepare(
            "INSERT INTO activity_log (user_id, entity_type, entity_id, action, details, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$userId, $entityType, $entityId, $action, $details ?: null, $ip]);
    } catch (\Throwable $e) {
        // Table may not exist yet — silently ignore
        error_log('logActivity error: ' . $e->getMessage());
    }
}

/* ── Auto Overdue Detection ─────────────────────────────── */

/**
 * Mark any sent/unpaid invoices past their due date as overdue.
 * Call once per page load on dashboard/invoices. Silently runs.
 */
function autoMarkOverdue(int $userId): void
{
    try {
        $db = getDB();
        $db->prepare(
            "UPDATE invoices
             SET status = 'overdue', updated_at = NOW()
             WHERE user_id = ?
               AND status = 'sent'
               AND due_date < CURDATE()"
        )->execute([$userId]);
    } catch (\Throwable $e) {
        error_log('autoMarkOverdue error: ' . $e->getMessage());
    }
}

/* ── QR Code URL ────────────────────────────────────────── */

/**
 * Return a QR code image URL for a given data string.
 * Uses free api.qrserver.com — no library or API key needed.
 */
function qrCodeUrl(string $data, int $size = 200): string
{
    return 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size
         . '&data=' . urlencode($data)
         . '&format=png&margin=10';
}

/* ── Format date nicely ─────────────────────────────────── */

/**
 * Format a date string as "Jun 20, 2024". Returns "—" if empty.
 */
function fmtDate(?string $date): string
{
    if (!$date) return '—';
    $ts = strtotime($date);
    return $ts ? date('M j, Y', $ts) : '—';
}

/* ── Time since (human readable) ───────────────────────── */

/**
 * "2 hours ago", "3 days ago", etc.
 */
function timeSince(string $datetime): string
{
    $diff = time() - strtotime($datetime);
    if ($diff < 60)      return 'just now';
    if ($diff < 3600)    return floor($diff / 60) . 'm ago';
    if ($diff < 86400)   return floor($diff / 3600) . 'h ago';
    if ($diff < 604800)  return floor($diff / 86400) . 'd ago';
    return date('M j', strtotime($datetime));
}

/* ── Party-Wise Payment & FIFO Allocation System ────────── */

/**
 * Record a party-wise payment and automatically settle invoices FIFO
 * (oldest invoice first, then next oldest, etc.).
 *
 * @param int         $userId
 * @param int         $clientId
 * @param float       $amount
 * @param string      $paymentDate (YYYY-MM-DD)
 * @param string      $method (Bank Transfer, JazzCash, Easypaisa, Cash, etc.)
 * @param string      $ref (Trx ID / Cheque #)
 * @param string      $notes
 * @param string|null $receiptPath
 * @return array ['payment_id' => int, 'allocated' => float, 'unallocated' => float, 'cleared_invoices' => array]
 */
function recordPartyPayment(
    int $userId,
    int $clientId,
    float $amount,
    string $paymentDate,
    string $method = 'Bank Transfer',
    string $ref = '',
    string $notes = '',
    ?string $receiptPath = null
): array {
    $db = getDB();
    $db->beginTransaction();

    try {
        // 1. Insert into client_payments
        $stmt = $db->prepare(
            "INSERT INTO client_payments (user_id, client_id, amount, payment_date, payment_method, reference, notes, receipt_path, allocated_amount, unallocated_amount, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0.00, ?, NOW())"
        );
        $stmt->execute([$userId, $clientId, $amount, $paymentDate, $method, $ref, $notes, $receiptPath, $amount]);
        $paymentId = (int)$db->lastInsertId();

        // 2. Fetch all unpaid/partially paid invoices for this client, FIFO order (oldest invoice_date, oldest id)
        $invStmt = $db->prepare(
            "SELECT id, invoice_number, invoice_date, total, net_payable, amount_paid, status
             FROM invoices
             WHERE user_id = ? AND client_id = ? AND status IN ('sent', 'overdue', 'partially_paid', 'draft')
             ORDER BY invoice_date ASC, id ASC
             FOR UPDATE"
        );
        $invStmt->execute([$userId, $clientId]);
        $unpaidInvoices = $invStmt->fetchAll();

        $remainingPayment = $amount;
        $totalAllocated   = 0.0;
        $clearedInvoices  = [];

        $allocStmt = $db->prepare(
            "INSERT INTO payment_allocations (payment_id, invoice_id, client_id, allocated_amount, created_at)
             VALUES (?, ?, ?, ?, NOW())"
        );
        $legacyPayStmt = $db->prepare(
            "INSERT INTO payments (invoice_id, amount, payment_date, method, reference, notes, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())"
        );
        $updInvStmt = $db->prepare(
            "UPDATE invoices
             SET amount_paid = ?, status = ?, paid_at = ?, updated_at = NOW()
             WHERE id = ? AND user_id = ?"
        );

        foreach ($unpaidInvoices as $inv) {
            if ($remainingPayment <= 0.001) {
                break;
            }

            $effectiveTotal = ((float)($inv['net_payable'] ?? 0) > 0)
                ? (float)$inv['net_payable']
                : (float)$inv['total'];

            $currentPaid = (float)($inv['amount_paid'] ?? 0);
            $invBalance  = max(0.0, round($effectiveTotal - $currentPaid, 2));

            if ($invBalance <= 0.001) {
                continue;
            }

            // Allocation for this invoice
            $allocatedToThis = min($remainingPayment, $invBalance);
            $newPaidTotal    = round($currentPaid + $allocatedToThis, 2);
            $isFullyCleared  = ($newPaidTotal >= ($effectiveTotal - 0.01));

            $newStatus = $isFullyCleared ? 'paid' : 'partially_paid';
            $paidAt    = $isFullyCleared ? date('Y-m-d H:i:s') : null;

            // Update invoice
            $updInvStmt->execute([$newPaidTotal, $newStatus, $paidAt, $inv['id'], $userId]);

            // Record allocation
            $allocStmt->execute([$paymentId, $inv['id'], $clientId, $allocatedToThis]);

            // Legacy payments table insert for individual invoice tracking
            $legacyNotes = ($isFullyCleared ? 'Fully settled' : 'Partially settled') . " via Payment #{$paymentId} (FIFO allocation)";
            if ($notes !== '') $legacyNotes .= " | " . $notes;
            $legacyPayStmt->execute([$inv['id'], $allocatedToThis, $paymentDate, $method, $ref, $legacyNotes]);

            $clearedInvoices[] = [
                'id'             => $inv['id'],
                'invoice_number' => $inv['invoice_number'],
                'allocated'      => $allocatedToThis,
                'status'         => $newStatus,
                'is_full'        => $isFullyCleared
            ];

            $totalAllocated   += $allocatedToThis;
            $remainingPayment  = round($remainingPayment - $allocatedToThis, 2);
        }

        $unallocatedAmount = max(0.0, round($amount - $totalAllocated, 2));

        // 3. Update client_payments with actual allocated and unallocated amounts
        $db->prepare(
            "UPDATE client_payments
             SET allocated_amount = ?, unallocated_amount = ?
             WHERE id = ?"
        )->execute([$totalAllocated, $unallocatedAmount, $paymentId]);

        $db->commit();

        return [
            'payment_id'       => $paymentId,
            'allocated'        => $totalAllocated,
            'unallocated'      => $unallocatedAmount,
            'cleared_invoices' => $clearedInvoices
        ];
    } catch (\Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/**
 * Get comprehensive party-wise ledger statistics
 * (Kitna Bill Kia, Kitni Payment Ayi, Kitna Baqi Hai).
 *
 * @param int      $userId
 * @param int|null $clientId
 * @return array
 */
function getPartyLedgerStats(int $userId, ?int $clientId = null): array
{
    $db = getDB();

    $whereInv = "WHERE i.user_id = ? AND i.status != 'cancelled'";
    $wherePay = "WHERE p.user_id = ?";
    $paramsInv = [$userId];
    $paramsPay = [$userId];

    if ($clientId !== null && $clientId > 0) {
        $whereInv .= " AND i.client_id = ?";
        $wherePay .= " AND p.client_id = ?";
        $paramsInv[] = $clientId;
        $paramsPay[] = $clientId;
    }

    // Total Billed
    $stmtBilled = $db->prepare(
        "SELECT COALESCE(SUM(CASE WHEN net_payable > 0 THEN net_payable ELSE total END), 0)
         FROM invoices i $whereInv"
    );
    $stmtBilled->execute($paramsInv);
    $totalBilled = (float)$stmtBilled->fetchColumn();

    // Total Received
    $stmtRec = $db->prepare(
        "SELECT COALESCE(SUM(amount), 0)
         FROM client_payments p $wherePay"
    );
    $stmtRec->execute($paramsPay);
    $totalReceived = (float)$stmtRec->fetchColumn();

    $balanceDue = round($totalBilled - $totalReceived, 2);

    return [
        'total_billed'   => $totalBilled,
        'total_received' => $totalReceived,
        'balance_due'    => $balanceDue,
    ];
}

/**
 * Hardened Secure File Upload Handler
 * Defends against Arbitrary File Uploads, php2shell, WebShell injection,
 * polyglots, MIME spoofing, path traversal, and null byte injection.
 *
 * @param array  $file           $_FILES item
 * @param string $type           'image' or 'document'
 * @param string $subDir         'logos' or 'receipts'
 * @param string $filenamePrefix Prefix for generated file
 * @param int    $maxBytes       Maximum allowed file size
 * @return array                 ['success' => bool, 'path' => string|null, 'error' => string|null]
 */
function secureUploadFile(
    array $file,
    string $type = 'image',
    string $subDir = 'receipts',
    string $filenamePrefix = 'file',
    int $maxBytes = 5242880
): array {
    // 1. Basic error and upload check
    if (empty($file) || !isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'path' => null, 'error' => 'No file uploaded or upload error occurred.'];
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        return ['success' => false, 'path' => null, 'error' => 'Security violation: Temporary file is not a valid uploaded file.'];
    }

    // 2. Size validation
    if ($file['size'] > $maxBytes) {
        $mb = round($maxBytes / (1024 * 1024), 1);
        return ['success' => false, 'path' => null, 'error' => "File size exceeds the maximum limit of {$mb} MB."];
    }

    // 3. Null-byte and Path Traversal Check on Original Name
    $rawName = (string)($file['name'] ?? '');
    if (strpos($rawName, "\0") !== false || strpos($rawName, '..') !== false) {
        return ['success' => false, 'path' => null, 'error' => 'Security violation: Invalid filename detected.'];
    }

    // 4. Strict Extension Allowlist
    $ext = strtolower(pathinfo($rawName, PATHINFO_EXTENSION));

    // Explicit forbidden extensions (even if attempted via double extension e.g. shell.php.jpg)
    $forbiddenExts = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'inc',
        'cgi', 'pl', 'py', 'sh', 'bash', 'exe', 'bat', 'cmd', 'dll', 'bin', 'vbs',
        'svg', 'html', 'htm', 'shtml', 'js', 'jar', 'htaccess', 'ini'
    ];

    if (in_array($ext, $forbiddenExts, true)) {
        return ['success' => false, 'path' => null, 'error' => 'Security violation: Executable file types are strictly prohibited.'];
    }

    // Double extension check (e.g. test.php.png)
    $nameParts = explode('.', strtolower($rawName));
    if (count($nameParts) > 2) {
        foreach ($nameParts as $part) {
            if (in_array($part, $forbiddenExts, true)) {
                return ['success' => false, 'path' => null, 'error' => 'Security violation: Dangerous double extension detected.'];
            }
        }
    }

    // Allowed extensions & corresponding real MIME types
    $allowedMap = ($type === 'image') ? [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
    ] : [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'pdf'  => 'application/pdf',
    ];

    if (!array_key_exists($ext, $allowedMap)) {
        return ['success' => false, 'path' => null, 'error' => 'Invalid file format. Allowed: ' . strtoupper(implode(', ', array_keys($allowedMap)))];
    }

    // 5. Binary Magic Bytes MIME Validation (via Fileinfo)
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $realMime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $expectedMime = $allowedMap[$ext];
    if ($realMime !== $expectedMime) {
        if ($expectedMime === 'image/jpeg' && $realMime === 'image/pjpeg') {
            // Valid JPEG variant
        } else {
            return ['success' => false, 'path' => null, 'error' => 'Security violation: File header does not match its extension.'];
        }
    }

    // 6. Deep Content Inspection (Prevent WebShell / PHP / Polyglot Injection)
    $handle = fopen($file['tmp_name'], 'rb');
    if ($handle) {
        $chunk = fread($handle, 8192);
        fclose($handle);
        $signatures = ['<?php', '<?=', '<script', '<%', 'php://', '__halt_compiler', 'eval(', 'base64_decode('];
        $chunkLower = strtolower($chunk);
        foreach ($signatures as $sig) {
            if (str_contains($chunkLower, $sig)) {
                return ['success' => false, 'path' => null, 'error' => 'Security violation: Malicious payload detected inside file content.'];
            }
        }
    }

    // 7. Image Verification
    if ($realMime !== 'application/pdf') {
        $imgInfo = @getimagesize($file['tmp_name']);
        if ($imgInfo === false || $imgInfo[0] <= 0 || $imgInfo[1] <= 0) {
            return ['success' => false, 'path' => null, 'error' => 'File is corrupted or not a valid image.'];
        }
    }

    // 8. Generate Random Cryptographic Filename (Zero reliance on client input)
    $safeFileName = preg_replace('/[^a-zA-Z0-9_\-]/', '', $filenamePrefix) . '_' . bin2hex(random_bytes(12)) . '.' . $ext;

    // Ensure directory exists
    $cleanSubDir = preg_replace('/[^a-zA-Z0-9_\-]/', '', $subDir);
    $destDir = rtrim(UPLOADS_DIR, '/\\') . DIRECTORY_SEPARATOR . $cleanSubDir . DIRECTORY_SEPARATOR;
    if (!is_dir($destDir)) {
        if (!mkdir($destDir, 0755, true)) {
            return ['success' => false, 'path' => null, 'error' => 'Server error: Unable to create upload directory.'];
        }
    }

    $destPath = $destDir . $safeFileName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['success' => false, 'path' => null, 'error' => 'Failed to save file. Check directory permissions.'];
    }

    // Apply strict non-executable permissions
    @chmod($destPath, 0644);

    return [
        'success'  => true,
        'path'     => $cleanSubDir . '/' . $safeFileName,
        'filename' => $safeFileName,
        'error'    => null,
    ];
}

if (!function_exists('csrfField')) {
    function csrfField(): string
    {
        $token = $_SESSION['csrf_token'] ?? '';
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars((string)$token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
    }
}

/**
 * Create an automated or event-triggered backup snapshot for a user.
 *
 * @param int    $userId
 * @param string $reason  'auto', 'manual', 'pre_delete', 'post_invoice', 'post_payment'
 * @param bool   $force   If false, skips if an auto-backup was created within 30 minutes
 * @return string|null    Saved filename or null if skipped/failed
 */
function createAutomatedBackup(int $userId, string $reason = 'auto', bool $force = false): ?string
{
    $dir = __DIR__ . '/../backups/';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    // Rate-limiting for passive 'auto' backups (minimum 30 mins interval)
    if (!$force && in_array($reason, ['auto', 'post_invoice', 'post_payment'], true)) {
        $recentFiles = glob($dir . 'invoquick_user_' . $userId . '_*.json');
        if (!empty($recentFiles)) {
            $latestMod = max(array_map('filemtime', $recentFiles));
            if ((time() - $latestMod) < 1800) { // 30 minutes
                return null;
            }
        }
    }

    try {
        $db = getDB();

        // 1. Settings
        $sStmt = $db->prepare("SELECT * FROM user_settings WHERE user_id = ? LIMIT 1");
        $sStmt->execute([$userId]);
        $settings = $sStmt->fetch() ?: [];

        // 2. Clients
        $cStmt = $db->prepare("SELECT * FROM clients WHERE user_id = ? ORDER BY id ASC");
        $cStmt->execute([$userId]);
        $clients = $cStmt->fetchAll();

        // 3. Invoices
        $iStmt = $db->prepare("SELECT * FROM invoices WHERE user_id = ? ORDER BY id ASC");
        $iStmt->execute([$userId]);
        $invoices = $iStmt->fetchAll();

        // 4. Items
        $invIds = array_column($invoices, 'id');
        $items = [];
        if (!empty($invIds)) {
            $inPlace = implode(',', array_fill(0, count($invIds), '?'));
            $itStmt = $db->prepare("SELECT * FROM invoice_items WHERE invoice_id IN ($inPlace) ORDER BY id ASC");
            $itStmt->execute($invIds);
            $items = $itStmt->fetchAll();
        }

        // 5. Payments
        $pStmt = $db->prepare("SELECT * FROM client_payments WHERE user_id = ? ORDER BY id ASC");
        $pStmt->execute([$userId]);
        $payments = $pStmt->fetchAll();

        // 6. Allocations
        $allocs = [];
        $payIds = array_column($payments, 'id');
        if (!empty($payIds)) {
            $inPayPlace = implode(',', array_fill(0, count($payIds), '?'));
            $aStmt = $db->prepare("SELECT * FROM payment_allocations WHERE payment_id IN ($inPayPlace) ORDER BY id ASC");
            $aStmt->execute($payIds);
            $allocs = $aStmt->fetchAll();
        }

        $payload = [
            'invoquick_backup_version' => '2.1',
            'generated_at'             => date('Y-m-d H:i:s'),
            'timestamp'                => time(),
            'reason'                   => $reason,
            'user_id'                  => $userId,
            'user_settings'            => $settings,
            'clients'                  => $clients,
            'invoices'                 => $invoices,
            'invoice_items'            => $items,
            'client_payments'          => $payments,
            'payment_allocations'      => $allocs,
            'statistics'               => [
                'clients_count'  => count($clients),
                'invoices_count' => count($invoices),
                'items_count'    => count($items),
                'payments_count' => count($payments),
            ],
        ];

        $cleanReason = preg_replace('/[^a-zA-Z0-9_\-]/', '', $reason);
        $filename = 'invoquick_user_' . $userId . '_' . date('Y-m-d_His') . '_' . $cleanReason . '.json';
        $fullPath = $dir . $filename;

        file_put_contents($fullPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        @chmod($fullPath, 0644);

        // Rotate backups: keep maximum 20 latest snapshots for this user
        $allUserBackups = glob($dir . 'invoquick_user_' . $userId . '_*.json');
        if (count($allUserBackups) > 20) {
            usort($allUserBackups, fn($a, $b) => filemtime($a) <=> filemtime($b));
            $toDelete = array_slice($allUserBackups, 0, count($allUserBackups) - 20);
            foreach ($toDelete as $oldFile) {
                @unlink($oldFile);
            }
        }

        return $filename;
    } catch (\Throwable $e) {
        error_log('createAutomatedBackup failed: ' . $e->getMessage());
        return null;
    }
}

/**
 * Get all saved backup snapshots for a given user.
 */
function getSavedBackupsList(int $userId): array
{
    $dir = __DIR__ . '/../backups/';
    if (!is_dir($dir)) return [];

    $files = glob($dir . 'invoquick_user_' . $userId . '_*.json');
    if (empty($files)) return [];

    // Sort newest first
    usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));

    $list = [];
    foreach ($files as $f) {
        $name = basename($f);
        $size = filesize($f);
        $mtime = filemtime($f);

        $data = @json_decode(file_get_contents($f), true);
        $stats = $data['statistics'] ?? [];
        $reason = $data['reason'] ?? 'auto';

        $list[] = [
            'filename'       => $name,
            'filepath'       => $f,
            'filesize'       => $size,
            'filesize_fmt'   => round($size / 1024, 1) . ' KB',
            'timestamp'      => $mtime,
            'date_fmt'       => date('M j, Y h:i A', $mtime),
            'reason'         => $reason,
            'clients_count'  => (int)($stats['clients_count'] ?? 0),
            'invoices_count' => (int)($stats['invoices_count'] ?? 0),
            'payments_count' => (int)($stats['payments_count'] ?? 0),
        ];
    }

    return $list;
}
