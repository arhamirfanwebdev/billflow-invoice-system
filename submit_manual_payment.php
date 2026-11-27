<?php
/**
 * InvoQuick — submit_manual_payment.php
 * Handles client payment proof submission (Bank Transfer, JazzCash, Easypaisa, Payoneer).
 * Accessible publicly via invoice token without login.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . APP_URL . '/');
    exit;
}

$token  = trim($_POST['token'] ?? '');
$method = trim($_POST['payment_method'] ?? 'Bank Transfer');
$ref    = trim($_POST['payment_ref'] ?? '');
$notes  = trim($_POST['payment_notes'] ?? '');

if ($token === '') {
    header('Location: ' . APP_URL . '/');
    exit;
}

$db = getDB();

// ── Fetch invoice ─────────────────────────────────────────────
$stmt = $db->prepare("SELECT * FROM invoices WHERE public_token = ? LIMIT 1");
$stmt->execute([$token]);
$invoice = $stmt->fetch();

if (!$invoice) {
    die('Invoice not found or invalid token.');
}

if ($invoice['status'] === 'paid') {
    header('Location: ' . APP_URL . '/invoice_view.php?token=' . urlencode($token) . '&msg=already_paid');
    exit;
}

if ($ref === '') {
    header('Location: ' . APP_URL . '/invoice_view.php?token=' . urlencode($token) . '&msg=missing_ref');
    exit;
}

// ── Handle Receipt File Upload (Hardened with secureUploadFile) ──
$receiptPath = null;
if (!empty($_FILES['receipt']['name'])) {
    $up = secureUploadFile(
        file: $_FILES['receipt'],
        type: 'document',
        subDir: 'receipts',
        filenamePrefix: 'proof_' . substr(preg_replace('/[^a-zA-Z0-9]/', '', $token), 0, 8),
        maxBytes: 5 * 1024 * 1024
    );
    if ($up['success']) {
        $receiptPath = $up['path'];
    }
}

// ── Update Invoice with Manual Payment Proof ──────────────────
$db->prepare(
    "UPDATE invoices
     SET manual_payment_status = 'submitted',
         manual_payment_method = ?,
         manual_payment_ref    = ?,
         manual_payment_receipt = COALESCE(?, manual_payment_receipt),
         manual_payment_notes  = ?,
         manual_payment_at     = NOW(),
         updated_at            = NOW()
     WHERE id = ?"
)->execute([$method, $ref, $receiptPath, $notes, $invoice['id']]);

// ── Log Payment Request ───────────────────────────────────────
$db->prepare(
    "INSERT INTO payment_requests (invoice_id, provider, session_id, amount, currency, status, created_at)
     VALUES (?, 'manual', ?, ?, ?, 'pending', NOW())"
)->execute([$invoice['id'], 'MANUAL-' . $ref, $invoice['total'], $invoice['currency']]);

// ── Redirect back with success message ────────────────────────
header('Location: ' . APP_URL . '/invoice_view.php?token=' . urlencode($token) . '&msg=proof_submitted');
exit;
