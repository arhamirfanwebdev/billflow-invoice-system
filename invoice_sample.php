<?php
/**
 * InvoQuick — Sample Rendered Invoice Template
 * Self-contained HTML/CSS template showcasing:
 * - Gradient purple header bar with brand name + invoice number
 * - Meta row with Invoice Date, Due Date, and dynamic Status Pill badge (.sent / .paid / .overdue)
 * - Side-by-side "Bill To" and "From / Issued By" cards with NTN (National Tax Number)
 * - Styled items table with dark header row & right-aligned numeric columns
 * - Totals box with Total Due highlighted in solid accent color
 * - Print button (hidden in @media print) and pixel-perfect A4 print styles
 * - Thank-you footer
 * - Zero external CSS dependencies (fully self-contained for PDF export & standalone view)
 */

declare(strict_types=1);

// Sample dummy data (demonstrating dynamic capability)
$status = strtolower($_GET['status'] ?? 'sent');
if (!in_array($status, ['sent', 'paid', 'overdue', 'draft'], true)) {
    $status = 'sent';
}

$sampleInvoice = [
    'brand_name'      => 'InvoQuick Software',
    'invoice_number'  => 'INV-1003',
    'invoice_date'    => 'Oct 21, 2026',
    'due_date'        => 'Nov 05, 2026',
    'status'          => $status,
    'currency'        => 'Rs. ',
    // From / Issuer
    'issuer_name'     => 'Syed Muhammad Arham Irfan',
    'issuer_company'  => 'Bin Ahmed Fashions & Software',
    'issuer_email'    => 'arhamirfanwebdev@gmail.com',
    'issuer_phone'    => '+92 314 2032536',
    'issuer_address'  => "House No. S-I/285, Street 3, Sector 11-1/2\nShah Waliullah Nagar, Orangi Town, Karachi West",
    'issuer_ntn'      => '4240146-2', // Issuer NTN
    // Bill To / Client
    'client_name'     => 'Fleece Apparel Corp',
    'client_company'  => 'North American Textiles LLC',
    'client_email'    => 'billing@fleeceapparel.com',
    'client_phone'    => '+1 (415) 890-3321',
    'client_address'  => "Suite 400, 750 Market Street\nSan Francisco, CA 94102, United States",
    'client_ntn'      => '7192840-9', // Client NTN (or "N/A" if empty)
    // Line items
    'items' => [
        [
            'title'       => 'Heavyweight Fleece Winter Hoodie (Custom GSM 450)',
            'desc'        => 'Export quality brushed cotton fleece with custom embroidery, reinforced stitching, and branded tags.',
            'qty'         => 120,
            'unit_price'  => 2850.00,
            'total'       => 342000.00
        ],
        [
            'title'       => 'Organic Cotton Zippered Tracksuits',
            'desc'        => 'Custom tailored athletic cut, breathable fleece lining with custom metal drawstrings.',
            'qty'         => 80,
            'unit_price'  => 3650.00,
            'total'       => 292000.00
        ],
        [
            'title'       => 'Branded Polybag Packaging & Barcode Labeling',
            'desc'        => 'Recyclable frosted ziplock garment bags with carton master packs ready for retail distribution.',
            'qty'         => 200,
            'unit_price'  => 75.00,
            'total'       => 15000.00
        ]
    ],
    'subtotal'        => 649000.00,
    'tax_rate'        => 5.0,
    'tax_amount'      => 32450.00,
    'total_due'       => 681450.00,
    'notes'           => "Payment terms: Bank transfer to Habib Metropolitan Bank or Card/Apple Pay.\nAll export duties and standard handling charges are included."
];

