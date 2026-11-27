<?php
/**
 * InvoQuick — invoice_form.php
 * Create or edit an invoice with live preview.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user = getCurrentUser();
$db   = getDB();

$editId  = (int)($_GET['id']        ?? 0);
$preClient = (int)($_GET['client_id'] ?? 0);
$isEdit  = $editId > 0;

// ── Load existing invoice for edit ──────────────────────────
$invoice = null;
$items   = [];

if ($isEdit) {
    $stmt = $db->prepare(
        "SELECT * FROM invoices WHERE id = ? AND user_id = ? LIMIT 1"
    );
    $stmt->execute([$editId, $user['id']]);
    $invoice = $stmt->fetch();

    if (!$invoice) {
        flash('danger', 'Invoice not found.');
        header('Location: ' . APP_URL . '/invoices.php');
        exit;
    }

    $iStmt = $db->prepare(
        "SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC"
    );
    $iStmt->execute([$editId]);
    $items = $iStmt->fetchAll();
} else {
    // Check free plan limit
    if (!canCreate($user)) {
        flash('warning', 'You have reached the free plan limit of ' . FREE_INVOICE_LIMIT . ' invoices. Please upgrade to create more.');
        header('Location: ' . APP_URL . '/pricing.php');
        exit;
    }
}

// ── Load clients ─────────────────────────────────────────────
$clientsStmt = $db->prepare("SELECT id, name, company FROM clients WHERE user_id = ? ORDER BY name ASC");
$clientsStmt->execute([$user['id']]);
$clients = $clientsStmt->fetchAll();

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $action       = $_POST['action']        ?? 'draft';
    $clientId     = (int)($_POST['client_id']    ?? 0);
    $invNumber    = trim($_POST['invoice_number'] ?? '');
    $invDate      = trim($_POST['invoice_date']   ?? '');
    $dueDate      = trim($_POST['due_date']       ?? '');
    $currency     = trim($_POST['currency']       ?? ($user['default_currency'] ?: 'PKR'));
    $status       = $isEdit ? ($invoice['status'] ?? 'draft') : 'draft';
    $taxRate      = (float)($_POST['tax_rate']      ?? 0);
    $discountType = $_POST['discount_type']  ?? 'percent';
    $discountVal  = (float)($_POST['discount_value'] ?? 0);
    $notes        = trim($_POST['notes']           ?? '');
    $payTerms     = trim($_POST['payment_terms']   ?? '30');
    $subtotal     = (float)($_POST['calc_subtotal']    ?? 0);
    $taxAmount    = (float)($_POST['calc_tax_amount']  ?? 0);
    $discAmount   = (float)($_POST['calc_disc_amount'] ?? 0);
    $total        = (float)($_POST['calc_total']       ?? 0);
    $clientNtn    = trim($_POST['client_ntn']          ?? '');
    $whtRate      = (float)($_POST['wht_rate']         ?? 0);
    $invoiceType  = $_POST['invoice_type']  ?? 'B2B';
    $buyerType    = $_POST['buyer_type']    ?? 'Registered';
    // Auto-calculate WHT
    $whtAmount    = round($total * ($whtRate / 100), 2);
    $netPayable   = round($total - $whtAmount, 2);

    $errors = [];

    if ($clientId <= 0)   $errors[] = 'Please select a client.';
    if ($invNumber === '') $errors[] = 'Invoice number is required.';
    if ($invDate === '')   $errors[] = 'Invoice date is required.';
    if ($dueDate === '')   $errors[] = 'Due date is required.';

    // Collect items
    $descArr  = $_POST['item_desc']  ?? [];
    $qtyArr   = $_POST['item_qty']   ?? [];
    $priceArr = $_POST['item_price'] ?? [];

    $lineItems = [];
    foreach ($descArr as $k => $desc) {
        $desc  = trim($desc);
        $qty   = (float)($qtyArr[$k]   ?? 0);
        $price = (float)($priceArr[$k] ?? 0);
        if ($desc !== '') {
            $lineItems[] = [
                'description' => $desc,
                'quantity'    => $qty,
                'unit_price'  => $price,
                'total'       => round($qty * $price, 2),
                'sort_order'  => $k,
            ];
        }
    }

    if (empty($lineItems)) $errors[] = 'Add at least one line item.';

    if (empty($errors)) {
        // Determine status
        if ($action === 'send') {
            $status = 'sent';
        } elseif (!$isEdit) {
            $status = 'draft';
        }

        // Generate public token if sending
        $publicToken = $isEdit ? ($invoice['public_token'] ?? null) : null;
        if ($action === 'send' && empty($publicToken)) {
            $publicToken = makeToken(32);
        }

        if ($isEdit) {
            $db->prepare(
                "UPDATE invoices SET
                    client_id=?, invoice_number=?, status=?, invoice_date=?, due_date=?,
                    currency=?, subtotal=?, tax_rate=?, tax_amount=?, discount_type=?,
                    discount_value=?, discount_amount=?, total=?, notes=?, payment_terms=?,
                    public_token=?, client_ntn=?, wht_rate=?, wht_amount=?, net_payable=?,
                    invoice_type=?, buyer_type=?, updated_at=NOW()
                 WHERE id=? AND user_id=?"
            )->execute([
                $clientId, $invNumber, $status, $invDate, $dueDate,
                $currency, $subtotal, $taxRate, $taxAmount, $discountType,
                $discountVal, $discAmount, $total, $notes, $payTerms,
                $publicToken, $clientNtn, $whtRate, $whtAmount, $netPayable,
                $invoiceType, $buyerType, $editId, $user['id']
            ]);

            // Re-insert items
            $db->prepare("DELETE FROM invoice_items WHERE invoice_id = ?")->execute([$editId]);
            $savedId = $editId;
        } else {
            $db->prepare(
                "INSERT INTO invoices
                    (user_id, client_id, invoice_number, status, invoice_date, due_date,
                     currency, subtotal, tax_rate, tax_amount, discount_type,
                     discount_value, discount_amount, total, notes, payment_terms, public_token,
                     client_ntn, wht_rate, wht_amount, net_payable, invoice_type, buyer_type)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
            )->execute([
                $user['id'], $clientId, $invNumber, $status, $invDate, $dueDate,
                $currency, $subtotal, $taxRate, $taxAmount, $discountType,
                $discountVal, $discAmount, $total, $notes, $payTerms, $publicToken,
                $clientNtn, $whtRate, $whtAmount, $netPayable, $invoiceType, $buyerType
            ]);
            $savedId = (int)$db->lastInsertId();
        }

        // Insert items
        $itemStmt = $db->prepare(
            "INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, total, sort_order)
             VALUES (?,?,?,?,?,?)"
        );
        foreach ($lineItems as $li) {
            $itemStmt->execute([
                $savedId, $li['description'], $li['quantity'],
                $li['unit_price'], $li['total'], $li['sort_order']
            ]);
        }

        // Send email if requested
        if ($action === 'send') {
            $cStmt = $db->prepare("SELECT * FROM clients WHERE id = ? LIMIT 1");
            $cStmt->execute([$clientId]);
            $client = $cStmt->fetch();
            if ($client && $client['email']) {
                $invRow = $db->prepare("SELECT * FROM invoices WHERE id = ? LIMIT 1");
                $invRow->execute([$savedId]);
                $invData = $invRow->fetch();
                sendInvoiceMail($invData, $client, $user);
            }
        }

        // Continuous background auto-backup
        createAutomatedBackup((int)$user['id'], 'post_invoice', false);

        flash('success', $isEdit ? 'Invoice updated successfully.' : 'Invoice created successfully.');
        header('Location: ' . APP_URL . '/invoice_view.php?id=' . $savedId);
        exit;
    }
    // Fall through to re-render with errors
}

// ── Defaults for new invoice ──────────────────────────────────
if (!$isEdit) {
    $invoice = [
        'id'               => 0,
        'invoice_number'   => nextInvoiceNumber($user),
        'invoice_date'     => date('Y-m-d'),
        'due_date'         => date('Y-m-d', strtotime('+' . ($user['default_payment_terms'] ?: 30) . ' days')),
        'currency'         => $user['default_currency'] ?: 'PKR',
        'status'           => 'draft',
        'tax_rate'         => $user['default_tax_rate'] ?: 0,
        'discount_type'    => 'percent',
        'discount_value'   => 0,
        'notes'            => $user['footer_notes'] ?: '',
        'payment_terms'    => $user['default_payment_terms'] ?: '30',
        'client_id'        => $preClient,
        'subtotal'         => 0,
        'tax_amount'       => 0,
        'discount_amount'  => 0,
        'total'            => 0,
    ];
}

$pageTitle   = $isEdit ? 'Edit Invoice ' . e($invoice['invoice_number']) : 'New Invoice';
$companyName = $user['company_name'] ?: $user['name'];
require_once __DIR__ . '/includes/header.php';
?>

<style>
.invoice-form-wrap {
  display: grid;
  grid-template-columns: 1fr 440px;
  gap: 1.5rem;
  align-items: start;
}
@media (max-width: 1100px) {
  .invoice-form-wrap { grid-template-columns: 1fr; }
}
</style>

<main class="container-fluid py-4 px-3 px-md-4" style="max-width:1400px">
  <?php showFlash(); ?>

  <!-- Header -->
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
    <div>
      <a href="<?= APP_URL ?>/invoices.php" class="btn btn-sm btn-outline-secondary me-2 no-print">
        <i class="bi bi-arrow-left me-1"></i>Back
      </a>
      <h1 class="page-title d-inline"><?= $isEdit ? 'Edit Invoice' : 'New Invoice' ?></h1>
    </div>
    <?php if ($isEdit): ?>
    <a href="<?= APP_URL ?>/invoice_view.php?id=<?= $invoice['id'] ?>" class="btn btn-sm btn-outline-primary">
      <i class="bi bi-eye me-1"></i>View Invoice
    </a>
    <?php endif; ?>
  </div>

  <?php if (!empty($errors)): ?>
  <div class="alert alert-danger mb-4">
    <i class="bi bi-exclamation-triangle-fill me-2"></i>
    <?php foreach ($errors as $e_): ?>
    <div><?= e($e_) ?></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <form method="POST" action="" id="invoiceBuilderForm" novalidate>
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
    <input type="hidden" name="action" id="formAction" value="draft">
    <input type="hidden" name="calc_subtotal"    id="calc_subtotal"    value="<?= e($invoice['subtotal'] ?? 0) ?>">
    <input type="hidden" name="calc_tax_amount"  id="calc_tax_amount"  value="<?= e($invoice['tax_amount'] ?? 0) ?>">
    <input type="hidden" name="calc_disc_amount" id="calc_disc_amount" value="<?= e($invoice['discount_amount'] ?? 0) ?>">
    <input type="hidden" name="calc_total"       id="calc_total"       value="<?= e($invoice['total'] ?? 0) ?>">
    <!-- Company name & Issuer NTN for JS preview -->
    <input type="hidden" id="company_name_preview" value="<?= e($companyName) ?>">
    <input type="hidden" id="issuer_ntn_preview" value="<?= e($user['issuer_ntn'] ?? '') ?>">

    <div class="invoice-form-wrap">

      <!-- ═══ LEFT: FORM ═══════════════════════════════════ -->
      <div>

        <!-- 1. Invoice Details -->
        <div class="form-section">
          <div class="form-section-title">
            <i class="bi bi-file-earmark-text text-primary"></i> Invoice Details
          </div>
          <div class="row g-3">
            <div class="col-12 col-sm-6">
              <label class="form-label" for="invoice_number">Invoice Number</label>
              <input type="text" id="invoice_number" name="invoice_number" class="form-control"
                     value="<?= e($invoice['invoice_number']) ?>" required>
            </div>
            <div class="col-12 col-sm-6">
              <label class="form-label" for="currency">Currency</label>
              <select id="currency" name="currency" class="form-select">
                <?php foreach (currencies() as $code => $label): ?>
                <option value="<?= e($code) ?>" <?= $invoice['currency'] === $code ? 'selected' : '' ?>>
                  <?= e($label) ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 col-sm-6">
              <label class="form-label" for="invoice_date">Invoice Date</label>
              <input type="date" id="invoice_date" name="invoice_date" class="form-control"
                     value="<?= e($invoice['invoice_date']) ?>" required>
            </div>
            <div class="col-12 col-sm-6">
              <label class="form-label" for="due_date">Due Date</label>
              <input type="date" id="due_date" name="due_date" class="form-control"
                     value="<?= e($invoice['due_date']) ?>" required>
            </div>
            <div class="col-12 col-sm-6">
              <label class="form-label" for="payment_terms">Payment Terms</label>
              <select id="payment_terms" name="payment_terms" class="form-select">
                <?php foreach ([7, 14, 30, 45, 60] as $days): ?>
                <option value="<?= $days ?>" <?= (int)$invoice['payment_terms'] === $days ? 'selected' : '' ?>>
                  Net <?= $days ?> days
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php if ($isEdit): ?>
            <div class="col-12 col-sm-6">
              <label class="form-label" for="status_field">Status</label>
              <select id="status_field" name="status" class="form-select">
                <?php foreach (['draft','sent','paid','overdue','cancelled'] as $s): ?>
                <option value="<?= $s ?>" <?= $invoice['status'] === $s ? 'selected' : '' ?>>
                  <?= ucfirst($s) ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- 2. Client -->
        <div class="form-section">
          <div class="form-section-title">
            <i class="bi bi-person-fill text-primary"></i> Client
          </div>
          <div class="row g-2 align-items-end">
            <div class="col">
              <label class="form-label" for="client_id">Select Client</label>
              <select id="client_id" name="client_id" class="form-select" required>
                <option value="">— Choose a client —</option>
                <?php foreach ($clients as $c): ?>
                <option value="<?= $c['id'] ?>" <?= (int)($invoice['client_id'] ?? $preClient) === (int)$c['id'] ? 'selected' : '' ?>>
                  <?= e($c['name']) ?><?= $c['company'] ? ' — ' . e($c['company']) : '' ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-auto">
              <button type="button" class="btn btn-outline-primary"
                      data-bs-toggle="modal" data-bs-target="#clientModal"
                      onclick="resetClientModal()"
                      data-bs-toggle2="tooltip" title="Add new client">
                <i class="bi bi-person-plus-fill"></i>
              </button>
            </div>
          </div>
          <div class="form-text mt-1">
            <a href="<?= APP_URL ?>/clients.php" target="_blank" class="footer-link">
              <i class="bi bi-people me-1"></i>Manage all clients
            </a>
          </div>

          <div class="mt-3">
            <label class="form-label" for="client_ntn">Client NTN (National Tax Number)</label>
            <input type="text" id="client_ntn" name="client_ntn" class="form-control"
                   placeholder="e.g. 7192840-9 (Optional)"
                   value="<?= e($invoice['client_ntn'] ?? '') ?>">
            <div class="form-text">Client NTN will be displayed on the Bill To card. Auto-fills from client record, or enter manually. Displays "N/A" if empty.</div>
          </div>
        </div>

        <!-- 3. Line Items -->
        <div class="form-section">
          <div class="form-section-title">
            <i class="bi bi-list-ul text-primary"></i> Line Items
          </div>

          <!-- Column headers -->
          <div class="row g-2 mb-1 d-none d-md-flex px-1">
            <div class="col-md-5"><span class="form-label mb-0">Description</span></div>
            <div class="col-md-2"><span class="form-label mb-0">Qty</span></div>
            <div class="col-md-2"><span class="form-label mb-0">Unit Price</span></div>
            <div class="col-md-2"><span class="form-label mb-0 text-end d-block">Total</span></div>
            <div class="col-md-1"></div>
          </div>

          <div id="itemsContainer">
            <?php if (!empty($items)): ?>
              <?php foreach ($items as $item): ?>
              <div class="item-row">
                <div class="row g-2 align-items-center">
                  <div class="col-12 col-md-5">
                    <input type="text" class="form-control item-desc"
                           name="item_desc[]" placeholder="Description / service"
                           value="<?= e($item['description']) ?>" required>
                  </div>
                  <div class="col-6 col-md-2">
                    <input type="number" class="form-control item-qty"
                           name="item_qty[]" placeholder="Qty"
                           value="<?= e($item['quantity']) ?>" min="0.01" step="0.01" required>
                  </div>
                  <div class="col-6 col-md-2">
                    <input type="number" class="form-control item-price"
                           name="item_price[]" placeholder="Unit Price"
                           value="<?= e($item['unit_price']) ?>" min="0" step="0.01" required>
                  </div>
                  <div class="col-10 col-md-2 text-end">
                    <span class="item-total fw-bold" style="font-family:var(--font-mono);color:var(--primary)">
                      <?= fmtMoney((float)$item['total'], $invoice['currency']) ?>
                    </span>
                  </div>
                  <div class="col-2 col-md-1 text-end">
                    <button type="button" class="btn btn-sm btn-light remove-item-btn">
                      <i class="bi bi-trash3 text-danger"></i>
                    </button>
                  </div>
                </div>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <button type="button" id="addItemBtn" class="btn btn-outline-primary btn-sm mt-2">
            <i class="bi bi-plus-lg me-1"></i>Add Line Item
          </button>
        </div>

        <!-- 4. Totals & Notes -->
        <div class="form-section">
          <div class="form-section-title">
            <i class="bi bi-calculator text-primary"></i> Totals & Notes
          </div>
          <div class="row g-3">
            <div class="col-12 col-sm-4">
              <label class="form-label" for="tax_rate">Tax Rate (%)</label>
              <input type="number" id="tax_rate" name="tax_rate" class="form-control"
                     value="<?= e($invoice['tax_rate'] ?? 0) ?>" min="0" max="100" step="0.01"
                     placeholder="0">
            </div>
            <div class="col-12 col-sm-4">
              <label class="form-label" for="discount_type">Discount Type</label>
              <select id="discount_type" name="discount_type" class="form-select">
                <option value="percent" <?= ($invoice['discount_type'] ?? 'percent') === 'percent' ? 'selected' : '' ?>>Percentage (%)</option>
                <option value="fixed"   <?= ($invoice['discount_type'] ?? '') === 'fixed'   ? 'selected' : '' ?>>Fixed Amount</option>
              </select>
            </div>
            <div class="col-12 col-sm-4">
              <label class="form-label" for="discount_value">Discount Value</label>
              <input type="number" id="discount_value" name="discount_value" class="form-control"
                     value="<?= e($invoice['discount_value'] ?? 0) ?>" min="0" step="0.01"
                     placeholder="0">
            </div>
          </div>

          <!-- Summary -->
          <div class="mt-3 p-3" style="background:#F8FAFC;border-radius:var(--radius-sm);border:1px solid var(--border)">
            <div class="d-flex justify-content-between mb-1" style="font-size:.875rem">
              <span class="text-muted">Subtotal</span>
              <span class="fw-semibold" id="summary_subtotal">—</span>
            </div>
            <div class="d-flex justify-content-between mb-1" style="font-size:.875rem">
              <span class="text-muted">Discount</span>
              <span class="fw-semibold text-danger" id="summary_discount">—</span>
            </div>
            <div class="d-flex justify-content-between mb-2" style="font-size:.875rem">
              <span class="text-muted">Tax</span>
              <span class="fw-semibold" id="summary_tax">—</span>
            </div>
            <div class="d-flex justify-content-between pt-2" style="border-top:2px solid var(--border)">
              <span class="fw-bold" style="font-size:1rem">Total</span>
              <span class="fw-bold" id="summary_total" style="font-size:1.1rem;color:var(--primary);font-family:var(--font-mono)">—</span>
            </div>
          </div>

          <div class="mt-3">
            <label class="form-label" for="notes">Notes / Terms</label>
            <textarea id="notes" name="notes" class="form-control" rows="3"
                      placeholder="Payment instructions, thank-you message, terms…"><?= e($invoice['notes'] ?? '') ?></textarea>
          </div>
        </div>

        <!-- 5. Action Buttons -->
        <div class="d-flex gap-2 flex-wrap">
          <button type="submit" class="btn btn-outline-secondary"
                  onclick="document.getElementById('formAction').value='draft'">
            <i class="bi bi-floppy-fill me-1"></i>Save Draft
          </button>
          <button type="submit" class="btn btn-primary"
                  onclick="document.getElementById('formAction').value='send'">
            <i class="bi bi-send-fill me-1"></i>Save & Send
          </button>
          <?php if ($isEdit): ?>
          <button type="button"
                  class="btn btn-outline-danger ms-auto"
                  onclick="confirmDelete('Permanently delete this invoice?', 'deleteInvoiceForm')">
            <i class="bi bi-trash3 me-1"></i>Delete Invoice
          </button>
          <?php endif; ?>
        </div>

        <?php if ($isEdit): ?>
        <form id="deleteInvoiceForm" method="POST" action="<?= APP_URL ?>/invoices.php" class="d-none">
          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="delete_invoice" value="1">
          <input type="hidden" name="invoice_id" value="<?= $invoice['id'] ?>">
        </form>
        <?php endif; ?>

      </div><!-- /left -->

      <!-- ═══ RIGHT: LIVE PREVIEW ════════════════════════ -->
      <div>
        <div class="preview-card">
          <div class="preview-toolbar">
            <span class="preview-dot red"></span>
            <span class="preview-dot yellow"></span>
            <span class="preview-dot green"></span>
            <span class="preview-toolbar-title">Live Preview</span>
          </div>
          <div class="preview-body">
            <div id="invoicePreview">
              <div class="text-center text-muted py-5" style="font-size:.85rem">
                <i class="bi bi-eye-slash d-block mb-2" style="font-size:2rem;opacity:.3"></i>
                Add items to see preview
              </div>
            </div>
          </div>
        </div>
      </div>

    </div><!-- /invoice-form-wrap -->
  </form>

</main>

<!-- ── Client Modal (inline add) ─────────────────────────── -->
<div class="modal fade" id="clientModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border-radius:var(--radius)">
      <div class="modal-header">
        <h5 class="modal-title" style="font-family:var(--font-display);font-weight:700">
          <i class="bi bi-person-plus-fill me-2 text-primary"></i>Add New Client
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="clientModalForm" novalidate>
          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="client_id" value="0">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Full Name <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control" placeholder="Jane Smith" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Company</label>
              <input type="text" name="company" class="form-control" placeholder="Acme Corp">
            </div>
            <div class="col-md-6">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" placeholder="jane@acme.com">
            </div>
            <div class="col-md-6">
              <label class="form-label">Phone</label>
              <input type="tel" name="phone" class="form-control" placeholder="+1 555 000 0000">
            </div>
            <div class="col-12">
              <label class="form-label">Address</label>
              <textarea name="address" class="form-control" rows="2"></textarea>
            </div>
            <div class="col-md-6">
              <label class="form-label">City</label>
              <input type="text" name="city" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Country</label>
              <select name="country" class="form-select">
                <option value="">Select…</option>
                <?php foreach (countries() as $ctry): ?>
                <option value="<?= e($ctry) ?>"><?= e($ctry) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">NTN / Tax ID (Optional)</label>
              <input type="text" name="ntn" class="form-control" placeholder="e.g. 7192840-9">
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" id="saveClientBtn" class="btn btn-primary">
          <i class="bi bi-check2 me-1"></i>Save Client
        </button>
      </div>
    </div>
  </div>
</div>

<script>
document.body.dataset.appUrl = '<?= APP_URL ?>';

function resetClientModal() {
  const form = document.getElementById('clientModalForm');
  if (form) { form.reset(); form.querySelector('[name="client_id"]').value = '0'; }
}

// Trigger recalc on load if editing
document.addEventListener('DOMContentLoaded', () => {
  if (document.getElementById('invoiceBuilderForm')) {
    // Add initial rows if none exist (new invoice)
    const container = document.getElementById('itemsContainer');
    if (container && container.querySelectorAll('.item-row').length === 0) {
      IB.addItemRow('', 1, 0);
    } else {
      IB.recalc();
    }
  }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
