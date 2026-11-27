<?php
/**
 * InvoQuick — duplicate_invoice.php
 * Clone an existing invoice as a new draft.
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

$sourceId = (int)($_POST['invoice_id'] ?? 0);
if ($sourceId <= 0) {
    flash('danger', 'Invalid invoice.');
    header('Location: ' . APP_URL . '/invoices.php');
    exit;
}

// Check free plan limit
if (!canCreate($user)) {
    flash('warning', 'Free plan limit reached. Upgrade to duplicate invoices.');
    header('Location: ' . APP_URL . '/pricing.php');
    exit;
}

// Fetch source invoice
$stmt = $db->prepare("SELECT * FROM invoices WHERE id = ? AND user_id = ? LIMIT 1");
$stmt->execute([$sourceId, $user['id']]);
$source = $stmt->fetch();

if (!$source) {
    flash('danger', 'Invoice not found.');
    header('Location: ' . APP_URL . '/invoices.php');
    exit;
}

// Fetch source items
$iStmt = $db->prepare("SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC");
$iStmt->execute([$sourceId]);
$items = $iStmt->fetchAll();

// Generate new number
$newNumber = nextInvoiceNumber($user);
$today     = date('Y-m-d');
$terms     = (int)($user['default_payment_terms'] ?: 30);
$dueDate   = date('Y-m-d', strtotime("+{$terms} days"));

// Insert new invoice (draft)
$db->prepare(
    "INSERT INTO invoices
       (user_id, client_id, invoice_number, status, invoice_date, due_date,
        currency, subtotal, tax_rate, tax_amount, discount_type, discount_value,
        discount_amount, total, notes, payment_terms)
     VALUES (?,?,?,'draft',?,?,?,?,?,?,?,?,?,?,?,?)"
)->execute([
    $user['id'], $source['client_id'], $newNumber, $today, $dueDate,
    $source['currency'], $source['subtotal'], $source['tax_rate'], $source['tax_amount'],
    $source['discount_type'], $source['discount_value'], $source['discount_amount'],
    $source['total'], $source['notes'], $source['payment_terms'],
]);

$newId = (int)$db->lastInsertId();

// Duplicate items
$itemStmt = $db->prepare(
    "INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, total, sort_order)
     VALUES (?,?,?,?,?,?)"
);
foreach ($items as $item) {
    $itemStmt->execute([
        $newId, $item['description'], $item['quantity'],
        $item['unit_price'], $item['total'], $item['sort_order'],
    ]);
}

flash('success', "Invoice duplicated as {$newNumber}. Edit it below.");
header('Location: ' . APP_URL . '/invoice_form.php?id=' . $newId);
exit;
