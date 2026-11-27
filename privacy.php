<?php
/**
 * InvoQuick — privacy.php
 * Official Privacy Policy compliant with Google Play Store & Apple App Store Guidelines,
 * GDPR, CCPA, and global data privacy regulations.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Privacy Policy';
$metaDesc  = 'InvoQuick Privacy Policy: Learn how your data is protected. Zero data selling, 256-bit encryption, full data ownership & 1-click offline export.';
require_once __DIR__ . '/includes/header.php';
?>

<div class="bg-light py-5 border-bottom">
  <div class="container text-center">
    <div class="d-inline-flex align-items-center justify-content-center bg-primary text-white rounded-circle mb-3" style="width:60px;height:60px;font-size:1.75rem;">
      <i class="bi bi-shield-check"></i>
    </div>
    <h1 class="fw-bold mb-2">Privacy Policy</h1>
    <p class="text-muted mb-0">Effective Date: October 24, 2026 &bull; Version 2.1</p>
  </div>
</div>

<main class="container py-5">
  <div class="row justify-content-center">
    <div class="col-12 col-lg-10">

      <!-- Trust Badges -->
      <div class="row g-3 mb-5">
        <div class="col-12 col-sm-6 col-md-3">
          <div class="card h-100 border-0 shadow-sm text-center p-3" style="border-radius:12px;background:#F8FAFC;">
            <div class="text-primary fs-3 mb-2"><i class="bi bi-lock-fill"></i></div>
            <h6 class="fw-bold mb-1">100% Data Ownership</h6>
            <p class="text-muted small mb-0">Your business and invoice data belongs exclusively to you.</p>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-md-3">
          <div class="card h-100 border-0 shadow-sm text-center p-3" style="border-radius:12px;background:#F8FAFC;">
            <div class="text-success fs-3 mb-2"><i class="bi bi-slash-circle-fill"></i></div>
            <h6 class="fw-bold mb-1">Zero Ads / No Selling</h6>
            <p class="text-muted small mb-0">We never sell, rent, or trade your data to third parties.</p>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-md-3">
          <div class="card h-100 border-0 shadow-sm text-center p-3" style="border-radius:12px;background:#F8FAFC;">
            <div class="text-indigo fs-3 mb-2"><i class="bi bi-hdd-network-fill"></i></div>
            <h6 class="fw-bold mb-1">Offline Backups</h6>
            <p class="text-muted small mb-0">Export complete JSON &amp; CSV snapshots to your device anytime.</p>
          </div>
        </div>
        <div class="col-12 col-sm-6 col-md-3">
          <div class="card h-100 border-0 shadow-sm text-center p-3" style="border-radius:12px;background:#F8FAFC;">
            <div class="text-warning-emphasis fs-3 mb-2"><i class="bi bi-file-earmark-lock2-fill"></i></div>
            <h6 class="fw-bold mb-1">SSL &amp; Sanitization</h6>
            <p class="text-muted small mb-0">Hardened against unauthorized access, injection, and exploits.</p>
          </div>
        </div>
      </div>

      <!-- Policy Content -->
      <div class="card border-0 shadow-sm p-4 p-md-5" style="border-radius:16px;">
        <article class="prose" style="line-height:1.75;color:#334155;font-size:0.95rem;">
          
          <h4 class="fw-bold text-dark mb-3">1. Introduction &amp; Overview</h4>
          <p>
            Welcome to <strong><?= APP_NAME ?></strong> ("we," "our," or "us"). We provide an automated cloud &amp; offline invoicing, billing, and party ledger management platform accessible via our web application and mobile applications (including Progressive Web Apps published on Google Play and Apple App Store).
          </p>
          <p>
            We respect your privacy and are committed to protecting your personal, business, and financial data. This Privacy Policy explains how your information is collected, used, protected, and how you retain total ownership over your records.
          </p>

          <hr class="my-4">

          <h4 class="fw-bold text-dark mb-3">2. Information We Collect</h4>
          <p>To deliver professional invoicing, tax calculation, and payment settlement capabilities, we collect the following categories of information:</p>
          <ul>
            <li><strong>Account Credentials:</strong> Full name, email address, and securely hashed passwords (never stored in plain text).</li>
            <li><strong>Business Profile Data:</strong> Company name, business address, phone number, company logo, National Tax Number (NTN), Sales Tax Registration Number (STRN), and PSEB export registration status.</li>
            <li><strong>Client &amp; Recipient Information:</strong> Client names, corporate entities, email addresses, contact numbers, billing addresses, and NTN identifiers entered by you to generate invoices.</li>
            <li><strong>Invoicing &amp; Transaction Details:</strong> Line items, quantities, hourly rates, service descriptions, taxes, Withholding Tax (WHT Section 153), discounts, amounts paid, and outstanding balances.</li>
            <li><strong>Payment Verification Receipts:</strong> Image files or PDF receipts uploaded by users or their clients to verify bank wire transfers or mobile wallet remittances (JazzCash, Easypaisa, Raast).</li>
            <li><strong>Technical Diagnostics:</strong> Browser type, operating system, and IP address collected strictly for session authentication, fraud prevention, and rate-limiting.</li>
          </ul>

          <hr class="my-4">

          <h4 class="fw-bold text-dark mb-3">3. How We Use Your Information</h4>
          <p>We process your data strictly to perform our core contractual services:</p>
          <ul>
            <li>Generating, formatting, and rendering professional PDF invoices and shareable links.</li>
            <li>Automating party-wise payment reconciliations via First-In, First-Out (FIFO) invoice settlement.</li>
            <li>Calculating regional tax requirements, including Sales Tax and Withholding Tax deductions.</li>
            <li>Dispatching automated invoice delivery emails and subscription activation notifications.</li>
            <li>Providing offline data backups, JSON database portability, and CSV exports.</li>
          </ul>
          <p class="fw-bold text-danger">
            <i class="bi bi-x-circle-fill me-1"></i> We NEVER monetize, sell, license, or share your business data, client lists, or invoice contents with third-party advertisers or data brokers.
          </p>

          <hr class="my-4">

          <h4 class="fw-bold text-dark mb-3">4. Offline Mode &amp; Local Device Storage</h4>
          <p>
            <?= APP_NAME ?> includes Progressive Web App (PWA) offline capabilities and local storage mechanisms:
          </p>
          <ul>
            <li><strong>Service Worker Cache:</strong> Static UI resources, style sheets, and application shell assets are cached locally on your device to ensure instant launch times and offline resilience.</li>
            <li><strong>Offline Data Backups:</strong> You may at any time download an encrypted, portable snapshot of all your database records (invoices, clients, line items, and ledger balances) directly to your local file system as a <code>.json</code> or <code>.csv</code> file.</li>
            <li>No unauthorized party has access to files stored locally on your device.</li>
          </ul>

          <hr class="my-4">

          <h4 class="fw-bold text-dark mb-3">5. Third-Party Payment Processors</h4>
          <p>
            When processing online transactions, <?= APP_NAME ?> integrates with reputable, PCI-DSS certified payment processors. We do NOT store complete credit card numbers on our servers:
          </p>
          <ul>
            <li><strong>Stripe:</strong> Processes international credit and debit cards, Apple Pay, and Google Pay. Transactions are subject to Stripe’s Privacy Policy.</li>
            <li><strong>LemonSqueezy:</strong> Manages merchant-of-record global SaaS subscriptions.</li>
            <li><strong>PayFast Pakistan:</strong> Manages local 1LINK bank debit, UnionPay, JazzCash, and Easypaisa transactions.</li>
          </ul>

          <hr class="my-4">

          <h4 class="fw-bold text-dark mb-3">6. Data Security &amp; Exploitation Defense</h4>
          <p>We implement multi-layered enterprise cybersecurity protections:</p>
          <ul>
            <li><strong>Transport Encryption:</strong> All data in transit is encrypted using 256-bit Transport Layer Security (TLS/SSL).</li>
            <li><strong>Database Hardening:</strong> All queries use PDO parameterized prepared statements to eliminate SQL Injection vectors.</li>
            <li><strong>Upload Sandboxing:</strong> All uploaded files undergo binary magic-bytes MIME inspection, executable extension blocking (protecting against php2shell / WebShell attacks), and are stored in execution-disabled directories.</li>
            <li><strong>Security Headers:</strong> Enforcement of <code>X-Frame-Options</code>, <code>X-Content-Type-Options: nosniff</code>, and strict CSRF token validation on every state-changing request.</li>
          </ul>

          <hr class="my-4">

          <h4 class="fw-bold text-dark mb-3">7. Data Retention, Portability &amp; Your Rights</h4>
          <p>You have full autonomy over your records at all times:</p>
          <ul>
            <li><strong>Right to Export (Data Portability):</strong> You can export 100% of your invoices, clients, and payment ledger entries at any time using our <strong>Backup &amp; Export Tool</strong> in JSON or CSV format.</li>
            <li><strong>Right to Rectification:</strong> You may update or correct any client or invoice record through your dashboard.</li>
            <li><strong>Right to Erasure (Account Deletion):</strong> You may request complete deletion of your account and all associated records in Settings &rarr; Account &rarr; Delete Account. Upon deletion, all records are permanently scrubbed from active databases.</li>
          </ul>

          <hr class="my-4">

          <h4 class="fw-bold text-dark mb-3">8. Google Play &amp; Apple App Store Compliance</h4>
          <p>
            In compliance with Google Play Developer Policies and Apple App Store Review Guidelines:
          </p>
          <ul>
            <li>This app does not request invasive device permissions (such as location, microphone, background contacts, or SMS reading).</li>
            <li>Storage access is requested strictly when you intentionally upload a company logo or download an invoice PDF or backup file.</li>
            <li>No biometric or sensitive personal identifying information is processed without explicit affirmative consent.</li>
          </ul>

          <hr class="my-4">

          <h4 class="fw-bold text-dark mb-3">9. Contact &amp; Data Controller</h4>
          <p>
            If you have questions, feedback, or data privacy requests concerning this Privacy Policy, please contact our Data Protection Officer:
          </p>
          <div class="p-3 bg-light rounded" style="border:1px solid #E2E8F0">
            <strong><?= APP_NAME ?> Privacy Team</strong><br>
            Email: <a href="mailto:support@invoquick.app">support@invoquick.app</a><br>
            Website: <a href="<?= APP_URL ?>/"><?= APP_URL ?></a>
          </div>

        </article>
      </div>

    </div>
  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
