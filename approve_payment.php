<?php
/**
 * InvoQuick — approve_payment.php
 * Handles Owner's approval or rejection of manual payment submissions.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user = getCurrentUser();
$db   = getDB();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . APP_URL . '/invoices.php');
    exit;
}

checkCsrf();

$invoiceId = (int)($_POST['invoice_id'] ?? 0);
$action    = trim($_POST['action'] ?? 'approve');
$reason    = trim($_POST['rejection_reason'] ?? '');

if ($invoiceId <= 0) {
    flash('danger', 'Invalid invoice ID.');
    header('Location: ' . APP_URL . '/invoices.php');
    exit;
}

// ── Fetch Invoice (verifying ownership) ───────────────────────
$stmt = $db->prepare(
    "SELECT i.*, c.name AS client_name, c.email AS client_email, c.phone AS client_phone,
            s.company_name, s.company_email
     FROM invoices i
     LEFT JOIN clients c ON c.id = i.client_id
     LEFT JOIN user_settings s ON s.user_id = i.user_id
     WHERE i.id = ? AND i.user_id = ?
     LIMIT 1"
);
$stmt->execute([$invoiceId, $user['id']]);
$invoice = $stmt->fetch();

if (!$invoice) {
    flash('danger', 'Invoice not found or access denied.');
    header('Location: ' . APP_URL . '/invoices.php');
    exit;
}

if ($action === 'approve') {
    // 1. Mark as Paid & Approved
    $db->prepare(
        "UPDATE invoices
         SET status = 'paid',
             manual_payment_status = 'approved',
             paid_at = NOW(),
             updated_at = NOW()
         WHERE id = ?"
    )->execute([$invoiceId]);

    // 2. Record Payment in payments table
    $methodStr = $invoice['manual_payment_method'] ?: 'Direct Bank Transfer';
    $refStr    = $invoice['manual_payment_ref'] ?: 'MANUAL-REF';
    $db->prepare(
        "INSERT INTO payments (invoice_id, amount, payment_date, method, reference, notes, created_at)
         VALUES (?, ?, CURDATE(), ?, ?, ?, NOW())"
    )->execute([
        $invoiceId,
        $invoice['total'],
        $methodStr,
        $refStr,
        'Manually approved by owner' . ($invoice['manual_payment_notes'] ? ' — ' . $invoice['manual_payment_notes'] : '')
    ]);

    // 3. Update payment_requests if any pending
    $db->prepare(
        "UPDATE payment_requests
         SET status = 'completed', paid_at = NOW()
         WHERE invoice_id = ? AND status = 'pending'"
    )->execute([$invoiceId]);

    // 4. Send Confirmation Email to Client
    if (!empty($invoice['client_email'])) {
        $clientData = [
            'name'  => $invoice['client_name'] ?: 'Customer',
            'email' => $invoice['client_email']
        ];
        sendPaymentConfirmationMail($invoice, $clientData);
    }

    logActivity((int)$user['id'], 'invoice', $invoiceId, 'payment_approved', "Approved payment for Invoice #{$invoice['invoice_number']} ({$methodStr})");

    flash('success', "Payment for Invoice #{$invoice['invoice_number']} approved successfully! Marked as PAID.");

} elseif ($action === 'reject') {
    // Mark as Rejected
    $db->prepare(
        "UPDATE invoices
         SET manual_payment_status = 'rejected',
             updated_at = NOW()
         WHERE id = ?"
    )->execute([$invoiceId]);

    logActivity((int)$user['id'], 'invoice', $invoiceId, 'payment_rejected', "Rejected payment proof for Invoice #{$invoice['invoice_number']}: " . $reason);

    flash('warning', "Payment proof for Invoice #{$invoice['invoice_number']} has been rejected.");
}

// Redirect back to invoice view
header('Location: ' . APP_URL . '/invoice_view.php?id=' . $invoiceId);
exit;