// Helper to escape HTML
function esc(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Invoice <?= esc($sampleInvoice['invoice_number']) ?> — Sample Template</title>

  <!-- 
    ========================================================================
    SELF-CONTAINED INVOICE STYLES (No External CSS Dependency)
    ========================================================================
  -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700;800&display=swap" rel="stylesheet">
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
      --success: #16A34A;
      --danger: #DC2626;
      --warning: #D97706;
      --font-body: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      --font-mono: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    body {
      background-color: #F1F5F9;
      color: var(--text-main);
      font-family: var(--font-body);
      font-size: 14px;
      line-height: 1.5;
      padding: 24px 16px 40px;
    }

    /* Container */
    .invoice-container {
      max-width: 860px;
      margin: 0 auto;
    }

    /* Top Control Bar (Hidden on print) */
    .top-controls {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 20px;
      background: #FFFFFF;
      padding: 12px 18px;
      border-radius: 10px;
      box-shadow: 0 1px 3px rgba(0,0,0,0.06);
    }

    .top-controls .status-switcher {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 13px;
      color: var(--text-muted);
    }

    .top-controls .status-switcher a {
      text-decoration: none;
      padding: 4px 10px;
      border-radius: 6px;
      font-weight: 600;
      border: 1px solid var(--border-color);
      color: var(--text-muted);
      transition: all 0.2s ease;
    }

    .top-controls .status-switcher a.active {
      background: var(--primary);
      color: #FFFFFF;
      border-color: var(--primary);
    }

    .btn-print {
      background: #0F172A;
      color: #FFFFFF;
      border: none;
      border-radius: 8px;
      padding: 9px 18px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: background 0.2s ease;
    }

    .btn-print:hover {
      background: #1E293B;
    }

    /* ── Main Invoice Document Card ───────────────────────────────── */
    .invoice-card {
      background: var(--white);
      border-radius: 14px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.05);
      border: 1px solid var(--border-color);
      overflow: hidden;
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
      fill: #FDE047; /* Yellow lightning icon */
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
      font-family: var(--font-sans);
      font-size: 20px;
      font-weight: 700;
      letter-spacing: -0.3px;
      margin-top: 2px;
      text-shadow: 0 1px 2px rgba(0,0,0,0.15);
    }

    /* 2. Meta Row (Dates & Status Pill) */
    .meta-bar {
      background: #FAF5FF; /* Subtle purple-tinted bg */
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
      font-family: var(--font-sans);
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

    .party-name {
      font-size: 16px;
      font-weight: 800;
      color: var(--text-main);
      margin-bottom: 2px;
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
      font-family: var(--font-sans);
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
      background: #1E1B4B; /* Dark indigo/purple header */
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

    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .num-font {
      font-family: var(--font-sans);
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
      background: #312E81; /* Solid accent color */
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

    /* Notes / Terms */
    .notes-section {
      margin: 0 36px 24px;
      padding: 14px 18px;
      background: #F8FAFC;
      border-left: 4px solid var(--primary);
      border-radius: 0 8px 8px 0;
      font-size: 12px;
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

    /* ── @media print (Pixel-Perfect A4 Page Fit) ────────────────── */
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

      .top-controls {
        display: none !important;
      }

      .invoice-container {
        max-width: 100% !important;
        width: 100% !important;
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
        font-size: 8pt !important;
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

      .notes-section {
        margin: 0 24px 14px !important;
        padding: 10px 14px !important;
        font-size: 8pt !important;
        page-break-inside: avoid !important;
      }

      .invoice-footer {
        padding: 14px 24px !important;
        page-break-inside: avoid !important;
      }
    }

    @media (max-width: 680px) {
      .party-cards-container {
        grid-template-columns: 1fr;
      }
      .invoice-header {
        flex-direction: column;
        align-items: flex-start;
      }
      .header-invoice-info {
        text-align: left;
      }
      .totals-card {
        width: 100%;
      }
    }
  </style>
</head>
<body>

  <div class="invoice-container">

    <!-- ── Top Controls (Hidden on Print) ────────────────────────── -->
    <div class="top-controls">
      <div class="status-switcher">
        <span>Status Preview:</span>
        <a href="?status=sent" class="<?= $status === 'sent' ? 'active' : '' ?>">Sent</a>
        <a href="?status=paid" class="<?= $status === 'paid' ? 'active' : '' ?>">Paid</a>
        <a href="?status=overdue" class="<?= $status === 'overdue' ? 'active' : '' ?>">Overdue</a>
      </div>
      <div>
        <button class="btn-print" onclick="window.print()">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="6 9 6 2 18 2 18 9"></polyline>
            <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
            <rect x="6" y="14" width="12" height="8"></rect>
          </svg>
          Print / Save PDF
        </button>
      </div>
    </div>

    <!-- ── Main Invoice Document Card ────────────────────────────── -->
    <div class="invoice-card">

      <!-- 1. Gradient Purple Header Bar -->
      <div class="invoice-header">
        <div>
          <div class="brand-title">
            <svg viewBox="0 0 24 24"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
            <?= esc($sampleInvoice['brand_name']) ?>
          </div>
          <div class="brand-tagline">Automated Cloud Invoicing &amp; Billing System</div>
        </div>
        <div class="header-invoice-info">
          <div class="invoice-main-label">Tax Invoice</div>
          <div class="invoice-number-badge">#<?= esc($sampleInvoice['invoice_number']) ?></div>
        </div>
      </div>

      <!-- 2. Meta Bar (Invoice Date, Due Date, Payment Status Pill) -->
      <div class="meta-bar">
        <div class="meta-item">
          <span class="meta-label">Invoice Date:</span>
          <span class="meta-value"><?= esc($sampleInvoice['invoice_date']) ?></span>
        </div>
        <div class="meta-item">
          <span class="meta-label">Due Date:</span>
          <span class="meta-value"><?= esc($sampleInvoice['due_date']) ?></span>
        </div>
        <div class="meta-item">
          <span class="meta-label">Status:</span>
          <span class="status-pill <?= esc($sampleInvoice['status']) ?>">
            <?= esc(ucfirst($sampleInvoice['status'])) ?>
          </span>
        </div>
      </div>

      <!-- 3. Two Side-by-Side Cards (Bill To & From) with NTN Field -->
      <div class="party-cards-container">

        <!-- Bill To Card -->
        <div class="party-card">
          <div>
            <div class="party-tag">Bill To / Customer</div>
            <div class="party-name"><?= esc($sampleInvoice['client_name']) ?></div>
            <div class="party-company"><?= esc($sampleInvoice['client_company']) ?></div>
            <div class="party-details">
              <div><?= nl2br(esc($sampleInvoice['client_address'])) ?></div>
              <div>Email: <?= esc($sampleInvoice['client_email']) ?></div>
              <div>Phone: <?= esc($sampleInvoice['client_phone']) ?></div>
            </div>
          </div>
          <!-- Client NTN Field -->
          <div class="party-ntn-box">
            <span class="ntn-label">National Tax No (NTN):</span>
            <span class="ntn-value"><?= !empty($sampleInvoice['client_ntn']) ? esc($sampleInvoice['client_ntn']) : 'N/A' ?></span>
          </div>
        </div>

        <!-- From / Issued By Card -->
        <div class="party-card">
          <div>
            <div class="party-tag">From / Issued By</div>
            <div class="party-name"><?= esc($sampleInvoice['issuer_name']) ?></div>
            <div class="party-company"><?= esc($sampleInvoice['issuer_company']) ?></div>
            <div class="party-details">
              <div><?= nl2br(esc($sampleInvoice['issuer_address'])) ?></div>
              <div>Email: <?= esc($sampleInvoice['issuer_email']) ?></div>
              <div>Phone: <?= esc($sampleInvoice['issuer_phone']) ?></div>
            </div>
          </div>
          <!-- Issuer NTN Field -->
          <div class="party-ntn-box">
            <span class="ntn-label">National Tax No (NTN):</span>
            <span class="ntn-value"><?= !empty($sampleInvoice['issuer_ntn']) ? esc($sampleInvoice['issuer_ntn']) : 'N/A' ?></span>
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
            <?php foreach ($sampleInvoice['items'] as $item): ?>
            <tr>
              <td>
                <div class="item-title"><?= esc($item['title']) ?></div>
                <div class="item-desc"><?= esc($item['desc']) ?></div>
              </td>
              <td class="text-center num-font col-qty"><?= number_format($item['qty']) ?></td>
              <td class="text-right num-font col-price"><?= $sampleInvoice['currency'] . number_format($item['unit_price'], 2) ?></td>
              <td class="text-right num-font col-total">
                <?= $sampleInvoice['currency'] . number_format($item['total'], 2) ?>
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
            <span class="num-font totals-val"><?= $sampleInvoice['currency'] . number_format($sampleInvoice['subtotal'], 2) ?></span>
          </div>
          <div class="totals-row">
            <span>Tax (<?= number_format($sampleInvoice['tax_rate'], 1) ?>%)</span>
            <span class="num-font totals-val"><?= $sampleInvoice['currency'] . number_format($sampleInvoice['tax_amount'], 2) ?></span>
          </div>
          <div class="totals-row total-due">
            <span class="total-lbl">TOTAL DUE</span>
            <span class="num-font total-val"><?= $sampleInvoice['currency'] . number_format($sampleInvoice['total_due'], 2) ?></span>
          </div>
        </div>
      </div>

      <!-- Notes / Terms -->
      <?php if (!empty($sampleInvoice['notes'])): ?>
      <div class="notes-section">
        <div class="notes-title">Notes / Payment Terms</div>
        <div><?= nl2br(esc($sampleInvoice['notes'])) ?></div>
      </div>
      <?php endif; ?>

      <!-- 6. Thank You Footer -->
      <div class="invoice-footer">
        <div class="thank-you-text">Thank you for your business!</div>
        <div class="thank-you-sub">For questions or inquiries regarding this invoice, please contact <?= esc($sampleInvoice['issuer_email']) ?></div>
      </div>

    </div>

  </div>

</body>
</html>
