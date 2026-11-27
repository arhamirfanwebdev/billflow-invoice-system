<?php
/**
 * InvoQuick — payfast_return.php
 * Handles callback from PayFast APG gateway.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

$token  = trim($_GET['token'] ?? '');
$status = trim($_GET['status'] ?? $_POST['err_code'] ?? '');
$txId   = trim($_POST['transaction_id'] ?? $_GET['tx_id'] ?? '');

if ($token === '') {
    header('Location: ' . APP_URL . '/');
    exit;
}

$db = getDB();
$stmt = $db->prepare("SELECT * FROM invoices WHERE public_token = ? LIMIT 1");
$stmt->execute([$token]);
$invoice = $stmt->fetch();

if (!$invoice) {
    die('Invoice not found.');
}

if ($status === 'success' || $status === '000' || $status === '00') {
    if ($invoice['status'] !== 'paid') {
        $db->prepare(
            "UPDATE invoices
             SET status = 'paid', paid_at = NOW(), updated_at = NOW()
             WHERE id = ?"
        )->execute([$invoice['id']]);

        $db->prepare(
            "INSERT INTO payments (invoice_id, amount, payment_date, method, reference, notes, created_at)
             VALUES (?, ?, CURDATE(), 'PayFast Pakistan', ?, 'Online payment via PayFast', NOW())"
        )->execute([$invoice['id'], $invoice['total'], $txId ?: ('PF-' . time())]);

        // Send email confirmation
        $cStmt = $db->prepare("SELECT * FROM clients WHERE id = ? LIMIT 1");
        $cStmt->execute([$invoice['client_id']]);
        $client = $cStmt->fetch();
        if ($client) {
            sendPaymentConfirmationMail($invoice, $client);
        }
    }
    header('Location: ' . APP_URL . '/payment_success.php?token=' . urlencode($token));
    exit;
} else {
    header('Location: ' . APP_URL . '/invoice_view.php?token=' . urlencode($token) . '&msg=payfast_failed');
    exit;
}
