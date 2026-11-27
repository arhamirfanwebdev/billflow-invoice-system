<?php
/**
 * InvoQuick — invoice_view.php
 * View invoice: owner mode (?id=X) or public mode (?token=XYZ).
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$db = getDB();

$token     = trim($_GET['token'] ?? '');
$id        = (int)($_GET['id']   ?? 0);
$publicMode = false;
$invoice   = null;
$client    = null;
$owner     = null;
$ownerSettings = null;
$items     = [];

// ── Determine mode ───────────────────────────────────────────
if ($token !== '') {
    // Public / shareable link
    $publicMode = true;
    $stmt = $db->prepare(
        "SELECT i.*, u.name AS owner_name, u.email AS owner_email,
                s.company_name, s.company_email, s.company_phone,
                s.company_address, s.company_city, s.company_country,
                s.logo_path, s.bank_name, s.bank_account, s.bank_iban,
                s.payoneer_email, s.paypal_me, s.jazzcash_no, s.jazzcash_title,
                s.easypaisa_no, s.easypaisa_title, s.payfast_merchant_id, s.payfast_secured_key,
                s.footer_notes, s.issuer_ntn, s.fbr_strn, s.is_pseb_registered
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
        die('<h1>Invoice not found</h1><p>This link may be invalid or expired.</p>');
    }

    $cStmt = $db->prepare("SELECT * FROM clients WHERE id = ? LIMIT 1");
    $cStmt->execute([$invoice['client_id']]);
    $client = $cStmt->fetch();

} else {
    // Owner mode — require login
    requireLogin();
    $user = getCurrentUser();

    if ($id <= 0) {
        header('Location: ' . APP_URL . '/invoices.php');
        exit;
    }

    $stmt = $db->prepare(
        "SELECT i.*, u.name AS owner_name, u.email AS owner_email,
                s.company_name, s.company_email, s.company_phone,
                s.company_address, s.company_city, s.company_country,
                s.logo_path, s.bank_name, s.bank_account, s.bank_iban,
                s.payoneer_email, s.paypal_me, s.jazzcash_no, s.jazzcash_title,
                s.easypaisa_no, s.easypaisa_title, s.payfast_merchant_id, s.payfast_secured_key,
                s.footer_notes, s.issuer_ntn, s.fbr_strn, s.is_pseb_registered
         FROM invoices i
         JOIN users u ON u.id = i.user_id
         JOIN user_settings s ON s.user_id = i.user_id
         WHERE i.id = ? AND i.user_id = ?
         LIMIT 1"
    );
    $stmt->execute([$id, $user['id']]);
    $invoice = $stmt->fetch();

    if (!$invoice) {
        flash('danger', 'Invoice not found.');
        header('Location: ' . APP_URL . '/invoices.php');
        exit;
    }

    $cStmt = $db->prepare("SELECT * FROM clients WHERE id = ? LIMIT 1");
    $cStmt->execute([$invoice['client_id']]);
    $client = $cStmt->fetch();
}

// ── Handle POST (owner only) ──────────────────────────────────
if (!$publicMode && $_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    // Mark paid
    if (isset($_POST['mark_paid'])) {
        $db->prepare("UPDATE invoices SET status='paid', paid_at=NOW(), updated_at=NOW() WHERE id=? AND user_id=?")
           ->execute([$id, $user['id']]);
        flash('success', 'Invoice marked as paid.');
        header('Location: ' . APP_URL . '/invoice_view.php?id=' . $id);
        exit;
    }

    // Send email
    if (isset($_POST['send_email'])) {
        if (empty($invoice['public_token'])) {
            $tok = makeToken(32);
            $db->prepare("UPDATE invoices SET public_token=?, status='sent', updated_at=NOW() WHERE id=?")
               ->execute([$tok, $id]);
            $invoice['public_token'] = $tok;
            $invoice['status']       = 'sent';
        }
        if ($client && $client['email']) {
            sendInvoiceMail($invoice, $client, $user);
            flash('success', 'Invoice emailed to ' . $client['email'] . '.');
        } else {
            flash('danger', 'Client has no email address on file.');
        }
        header('Location: ' . APP_URL . '/invoice_view.php?id=' . $id);
        exit;
    }
}

// ── Load line items ───────────────────────────────────────────
$iStmt = $db->prepare(
    "SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC"
);
$iStmt->execute([$invoice['id']]);
$items = $iStmt->fetchAll();

// ── Computed values ───────────────────────────────────────────
// ── Track public view ─────────────────────────────────────────
if ($publicMode) {
    try {
        $db->prepare(
            "INSERT INTO invoice_views (invoice_id, ip_address, user_agent)
             VALUES (?, ?, ?)"
        )->execute([
            $invoice['id'],
            $_SERVER['REMOTE_ADDR'] ?? null,
            substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
        ]);
    } catch (\Throwable $e) { /* ignore if table doesn't exist */ }
}

// ── Payment status message (from URL) ────────────────────────
$msgKey    = $_GET['msg'] ?? '';
$msgMap    = [
    'payment_cancelled' => ['warning',  'Payment was cancelled. You can try again below.'],
    'stripe_error'      => ['danger',   'Payment could not be processed. Please try again or contact the sender.'],
    'stripe_disabled'   => ['info',     'Online card payment is not yet enabled. Please use the payment details below.'],
    'already_paid'      => ['success',  'This invoice has already been paid. Thank you!'],
    'proof_submitted'   => ['success',  '✅ Payment proof submitted successfully! We are verifying it and will confirm shortly.'],
    'missing_ref'       => ['danger',   'Please enter your Transaction Reference / Trx ID.'],
    'payfast_failed'    => ['danger',   'PayFast transaction was not completed. Please try again.'],
];

$companyName    = $invoice['company_name']    ?: $invoice['owner_name'];
$companyEmail   = $invoice['company_email']   ?: $invoice['owner_email'];
$companyPhone   = $invoice['company_phone']   ?? '';
$companyAddress = $invoice['company_address'] ?? '';
$companyCity    = $invoice['company_city']    ?? '';
$companyCountry = $invoice['company_country'] ?? '';
$logoPath       = $invoice['logo_path']       ?? '';
$publicLink     = APP_URL . '/invoice_view.php?token=' . urlencode($invoice['public_token'] ?? '');
$payLink        = APP_URL . '/pay_invoice.php?token='  . urlencode($invoice['public_token'] ?? '');
$paypalMe       = $invoice['paypal_me']        ?? '';
$payoneerEmail  = $invoice['payoneer_email']  ?? '';
$jazzcashNo     = $invoice['jazzcash_no']      ?? '';
$jazzcashTitle  = $invoice['jazzcash_title']   ?? '';
$easypaisaNo    = $invoice['easypaisa_no']     ?? '';
$easypaisaTitle = $invoice['easypaisa_title']  ?? '';

$pageTitle = 'Invoice ' . $invoice['invoice_number'];
$isPaid    = $invoice['status'] === 'paid';
$isOverdue = $invoice['status'] === 'overdue' || (
    !$isPaid && strtotime($invoice['due_date']) < time()
);

$qrUrl = !empty($invoice['public_token']) ? qrCodeUrl($publicLink) : '';

// ── WhatsApp & Email Message Preparation ─────────────────────
$clientPhoneRaw = preg_replace('/[^0-9]/', '', $client['phone'] ?? '');
if (str_starts_with($clientPhoneRaw, '03')) {
    $clientPhoneRaw = '92' . substr($clientPhoneRaw, 1);
}

// WhatsApp Invoice share message
$waInvoiceMsg = "Salam " . ($client['name'] ?? 'Customer') . "!\n"
              . "Your invoice #" . $invoice['invoice_number'] . " from " . $companyName . " is ready.\n"
              . "Total Amount: " . fmtMoney((float)$invoice['total'], $invoice['currency']) . "\n"
              . "Due Date: " . date('M j, Y', strtotime($invoice['due_date'])) . "\n\n"
              . "View & Pay online here:\n" . $publicLink . "\n\n"
              . "Thank you for your business!";
$waInvoiceUrl = "https://api.whatsapp.com/send?phone=" . urlencode($clientPhoneRaw) . "&text=" . urlencode($waInvoiceMsg);

// WhatsApp Receipt confirmation message
$waReceiptMsg = "Payment Confirmed! ✅\n"
              . "Salam " . ($client['name'] ?? 'Customer') . ",\n"
              . "We have received your payment of " . fmtMoney((float)$invoice['total'], $invoice['currency']) . " for Invoice #" . $invoice['invoice_number'] . ".\n\n"
              . "View your official receipt here:\n" . $publicLink . "\n\n"
              . "Thank you for doing business with " . $companyName . "!";
$waReceiptUrl = "https://api.whatsapp.com/send?phone=" . urlencode($clientPhoneRaw) . "&text=" . urlencode($waReceiptMsg);

// ── Dynamic NTN, STRN & Tax Details ─────────────────────────
$clientNtn   = !empty($invoice['client_ntn']) ? $invoice['client_ntn'] : (!empty($client['ntn']) ? $client['ntn'] : '');
$clientStrn  = !empty($client['strn']) ? $client['strn'] : '';
$issuerNtn   = !empty($invoice['issuer_ntn']) ? $invoice['issuer_ntn'] : '';
$issuerStrn  = !empty($invoice['fbr_strn']) ? $invoice['fbr_strn'] : '';
$isPseb      = !empty($invoice['is_pseb_registered']);
$invoiceType = !empty($invoice['invoice_type']) ? $invoice['invoice_type'] : 'B2B';
$buyerType   = !empty($invoice['buyer_type']) ? $invoice['buyer_type'] : 'Registered';
$whtRate     = (float)($invoice['wht_rate'] ?? 0);
$whtAmount   = (float)($invoice['wht_amount'] ?? 0);
$netPayable  = (float)($invoice['net_payable'] ?? 0);
if ($whtRate > 0 && $netPayable <= 0) {
    $whtAmount  = round((float)$invoice['total'] * ($whtRate / 100), 2);
    $netPayable = round((float)$invoice['total'] - $whtAmount, 2);
}

$statusClass = $isPaid ? 'paid' : ($isOverdue ? 'overdue' : ($invoice['status'] === 'draft' ? 'draft' : 'sent'));
$statusText  = $isPaid ? 'Paid' : ($isOverdue ? 'Overdue' : ucfirst($invoice['status']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — <?= APP_NAME ?></title>
  
  <!-- PWA & Mobile Web App Manifest (iOS, Android, Huawei, PC) -->
  <link rel="manifest" href="<?= APP_URL ?>/manifest.json">
  <meta name="theme-color" content="#4F46E5">
  <meta name="mobile-web-app-capable" content="yes">
  
  <!-- Apple iOS Safari Web App Settings -->
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="<?= APP_NAME ?>">
  <link rel="apple-touch-icon" href="<?= APP_URL ?>/assets/icons/apple-touch-icon.png">

  <!-- Favicon -->
  <link rel="icon" type="image/png" sizes="192x192" href="<?= APP_URL ?>/assets/icons/icon-192.png">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700;800&display=swap');

    :root {
      --primary: #4F46E5;
      --primary-dark: #312E81;
      --primary-gradient: linear-gradient(135deg, #4338CA 0%, #6366F1 50%, #7C3AED 100%);
      --text-main: #0F172A;
      --text-muted: #64748B;
      --border-color: #E2E8F0;
      --card-bg: #F8FAFC;
      --white: #FFFFFF;
      --accent: #4F46E5;
      --accent-solid: #312E81;
      --font-body: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      --font-mono: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    }

    .pay-zone { border: 2px solid var(--border); border-radius: var(--radius); padding: 1.5rem; margin-bottom: 1.5rem; background: #fff; box-shadow: 0 4px 15px rgba(0,0,0,0.02); }
    .pay-zone.stripe-zone { border-color: #635BFF; background: linear-gradient(135deg,#f5f4ff,#fff); }
    .btn-apple-pay { background: #000; color: #fff; border: none; font-weight: 700; padding: .75rem 2rem; border-radius: 10px; font-size: 1rem; display: flex; align-items: center; gap: .5rem; transition: .2s; }
    .btn-apple-pay:hover { background: #1a1a1a; color: #fff; transform: translateY(-1px); box-shadow: 0 4px 15px rgba(0,0,0,.4); }
    .btn-stripe { background: #635BFF; color: #fff; border: none; font-weight: 700; padding: .75rem 2rem; border-radius: 10px; font-size: 1rem; display: flex; align-items: center; gap: .5rem; transition: .2s; }
    .btn-stripe:hover { background: #5146e8; color: #fff; transform: translateY(-1px); box-shadow: 0 4px 15px rgba(99,91,255,.4); }
    .btn-paypal { background: #0070BA; color: #fff; border: none; font-weight: 700; padding: .75rem 2rem; border-radius: 10px; font-size: 1rem; display: flex; align-items: center; gap: .5rem; }
    .btn-paypal:hover { background: #005a96; color: #fff; }
    .btn-wa { background: #25D366; color: #fff; border: none; font-weight: 700; }
    .btn-wa:hover { background: #1ebe5d; color: #fff; }
    .manual-box { background: #F8FAFC; border: 1.5px dashed #CBD5E1; border-radius: var(--radius-sm); padding: 1.25rem; }

    /* ── Main Invoice Document Card ── */
    .invoice-card {
      background: var(--white);
      border-radius: 14px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.05);
      border: 1px solid var(--border-color);
      overflow: hidden;
      margin-bottom: 24px;
    }

    /* 1. Gradient Purple Header Bar */
    .invoice-header {
      background: var(--primary-gradient);
      color: #FFFFFF;
      padding: 28px 36px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 16px;
    }

    .brand-title {
      font-size: 24px;
      font-weight: 800;
      letter-spacing: -0.5px;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .brand-title svg {
      width: 24px;
      height: 24px;
      fill: #FDE047;
    }

    .brand-tagline {
      font-size: 12px;
      opacity: 0.85;
      font-weight: 400;
      margin-top: 2px;
    }

    .header-invoice-info {
      text-align: right;
    }

    .invoice-main-label {
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: 1.5px;
      font-weight: 700;
      opacity: 0.85;
    }

    .invoice-number-badge {
      font-family: var(--font-body);
      font-size: 20px;
      font-weight: 700;
      letter-spacing: -0.3px;
      margin-top: 2px;
      text-shadow: 0 1px 2px rgba(0,0,0,0.15);
    }

    /* 2. Meta Row (Dates & Status Pill) */
    .meta-bar {
      background: #FAF5FF;
      border-bottom: 1px solid #E9D5FF;
      padding: 14px 36px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 14px;
    }

    .meta-item {
      display: flex;
      align-items: baseline;
      gap: 8px;
      font-size: 13px;
    }

    .meta-label {
      color: var(--text-muted);
      font-weight: 600;
      text-transform: uppercase;
      font-size: 11px;
      letter-spacing: 0.5px;
    }

    .meta-value {
      color: var(--text-main);
      font-family: var(--font-body);
      font-weight: 600;
      font-size: 13px;
    }

    /* Status Pills */
    .status-pill {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 5px 14px;
      border-radius: 9999px;
      font-size: 12px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .status-pill::before {
      content: "";
      width: 7px;
      height: 7px;
      border-radius: 50%;
      background: currentColor;
    }

    .status-pill.sent {
      background: #EDE9FE;
      color: #6D28D9;
      border: 1px solid #DDD6FE;
    }

    .status-pill.paid {
      background: #DCFCE7;
      color: #15803D;
      border: 1px solid #BBF7D0;
    }

    .status-pill.overdue {
      background: #FEE2E2;
      color: #B91C1C;
      border: 1px solid #FECACA;
    }

    .status-pill.draft {
      background: #F1F5F9;
      color: #475569;
      border: 1px solid #CBD5E1;
    }

    /* 3. Two Side-by-Side Cards (Bill To & From) */
    .party-cards-container {
      padding: 24px 36px;
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
    }

    .party-card {
      background: var(--card-bg);
      border: 1px solid var(--border-color);
      border-radius: 10px;
      padding: 18px 20px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }

    .party-tag {
      font-size: 11px;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.8px;
      color: var(--primary);
      margin-bottom: 8px;
    }

    .party-header-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      margin-bottom: 8px;
    }

    .party-name {
      font-size: 17px;
      font-weight: 800;
      color: var(--text-main);
      margin-bottom: 2px;
    }

    .issuer-logo {
      max-height: 68px;
      max-width: 170px;
      object-fit: contain;
      border-radius: 8px;
      background: #FFFFFF;
      padding: 4px 8px;
      border: 1px solid var(--border-color);
      box-shadow: 0 2px 6px rgba(0,0,0,0.06);
    }

    .party-company {
      font-size: 13px;
      font-weight: 600;
      color: #334155;
      margin-bottom: 8px;
    }

    .party-details {
      font-size: 12.5px;
      color: var(--text-muted);
      line-height: 1.5;
      margin-bottom: 12px;
    }

    .party-ntn-box {
      margin-top: auto;
      padding-top: 10px;
      border-top: 1px dashed #CBD5E1;
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 12px;
    }

    .ntn-label {
      font-weight: 700;
      color: #475569;
      text-transform: uppercase;
      font-size: 11px;
      letter-spacing: 0.5px;
    }

    .ntn-value {
      font-family: var(--font-body);
      font-weight: 700;
      font-size: 12px;
      color: var(--primary-dark);
      background: #EDE9FE;
      padding: 2px 8px;
      border-radius: 4px;
      letter-spacing: 0.3px;
      border: 1px solid #DDD6FE;
    }

    /* 4. Styled Items Table */
    .items-section {
      padding: 8px 36px 20px;
    }

    .items-table {
      width: 100%;
      border-collapse: separate;
      border-spacing: 0;
      border-radius: 8px;
      overflow: hidden;
      border: 1px solid var(--border-color);
    }

    .items-table thead th {
      background: #1E1B4B;
      color: #F8FAFC;
      padding: 12px 16px;
      font-size: 12px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      border: none;
    }

    .items-table tbody td {
      padding: 14px 16px;
      font-size: 13px;
      border-bottom: 1px solid var(--border-color);
      vertical-align: top;
      background: #FFFFFF;
    }

    .items-table tbody tr:last-child td {
      border-bottom: none;
    }

    .items-table tbody tr:nth-child(even) td {
      background: #FAFAFC;
    }

    .item-title {
      font-weight: 700;
      color: var(--text-main);
      margin-bottom: 3px;
    }

    .item-desc {
      font-size: 12px;
      color: var(--text-muted);
      line-height: 1.4;
    }

    .num-font {
      font-family: var(--font-body);
      font-feature-settings: "tnum" 1, "zero" 1;
      font-variant-numeric: tabular-nums;
      letter-spacing: -0.01em;
    }

    .items-table td.col-qty {
      font-size: 13px;
      font-weight: 500;
      color: #334155;
    }

    .items-table td.col-price {
      font-size: 13px;
      font-weight: 500;
      color: #334155;
    }

    .items-table td.col-total {
      font-size: 13.5px;
      font-weight: 600;
      color: #0F172A;
    }

    /* 5. Totals Box */
    .totals-container {
      padding: 0 36px 24px;
      display: flex;
      justify-content: flex-end;
    }

    .totals-card {
      width: 320px;
      background: var(--card-bg);
      border: 1px solid var(--border-color);
      border-radius: 8px;
      overflow: hidden;
      box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    }

    .totals-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 9px 16px;
      font-size: 13px;
      color: #334155;
      border-bottom: 1px solid #E2E8F0;
    }

    .totals-row .num-font {
      font-size: 13.5px;
      font-weight: 600;
      color: #0F172A;
    }

    .totals-row.subtotal {
      font-weight: 500;
    }

    .totals-row.total-due {
      background: #312E81;
      color: #FFFFFF;
      padding: 12px 16px;
      border-bottom: none;
      align-items: center;
    }

    .totals-row.total-due .total-lbl {
      font-size: 12.5px;
      font-weight: 700;
      letter-spacing: 0.6px;
      text-transform: uppercase;
    }

    .totals-row.total-due .total-val {
      font-size: 16px;
      font-weight: 700;
      letter-spacing: -0.2px;
      color: #FFFFFF;
      text-shadow: none;
    }

    /* Instructions & Notes */
    .notes-section {
      margin: 0 36px 24px;
      padding: 14px 18px;
      background: #F8FAFC;
      border-left: 4px solid var(--primary);
      border-radius: 0 8px 8px 0;
      font-size: 12.5px;
      color: #475569;
    }

    .notes-title {
      font-weight: 700;
      text-transform: uppercase;
      font-size: 10.5px;
      letter-spacing: 0.5px;
      color: var(--primary);
      margin-bottom: 4px;
    }

    /* 6. Thank You Footer */
    .invoice-footer {
      border-top: 1px solid var(--border-color);
      padding: 20px 36px;
      background: #FAFAFC;
      text-align: center;
    }

    .thank-you-text {
      font-size: 15px;
      font-weight: 800;
      color: var(--primary-dark);
      margin-bottom: 3px;
    }

    .thank-you-sub {
      font-size: 11.5px;
      color: var(--text-muted);
    }

    @page {
      size: A4 portrait;
      margin: 10mm 10mm 10mm 10mm;
    }

    @media print {
      *, *::before, *::after {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        color-adjust: exact !important;
      }
      body {
        background: #FFFFFF !important;
        padding: 0 !important;
        margin: 0 !important;
        font-size: 9.5pt !important;
      }
      .no-print, .pay-zone, nav, header, footer, #appNavbar {
        display: none !important;
      }
      main.container {
        max-width: 100% !important;
        width: 100% !important;
        padding: 0 !important;
        margin: 0 !important;
      }
      .invoice-card {
        border: 1px solid #CBD5E1 !important;
        box-shadow: none !important;
        border-radius: 6px !important;
      }
      .invoice-header {
        padding: 18px 24px !important;
        background: linear-gradient(135deg, #4338CA 0%, #6366F1 50%, #7C3AED 100%) !important;
        -webkit-print-color-adjust: exact !important;
      }
      .meta-bar {
        padding: 10px 24px !important;
        background: #FAF5FF !important;
        -webkit-print-color-adjust: exact !important;
      }
      .party-cards-container {
        padding: 16px 24px !important;
        gap: 14px !important;
      }
      .party-card {
        padding: 12px 14px !important;
        background: #F8FAFC !important;
        page-break-inside: avoid !important;
      }
      .items-section {
        padding: 6px 24px 14px !important;
      }
      .items-table thead th {
        background: #1E1B4B !important;
        color: #F8FAFC !important;
        padding: 8px 12px !important;
        font-size: 7.5pt !important;
        -webkit-print-color-adjust: exact !important;
      }
      .items-table tbody td {
        padding: 9px 12px !important;
        font-size: 8.5pt !important;
        page-break-inside: avoid !important;
      }
      .totals-container {
        padding: 0 24px 14px !important;
      }
      .totals-card {
        width: 250px !important;
      }
      .totals-row {
        padding: 6px 12px !important;
        font-size: 8.5pt !important;
      }
      .totals-row.total-due {
        background: #312E81 !important;
        color: #FFFFFF !important;
        padding: 8px 12px !important;
        -webkit-print-color-adjust: exact !important;
      }
      .totals-row.total-due .total-lbl {
        font-size: 8pt !important;
      }
      .totals-row.total-due .total-val {
        font-size: 10pt !important;
      }
      .notes-section, .invoice-footer {
        page-break-inside: avoid !important;
      }
    }
  </style>
</head>
<body style="background:var(--bg)">

<?php if (!$publicMode): ?>
<?php require_once __DIR__ . '/includes/header.php'; ?>
<?php endif; ?>

<main class="container py-4" style="max-width:920px">

  <?php if (!$publicMode): ?>
  <?php showFlash(); ?>

  <!-- ── Owner Toolbar ─────────────────────────────────────── -->
  <div class="d-flex align-items-center gap-2 mb-4 flex-wrap no-print">
    <a href="<?= APP_URL ?>/invoices.php" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left me-1"></i>Back
    </a>
    <a href="<?= APP_URL ?>/invoice_form.php?id=<?= $invoice['id'] ?>" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-pencil me-1"></i>Edit
    </a>

    <!-- Duplicate -->
    <form method="POST" action="<?= APP_URL ?>/duplicate_invoice.php" class="d-inline">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="invoice_id" value="<?= $invoice['id'] ?>">
      <button type="submit" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-copy me-1"></i>Duplicate
      </button>
    </form>

    <!-- WhatsApp Share -->
    <?php if ($isPaid): ?>
    <a href="<?= e($waReceiptUrl) ?>" target="_blank" rel="noopener" class="btn btn-wa btn-sm">
      <i class="bi bi-whatsapp me-1"></i>Send Receipt on WhatsApp
    </a>
    <?php else: ?>
    <a href="<?= e($waInvoiceUrl) ?>" target="_blank" rel="noopener" class="btn btn-wa btn-sm">
      <i class="bi bi-whatsapp me-1"></i>Send via WhatsApp
    </a>
    <?php endif; ?>

    <!-- Email client -->
    <form method="POST" action="" class="d-inline">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="send_email" value="1">
      <button type="submit" class="btn btn-outline-info btn-sm">
        <i class="bi bi-envelope me-1"></i>Email Client
      </button>
    </form>

    <!-- Mark paid -->
    <?php if ($invoice['status'] !== 'paid'): ?>
    <form method="POST" action="" class="d-inline">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="mark_paid" value="1">
      <button type="submit" class="btn btn-outline-success btn-sm">
        <i class="bi bi-check2-circle me-1"></i>Mark as Paid
      </button>
    </form>
    <?php endif; ?>

    <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()">
      <i class="bi bi-printer me-1"></i>Print / PDF
    </button>

    <?php if ($invoice['public_token']): ?>
    <button id="copyLinkBtn" type="button" class="btn btn-outline-secondary btn-sm"
            onclick="copyLink('<?= e($publicLink) ?>')">
      <i class="bi bi-link-45deg me-1"></i>Copy Client Link
    </button>
    <?php endif; ?>

    <div class="ms-auto"><?= statusBadge($invoice['status']) ?></div>
  </div>

  <!-- ── OWNER MANUAL APPROVAL BANNER ──────────────────────── -->
  <?php if ($invoice['manual_payment_status'] === 'submitted' && !$isPaid): ?>
  <div class="alert alert-warning mb-4 shadow-sm border-2 border-warning no-print">
    <div class="d-flex align-items-start justify-content-between flex-wrap gap-2">
      <div>
        <h5 class="alert-heading mb-1 fw-bold">
          <i class="bi bi-exclamation-diamond-fill me-2 text-warning"></i>
          Client Submitted Payment Proof (Action Required)
        </h5>
        <div class="small mt-2" style="line-height:1.7">
          <strong>Method:</strong> <?= e($invoice['manual_payment_method'] ?: 'Direct Bank Transfer') ?> &nbsp;|&nbsp;
          <strong>Reference / Trx ID:</strong> <span class="badge bg-dark font-monospace"><?= e($invoice['manual_payment_ref']) ?></span> &nbsp;|&nbsp;
          <strong>Date:</strong> <?= date('M j, Y h:i A', strtotime($invoice['manual_payment_at'] ?: 'now')) ?>
        </div>
        <?php if (!empty($invoice['manual_payment_notes'])): ?>
        <div class="small mt-1 text-muted"><strong>Client Note:</strong> <?= e($invoice['manual_payment_notes']) ?></div>
        <?php endif; ?>
        <?php if (!empty($invoice['manual_payment_receipt'])): ?>
        <div class="mt-2">
          <a href="<?= APP_URL ?>/uploads/<?= e($invoice['manual_payment_receipt']) ?>" target="_blank" class="btn btn-sm btn-outline-dark">
            <i class="bi bi-file-earmark-image me-1"></i>View Uploaded Receipt
          </a>
        </div>
        <?php endif; ?>
      </div>
      <div class="d-flex gap-2 align-items-center mt-2">
        <form method="POST" action="<?= APP_URL ?>/approve_payment.php" class="d-inline">
          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="invoice_id" value="<?= $invoice['id'] ?>">
          <input type="hidden" name="action" value="approve">
          <button type="submit" class="btn btn-success fw-bold" onclick="return confirm('Approve this payment and mark invoice as PAID?')">
            <i class="bi bi-check-circle-fill me-1"></i>Approve Payment
          </button>
        </form>
        <form method="POST" action="<?= APP_URL ?>/approve_payment.php" class="d-inline">
          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="invoice_id" value="<?= $invoice['id'] ?>">
          <input type="hidden" name="action" value="reject">
          <button type="submit" class="btn btn-outline-danger btn-sm" onclick="return confirm('Reject this payment proof?')">
            <i class="bi bi-x-circle me-1"></i>Reject
          </button>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <?php else: ?>
  <!-- ── Public Toolbar ────────────────────────────────────── -->
  <div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="<?= APP_URL ?>/" class="brand-logo text-decoration-none">
      <span class="brand-icon brand-icon-sm"><i class="bi bi-lightning-fill"></i></span>
      <span class="brand-text"><?= APP_NAME ?></span>
    </a>
    <div class="d-flex gap-2">
      <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()">
        <i class="bi bi-printer me-1"></i>Save PDF
      </button>
    </div>
  </div>

  <!-- Payment status message -->
  <?php if ($msgKey && isset($msgMap[$msgKey])): ?>
  <?php [$alertType, $alertMsg] = $msgMap[$msgKey]; ?>
  <div class="alert alert-<?= $alertType ?> mb-3 no-print">
    <i class="bi bi-info-circle-fill me-2"></i><?= e($alertMsg) ?>
  </div>
  <?php endif; ?>

  <!-- ── BIG PAY NOW SECTION (public only) ─────────────────── -->
  <?php if (!$isPaid): ?>

  <?php if ($invoice['manual_payment_status'] === 'submitted'): ?>
  <div class="alert alert-info mb-3 no-print shadow-sm" style="border-left:5px solid #0284C7">
    <div class="d-flex align-items-center">
      <i class="bi bi-clock-history fs-3 text-info me-3"></i>
      <div>
        <h6 class="alert-heading mb-1 fw-bold">Payment Proof Submitted &amp; Pending Verification</h6>
        <p class="mb-0 small text-muted">
          Your payment proof (Ref: <strong><?= e($invoice['manual_payment_ref']) ?></strong>) has been received. Our team will verify it and confirm your invoice shortly. Thank you!
        </p>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <?php else: ?>
  <!-- Invoice is PAID -->
  <div class="alert alert-success mb-3 no-print shadow-sm" style="border-left:4px solid var(--accent)">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <i class="bi bi-check-circle-fill me-2 text-success fs-5"></i>
        <strong>This invoice has been paid.</strong>
        <?php if ($invoice['paid_at']): ?>
        Payment received on <?= date('M j, Y', strtotime($invoice['paid_at'])) ?>.
        <?php endif; ?>
      </div>
      <a href="<?= e($waReceiptUrl) ?>" target="_blank" rel="noopener" class="btn btn-wa btn-sm">
        <i class="bi bi-whatsapp me-1"></i>Share Receipt on WhatsApp
      </a>
    </div>
  </div>
  <?php endif; ?>
  <?php endif; ?>


  <!-- ── Top Controls for Public Viewers (Print Button) ────────── -->
  <?php if ($publicMode): ?>
  <div class="d-flex justify-content-end mb-3 no-print">
    <button class="btn btn-dark btn-sm fw-bold d-inline-flex align-items-center gap-1 shadow-sm" onclick="window.print()">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
        <polyline points="6 9 6 2 18 2 18 9"></polyline>
        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
        <rect x="6" y="14" width="12" height="8"></rect>
      </svg>
      Print / Save PDF
    </button>
  </div>
  <?php endif; ?>

  <!-- ── Main Invoice Document Card ────────────────────────────── -->
  <div class="invoice-card">

    <!-- 1. Gradient Purple Header Bar -->
    <div class="invoice-header">
      <div>
        <div class="brand-title">
          <svg viewBox="0 0 24 24"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
          <?= APP_NAME ?>
        </div>
        <div class="brand-tagline">Smart Invoicing &amp; Billing Platform</div>
      </div>
      <div class="header-invoice-info">
        <div class="invoice-main-label">Tax Invoice</div>
        <div class="invoice-number-badge">#<?= e($invoice['invoice_number']) ?></div>
      </div>
    </div>

    <!-- 2. Meta Bar (Invoice Date, Due Date, Payment Status Pill, Type) -->
    <div class="meta-bar">
      <div class="meta-item">
        <span class="meta-label">Invoice Date:</span>
        <span class="meta-value"><?= date('M j, Y', strtotime($invoice['invoice_date'])) ?></span>
      </div>
      <div class="meta-item">
        <span class="meta-label">Due Date:</span>
        <span class="meta-value"><?= date('M j, Y', strtotime($invoice['due_date'])) ?></span>
      </div>
      <div class="meta-item">
        <span class="meta-label">Type:</span>
        <span class="badge" style="background:#EDE9FE;color:#4338CA;border:1px solid #C7D2FE;font-size:11px;font-weight:700;padding:4px 8px;border-radius:4px">
          <?= e($invoiceType) ?> &bull; <?= e($buyerType) ?>
        </span>
      </div>
      <div class="meta-item">
        <span class="meta-label">Status:</span>
        <span class="status-pill <?= e($statusClass) ?>">
          <?= e($statusText) ?>
        </span>
      </div>
    </div>

    <!-- 3. Two Side-by-Side Cards (Bill To & From) with NTN Field -->
    <div class="party-cards-container">

      <!-- Bill To Card -->
      <div class="party-card">
        <div>
          <div class="party-tag">Bill To / Customer</div>
          <div class="party-name"><?= e($client['name'] ?? 'Customer') ?></div>
          <?php if (!empty($client['company'])): ?>
          <div class="party-company"><?= e($client['company']) ?></div>
          <?php endif; ?>
          <div class="party-details">
            <?php if (!empty($client['address'])): ?>
            <div><?= nl2br(e($client['address'])) ?></div>
            <?php endif; ?>
            <?php if (!empty($client['city']) || !empty($client['country'])): ?>
            <div><?= e(implode(', ', array_filter([$client['city'] ?? '', $client['country'] ?? '']))) ?></div>
            <?php endif; ?>
            <?php if (!empty($client['email'])): ?>
            <div>Email: <?= e($client['email']) ?></div>
            <?php endif; ?>
            <?php if (!empty($client['phone'])): ?>
            <div>Phone: <?= e($client['phone']) ?></div>
            <?php endif; ?>
          </div>
        </div>
        <!-- Client NTN & STRN Field -->
        <div class="party-ntn-box">
          <span class="ntn-label">NTN:</span>
          <span class="ntn-value"><?= !empty($clientNtn) ? e($clientNtn) : 'N/A' ?></span>
          <?php if (!empty($clientStrn)): ?>
          <span class="ntn-label ms-2">STRN:</span>
          <span class="ntn-value"><?= e($clientStrn) ?></span>
          <?php endif; ?>
        </div>
      </div>

      <!-- From / Issued By Card -->
      <div class="party-card">
        <div>
          <div class="party-tag">From / Issued By</div>
          <div class="party-header-row">
            <div>
              <div class="party-name"><?= e($companyName) ?></div>
            </div>
            <?php if (!empty($logoPath) && file_exists(UPLOADS_DIR . $logoPath)): ?>
            <div>
              <img src="<?= UPLOADS_URL . e($logoPath) ?>" alt="<?= e($companyName) ?> Logo" class="issuer-logo">
            </div>
            <?php endif; ?>
          </div>
          <div class="party-details">
            <?php if (!empty($companyAddress)): ?>
            <div><?= nl2br(e($companyAddress)) ?></div>
            <?php endif; ?>
            <?php if (!empty($companyCity) || !empty($companyCountry)): ?>
            <div><?= e(implode(', ', array_filter([$companyCity, $companyCountry]))) ?></div>
            <?php endif; ?>
            <?php if (!empty($companyEmail)): ?>
            <div>Email: <?= e($companyEmail) ?></div>
            <?php endif; ?>
            <?php if (!empty($companyPhone)): ?>
            <div>Phone: <?= e($companyPhone) ?></div>
            <?php endif; ?>
          </div>
        </div>
        <!-- Issuer NTN & STRN Field -->
        <div class="party-ntn-box">
          <span class="ntn-label">NTN:</span>
          <span class="ntn-value"><?= !empty($issuerNtn) ? e($issuerNtn) : 'N/A' ?></span>
          <?php if (!empty($issuerStrn)): ?>
          <span class="ntn-label ms-2">STRN:</span>
          <span class="ntn-value"><?= e($issuerStrn) ?></span>
          <?php endif; ?>
        </div>
      </div>

    </div>

    <!-- 4. Styled Items Table -->
    <div class="items-section">
      <table class="items-table">
        <thead>
          <tr>
            <th style="width: 50%;">Item &amp; Description</th>
            <th class="text-center" style="width: 12%;">Qty</th>
            <th class="text-right" style="width: 18%;">Unit Price</th>
            <th class="text-right" style="width: 20%;">Total Amount</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $item): ?>
          <tr>
            <td>
              <div class="item-title"><?= e($item['description']) ?></div>
            </td>
            <td class="text-center num-font col-qty">
              <?= rtrim(rtrim(number_format((float)$item['quantity'], 2), '0'), '.') ?>
            </td>
            <td class="text-right num-font col-price">
              <?= fmtMoney((float)$item['unit_price'], $invoice['currency']) ?>
            </td>
            <td class="text-right num-font col-total">
              <?= fmtMoney((float)$item['total'], $invoice['currency']) ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- 5. Totals Box -->
    <div class="totals-container">
      <div class="totals-card">
        <div class="totals-row subtotal">
          <span>Subtotal</span>
          <span class="num-font totals-val"><?= fmtMoney((float)$invoice['subtotal'], $invoice['currency']) ?></span>
        </div>
        <?php if ((float)$invoice['discount_amount'] > 0): ?>
        <div class="totals-row">
          <span class="text-danger">
            Discount
            <?php if ($invoice['discount_type'] === 'percent'): ?>
            (<?= rtrim(rtrim(number_format((float)$invoice['discount_value'], 2), '0'), '.') ?>%)
            <?php endif; ?>
          </span>
          <span class="num-font totals-val text-danger">− <?= fmtMoney((float)$invoice['discount_amount'], $invoice['currency']) ?></span>
        </div>
        <?php endif; ?>
        <?php if ((float)$invoice['tax_rate'] > 0): ?>
        <div class="totals-row">
          <span>Sales Tax / GST (<?= rtrim(rtrim(number_format((float)$invoice['tax_rate'], 2), '0'), '.') ?>%)</span>
          <span class="num-font totals-val"><?= fmtMoney((float)$invoice['tax_amount'], $invoice['currency']) ?></span>
        </div>
        <?php endif; ?>
        <div class="totals-row total-due">
          <span class="total-lbl">TOTAL INVOICE</span>
          <span class="num-font total-val"><?= fmtMoney((float)$invoice['total'], $invoice['currency']) ?></span>
        </div>
        <?php if ($whtRate > 0): ?>
        <div class="totals-row" style="background:#FFFBEB;border-bottom:1px solid #FDE68A;">
          <span style="color:#B45309;font-weight:600;">
            <i class="bi bi-shield-minus me-1"></i> Less: WHT (Sec 153) <?= rtrim(rtrim(number_format($whtRate, 2), '0'), '.') ?>%
          </span>
          <span class="num-font totals-val" style="color:#B45309;font-weight:700;">− <?= fmtMoney($whtAmount, $invoice['currency']) ?></span>
        </div>
        <div class="totals-row" style="background:#065F46;color:#fff;padding:12px 16px;">
          <span style="font-size:12.5px;font-weight:700;letter-spacing:0.6px;text-transform:uppercase;">NET PAYABLE (AFTER WHT)</span>
          <span class="num-font totals-val" style="font-size:16px;font-weight:700;color:#fff;"><?= fmtMoney($netPayable, $invoice['currency']) ?></span>
        </div>
        <?php endif; ?>
        <?php
        $amtPaid = (float)($invoice['amount_paid'] ?? 0);
        if ($amtPaid > 0 && $invoice['status'] !== 'paid'):
            $baseTot = ($whtRate > 0 && $netPayable > 0) ? $netPayable : (float)$invoice['total'];
            $remainingDue = max(0.0, round($baseTot - $amtPaid, 2));
        ?>
        <div class="totals-row" style="background:#ECFDF5;border-bottom:1px solid #A7F3D0;">
          <span style="color:#047857;font-weight:600;">
            <i class="bi bi-check2-circle me-1"></i> Amount Paid So Far
          </span>
          <span class="num-font totals-val" style="color:#047857;font-weight:700;">− <?= fmtMoney($amtPaid, $invoice['currency']) ?></span>
        </div>
        <div class="totals-row" style="background:#B91C1C;color:#fff;padding:12px 16px;">
          <span style="font-size:12.5px;font-weight:700;letter-spacing:0.6px;text-transform:uppercase;">BALANCE REMAINING DUE</span>
          <span class="num-font totals-val" style="font-size:16px;font-weight:700;color:#fff;"><?= fmtMoney($remainingDue, $invoice['currency']) ?></span>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Payment Information Cards (Instructions for unpaid invoices) -->
    <?php
    $hasPayoneer = !empty($invoice['payoneer_email']);
    $hasBankName = !empty($invoice['bank_name']);
    $hasBankAcc  = !empty($invoice['bank_account']);
    $hasBankIban = !empty($invoice['bank_iban']);
    $hasJazzcash = !empty($jazzcashNo);
    $hasEasypaisa= !empty($easypaisaNo);
    $hasPayInfo  = $hasPayoneer || $hasBankName || $hasBankAcc || $hasBankIban || $hasJazzcash || $hasEasypaisa;
    ?>
    <?php if ($hasPayInfo && $invoice['status'] !== 'paid'): ?>
    <div class="notes-section" style="background:#F8FAFC;border-left-color:#4F46E5;margin-bottom:20px;">
      <div class="notes-title" style="font-size:12px;margin-bottom:10px;">
        <i class="bi bi-credit-card-2-front-fill me-1"></i> Payment Instructions &amp; Bank Details
      </div>
      <div class="row g-3">
        <?php if ($hasBankName || $hasBankAcc || $hasBankIban): ?>
        <div class="col-12 col-md-6">
          <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #E2E8F0;">
            <strong style="color:#1E1B4B;font-size:12px;"><i class="bi bi-bank2 me-1"></i> Direct Bank Transfer</strong>
            <div style="font-size:11.5px;margin-top:6px;line-height:1.6;">
              <?php if ($hasBankName): ?><div>Bank: <strong><?= e($invoice['bank_name']) ?></strong></div><?php endif; ?>
              <?php if ($hasBankAcc): ?><div>Account: <strong><?= e($invoice['bank_account']) ?></strong></div><?php endif; ?>
              <?php if ($hasBankIban): ?><div>IBAN: <strong style="font-family:var(--font-mono)"><?= e($invoice['bank_iban']) ?></strong></div><?php endif; ?>
            </div>
          </div>
        </div>
        <?php endif; ?>
        <?php if ($hasJazzcash || $hasEasypaisa): ?>
        <div class="col-12 col-md-6">
          <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #E2E8F0;">
            <strong style="color:#1E1B4B;font-size:12px;"><i class="bi bi-phone-fill me-1"></i> Mobile Wallets (Pakistan)</strong>
            <div style="font-size:11.5px;margin-top:6px;line-height:1.6;">
              <?php if ($hasJazzcash): ?><div>JazzCash: <strong class="text-danger font-monospace"><?= e($jazzcashNo) ?></strong> <?= $jazzcashTitle ? '(' . e($jazzcashTitle) . ')' : '' ?></div><?php endif; ?>
              <?php if ($hasEasypaisa): ?><div>Easypaisa: <strong class="text-success font-monospace"><?= e($easypaisaNo) ?></strong> <?= $easypaisaTitle ? '(' . e($easypaisaTitle) . ')' : '' ?></div><?php endif; ?>
            </div>
          </div>
        </div>
        <?php endif; ?>
        <?php if ($hasPayoneer): ?>
        <div class="col-12 col-md-6">
          <div style="background:#fff;padding:12px;border-radius:6px;border:1px solid #E2E8F0;">
            <strong style="color:#1E1B4B;font-size:12px;"><i class="bi bi-globe2 me-1"></i> Payoneer (USD/EUR/GBP)</strong>
            <div style="font-size:11.5px;margin-top:6px;">
              Pay to: <strong class="font-monospace text-primary"><?= e($invoice['payoneer_email']) ?></strong>
            </div>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <!-- Public client proof submission toggle -->
      <?php if ($publicMode && $invoice['manual_payment_status'] !== 'submitted'): ?>
      <div class="mt-3 text-end no-print">
        <button class="btn btn-sm btn-outline-primary fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#proofBox" aria-expanded="false">
          <i class="bi bi-upload me-1"></i>Paid via Bank/Wallet? Submit Reference or Receipt
        </button>
      </div>
      <div class="collapse mt-2 no-print" id="proofBox">
        <div style="background:#fff;border:1.5px dashed #CBD5E1;border-radius:8px;padding:14px;">
          <form method="POST" action="<?= APP_URL ?>/submit_manual_payment.php" enctype="multipart/form-data">
            <input type="hidden" name="token" value="<?= e($invoice['public_token']) ?>">
            <div class="row g-2 align-items-end">
              <div class="col-12 col-md-4">
                <label class="form-label small fw-bold mb-1">Method Used</label>
                <select name="payment_method" class="form-select form-select-sm" required>
                  <?php if (!empty($invoice['bank_name'])): ?><option value="Bank Transfer (<?= e($invoice['bank_name']) ?>)">Bank Transfer (<?= e($invoice['bank_name']) ?>)</option><?php endif; ?>
                  <?php if (!empty($jazzcashNo)): ?><option value="JazzCash">JazzCash (<?= e($jazzcashNo) ?>)</option><?php endif; ?>
                  <?php if (!empty($easypaisaNo)): ?><option value="Easypaisa">Easypaisa (<?= e($easypaisaNo) ?>)</option><?php endif; ?>
                  <?php if (!empty($payoneerEmail)): ?><option value="Payoneer">Payoneer (<?= e($payoneerEmail) ?>)</option><?php endif; ?>
                  <option value="Other Bank Transfer">Other Bank Transfer</option>
                </select>
              </div>
              <div class="col-12 col-md-4">
                <label class="form-label small fw-bold mb-1">Trx ID / Ref # <span class="text-danger">*</span></label>
                <input type="text" name="payment_ref" class="form-control form-control-sm" placeholder="e.g. 9876543210" required>
              </div>
              <div class="col-12 col-md-4">
                <label class="form-label small fw-bold mb-1">Receipt Screenshot (Optional)</label>
                <input type="file" name="receipt" class="form-control form-control-sm" accept="image/*,.pdf">
              </div>
              <div class="col-12 mt-2 text-end">
                <button type="submit" class="btn btn-primary btn-sm fw-bold">
                  <i class="bi bi-check2-circle me-1"></i>Confirm &amp; Submit Proof
                </button>
              </div>
            </div>
          </form>
        </div>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Notes / Terms -->
    <?php if (!empty($invoice['notes'])): ?>
    <div class="notes-section">
      <div class="notes-title">Notes / Payment Terms</div>
      <div><?= nl2br(e($invoice['notes'])) ?></div>
    </div>
    <?php endif; ?>

    <!-- PSEB Tax Exemption Note (If registered & foreign currency) -->
    <?php if ($isPseb && $invoice['currency'] !== 'PKR'): ?>
    <div class="notes-section" style="border-left-color:#059669;background:#ECFDF5;">
      <div class="notes-title" style="color:#059669;">
        <i class="bi bi-shield-check me-1"></i> PSEB Export Compliance Note (Section 154A)
      </div>
      <div style="font-size:11.5px;color:#065F46;">
        This invoice represents IT / ITeS export services rendered by a PSEB registered entity. In accordance with the Income Tax Ordinance 2001 (Section 154A), foreign exchange remittances received through official banking channels are subject to a final tax rate of 0.25%.
      </div>
    </div>
    <?php endif; ?>

    <!-- 6. Thank You Footer -->
    <div class="invoice-footer">
      <div class="thank-you-text">Thank you for your business!</div>
      <div class="thank-you-sub">For questions or inquiries regarding this invoice, please contact <?= e($companyEmail ?: $companyName) ?></div>
    </div>

  </div><!-- /.invoice-card -->

  <?php if ($publicMode): ?>
  <div class="text-center mt-4 no-print">
    <p class="text-muted small">
      Invoice powered by
      <a href="<?= APP_URL ?>" class="footer-link fw-semibold"><?= APP_NAME ?></a>
      — Create your free invoice account today.
    </p>
  </div>
  <?php endif; ?>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/app.js"></script>

<?php if (!$publicMode): ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php else: ?>
</body>
</html>
<?php endif; ?>
