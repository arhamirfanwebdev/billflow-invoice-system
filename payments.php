<?php
/**
 * InvoQuick — payments.php
 * Party-wise payment ledger, FIFO settlement engine, and payment management.
 * Tracks: Kitna Bill Kia, Kitni Payment Ayi, Kitna Baqi Hai per client/party.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user = getCurrentUser();
$db   = getDB();

// ── AJAX: Live FIFO Preview for Modal ─────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'preview_fifo') {
    header('Content-Type: application/json');
    $clientId = (int)($_GET['client_id'] ?? 0);
    $amount   = (float)($_GET['amount'] ?? 0);

    if ($clientId <= 0) {
        echo json_encode(['success' => false, 'invoices' => []]);
        exit;
    }

    $invStmt = $db->prepare(
        "SELECT id, invoice_number, invoice_date, due_date, total, net_payable, amount_paid, status, currency
         FROM invoices
         WHERE user_id = ? AND client_id = ? AND status IN ('sent', 'overdue', 'partially_paid', 'draft')
         ORDER BY invoice_date ASC, id ASC"
    );
    $invStmt->execute([$user['id'], $clientId]);
    $invoices = $invStmt->fetchAll();

    $previewList = [];
    $remaining = $amount;

    foreach ($invoices as $inv) {
        $effTotal = ((float)($inv['net_payable'] ?? 0) > 0) ? (float)$inv['net_payable'] : (float)$inv['total'];
        $paidSoFar = (float)($inv['amount_paid'] ?? 0);
        $due = max(0.0, round($effTotal - $paidSoFar, 2));

        if ($due <= 0.001) continue;

        $willAllocate = ($remaining > 0) ? min($remaining, $due) : 0;
        $willClearFull = ($willAllocate >= ($due - 0.01));
        $newBalance = max(0.0, round($due - $willAllocate, 2));

        $previewList[] = [
            'id'             => $inv['id'],
            'invoice_number' => $inv['invoice_number'],
            'date'           => fmtDate($inv['invoice_date']),
            'due_date'       => fmtDate($inv['due_date']),
            'currency'       => $inv['currency'],
            'total'          => $effTotal,
            'amount_paid'    => $paidSoFar,
            'balance_due'    => $due,
            'will_allocate'  => $willAllocate,
            'will_clear'     => $willClearFull,
            'new_balance'    => $newBalance,
        ];

        if ($remaining > 0) {
            $remaining = round($remaining - $willAllocate, 2);
        }
    }

    echo json_encode([
        'success'      => true,
        'invoices'     => $previewList,
        'unallocated'  => max(0.0, $remaining),
    ]);
    exit;
}

// ── Handle POST: Record Payment ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_payment'])) {
    checkCsrf();

    $clientId    = (int)($_POST['client_id'] ?? 0);
    $amount      = (float)($_POST['amount'] ?? 0);
    $paymentDate = trim($_POST['payment_date'] ?? date('Y-m-d'));
    $method      = trim($_POST['payment_method'] ?? 'Bank Transfer');
    $ref         = trim($_POST['reference'] ?? '');
    $notes       = trim($_POST['notes'] ?? '');

    $errors = [];
    if ($clientId <= 0)  $errors[] = 'Please select a party / client.';
    if ($amount <= 0.01) $errors[] = 'Please enter a valid payment amount greater than zero.';
    if ($paymentDate === '') $paymentDate = date('Y-m-d');

    // Receipt upload (Hardened with secureUploadFile)
    $receiptPath = null;
    if (!empty($_FILES['receipt']['name'])) {
        $up = secureUploadFile(
            file: $_FILES['receipt'],
            type: 'document',
            subDir: 'receipts',
            filenamePrefix: 'pay_' . (int)$user['id'],
            maxBytes: 5 * 1024 * 1024
        );
        if ($up['success']) {
            $receiptPath = $up['path'];
        } else {
            $errors[] = $up['error'];
        }
    }

    if (empty($errors)) {
        try {
            $result = recordPartyPayment(
                (int)$user['id'],
                $clientId,
                $amount,
                $paymentDate,
                $method,
                $ref,
                $notes,
                $receiptPath
            );

            $clearedCount = count($result['cleared_invoices']);
            $msg = '✅ Payment of ' . fmtMoney($amount, $user['default_currency'] ?? 'PKR') . ' recorded successfully!';
            if ($clearedCount > 0) {
                $invNames = implode(', ', array_map(fn($c) => '#' . $c['invoice_number'] . ($c['is_full'] ? ' (100% Cleared)' : ' (Partial)'), $result['cleared_invoices']));
                $msg .= ' Settled against: ' . $invNames . ' (FIFO oldest first).';
            }
            if ($result['unallocated'] > 0) {
                $msg .= ' Remaining credit balance: ' . fmtMoney($result['unallocated'], $user['default_currency'] ?? 'PKR') . '.';
            }

            // Continuous background auto-backup
            createAutomatedBackup((int)$user['id'], 'post_payment', false);

            flash('success', $msg);
            header('Location: ' . APP_URL . '/payments.php' . ($clientId > 0 ? '?client_id=' . $clientId : ''));
            exit;
        } catch (\Throwable $e) {
            flash('danger', 'Error recording payment: ' . $e->getMessage());
        }
    } else {
        flash('danger', implode('<br>', $errors));
    }
}

// ── Handle POST: Delete Payment ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_payment'])) {
    checkCsrf();
    $delId = (int)($_POST['payment_id'] ?? 0);

    $pStmt = $db->prepare("SELECT * FROM client_payments WHERE id = ? AND user_id = ? LIMIT 1");
    $pStmt->execute([$delId, $user['id']]);
    $payRecord = $pStmt->fetch();

    if ($payRecord) {
        $db->beginTransaction();
        try {
            // Revert allocations from invoices
            $allocsStmt = $db->prepare("SELECT invoice_id, allocated_amount FROM payment_allocations WHERE payment_id = ?");
            $allocsStmt->execute([$delId]);
            $allocs = $allocsStmt->fetchAll();

            $revertInvStmt = $db->prepare(
                "UPDATE invoices
                 SET amount_paid = GREATEST(0.00, amount_paid - ?),
                     status = CASE
                         WHEN (amount_paid - ?) <= 0.01 THEN 'sent'
                         ELSE 'partially_paid'
                     END,
                     paid_at = NULL,
                     updated_at = NOW()
                 WHERE id = ? AND user_id = ?"
            );

            foreach ($allocs as $al) {
                $revertInvStmt->execute([$al['allocated_amount'], $al['allocated_amount'], $al['invoice_id'], $user['id']]);
            }

            // Delete allocations
            $db->prepare("DELETE FROM payment_allocations WHERE payment_id = ?")->execute([$delId]);
            // Delete client_payment
            $db->prepare("DELETE FROM client_payments WHERE id = ? AND user_id = ?")->execute([$delId, $user['id']]);

            $db->commit();
            flash('success', 'Payment deleted and invoices balances reverted.');
        } catch (\Throwable $e) {
            $db->rollBack();
            flash('danger', 'Error deleting payment: ' . $e->getMessage());
        }
    }

    $retClient = (int)($_POST['return_client_id'] ?? 0);
    header('Location: ' . APP_URL . '/payments.php' . ($retClient > 0 ? '?client_id=' . $retClient : ''));
    exit;
}

// ── Load Clients for Filter & Dropdowns ───────────────────────
$clientsStmt = $db->prepare("SELECT id, name, company, email, phone FROM clients WHERE user_id = ? ORDER BY name ASC");
$clientsStmt->execute([$user['id']]);
$allClients = $clientsStmt->fetchAll();

// ── GET Filters ──────────────────────────────────────────────
$filterClientId = (int)($_GET['client_id'] ?? 0);
$filterMethod   = trim($_GET['method'] ?? '');
$filterFrom     = trim($_GET['date_from'] ?? '');
$filterTo       = trim($_GET['date_to'] ?? '');

$selectedClient = null;
if ($filterClientId > 0) {
    foreach ($allClients as $c) {
        if ((int)$c['id'] === $filterClientId) {
            $selectedClient = $c;
            break;
        }
    }
}

// ── Stats (Kitna Bill Kia, Kitni Payment Ayi, Kitna Baqi Hai) ─
$partyStats = getPartyLedgerStats((int)$user['id'], $filterClientId > 0 ? $filterClientId : null);

// ── If Single Party Selected: Fetch Party's Invoices Queue (FIFO)
$partyInvoicesQueue = [];
if ($filterClientId > 0) {
    $qStmt = $db->prepare(
        "SELECT id, invoice_number, invoice_date, due_date, status, total, net_payable, amount_paid, currency
         FROM invoices
         WHERE user_id = ? AND client_id = ? AND status != 'cancelled'
         ORDER BY (status = 'paid') ASC, invoice_date ASC, id ASC"
    );
    $qStmt->execute([$user['id'], $filterClientId]);
    $partyInvoicesQueue = $qStmt->fetchAll();
}

// ── If All Parties: Calculate Summary Per Client ─────────────
$partySummaryList = [];
if ($filterClientId <= 0) {
    $summaryStmt = $db->prepare(
        "SELECT c.id, c.name, c.company, c.phone,
                COALESCE(SUM(CASE WHEN i.status != 'cancelled' THEN (CASE WHEN i.net_payable > 0 THEN i.net_payable ELSE i.total END) ELSE 0 END), 0) AS total_billed,
                COALESCE(p.total_paid, 0) AS total_received,
                COUNT(DISTINCT CASE WHEN i.status != 'cancelled' THEN i.id END) AS invoice_count,
                COUNT(DISTINCT CASE WHEN i.status = 'paid' THEN i.id END) AS paid_invoice_count,
                MIN(CASE WHEN i.status IN ('sent','overdue','partially_paid') THEN i.invoice_date END) AS oldest_unpaid_date,
                MIN(CASE WHEN i.status IN ('sent','overdue','partially_paid') THEN i.invoice_number END) AS oldest_unpaid_num
         FROM clients c
         LEFT JOIN invoices i ON i.client_id = c.id AND i.user_id = c.user_id
         LEFT JOIN (
             SELECT client_id, SUM(amount) AS total_paid
             FROM client_payments
             WHERE user_id = ?
             GROUP BY client_id
         ) p ON p.client_id = c.id
         WHERE c.user_id = ?
         GROUP BY c.id
         ORDER BY (COALESCE(SUM(CASE WHEN i.status != 'cancelled' THEN (CASE WHEN i.net_payable > 0 THEN i.net_payable ELSE i.total END) ELSE 0 END), 0) - COALESCE(p.total_paid, 0)) DESC, c.name ASC"
    );
    $summaryStmt->execute([$user['id'], $user['id']]);
    $partySummaryList = $summaryStmt->fetchAll();
}

// ── Query Payment Records (with filters) ──────────────────────
$payWhere = ["p.user_id = ?"];
$payParams = [$user['id']];

if ($filterClientId > 0) {
    $payWhere[] = "p.client_id = ?";
    $payParams[] = $filterClientId;
}
if ($filterMethod !== '') {
    $payWhere[] = "p.payment_method = ?";
    $payParams[] = $filterMethod;
}
if ($filterFrom !== '') {
    $payWhere[] = "p.payment_date >= ?";
    $payParams[] = $filterFrom;
}
if ($filterTo !== '') {
    $payWhere[] = "p.payment_date <= ?";
    $payParams[] = $filterTo;
}

$payWhereSQL = implode(' AND ', $payWhere);
$paymentsStmt = $db->prepare(
    "SELECT p.*, c.name AS client_name, c.company AS client_company, c.phone AS client_phone
     FROM client_payments p
     JOIN clients c ON c.id = p.client_id
     WHERE $payWhereSQL
     ORDER BY p.payment_date DESC, p.id DESC"
);
$paymentsStmt->execute($payParams);
$paymentsList = $paymentsStmt->fetchAll();

// Pre-fetch allocations for each payment
$paymentIds = array_column($paymentsList, 'id');
$allocationsByPayment = [];
if (!empty($paymentIds)) {
    $inPlaceholders = implode(',', array_fill(0, count($paymentIds), '?'));
    $alStmt = $db->prepare(
        "SELECT pa.payment_id, pa.allocated_amount, i.invoice_number, i.status, i.total, i.net_payable
         FROM payment_allocations pa
         JOIN invoices i ON i.id = pa.invoice_id
         WHERE pa.payment_id IN ($inPlaceholders)"
    );
    $alStmt->execute($paymentIds);
    while ($row = $alStmt->fetch()) {
        $allocationsByPayment[$row['payment_id']][] = $row;
    }
}

$pageTitle = 'Payments & Party Ledger';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
  <?php showFlash(); ?>

  <!-- Top Header & Action -->
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div>
      <h1 class="page-title mb-1">
        <i class="bi bi-cash-stack text-primary me-2"></i>
        <?= $selectedClient ? e($selectedClient['name']) . ($selectedClient['company'] ? ' (' . e($selectedClient['company']) . ')' : '') . ' — Party Ledger' : 'Payments & Party Ledger' ?>
      </h1>
      <p class="page-subtitle mb-0">
        <?= $selectedClient ? 'Party-wise statement with automated FIFO oldest invoice settlement.' : 'Manage client payments, track party-wise balances, and auto-clear oldest invoices first.' ?>
      </p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <?php if ($selectedClient): ?>
      <?php
      $rawClientPhone = preg_replace('/[^0-9]/', '', $selectedClient['phone'] ?? '');
      if (str_starts_with($rawClientPhone, '03')) { $rawClientPhone = '92' . substr($rawClientPhone, 1); }
      $myBizName = $user['company_name'] ?? $user['name'] ?? APP_NAME;
      $cur = $user['default_currency'] ?? 'PKR';
      $waLedgerMsg = "Salam " . ($selectedClient['name'] ?: 'Customer') . "!\n"
          . "Here is your current Account Statement from " . $myBizName . ":\n"
          . "• Total Invoiced: " . fmtMoney($partyStats['total_billed'], $cur) . "\n"
          . "• Total Payments Received: " . fmtMoney($partyStats['total_received'], $cur) . "\n"
          . "• Outstanding Balance Due: " . fmtMoney(abs($partyStats['balance_due']), $cur) . ($partyStats['balance_due'] < 0 ? ' (Advance Credit)' : '') . "\n\n"
          . "Please review and clear the pending balance. Thank you!";
      $waLedgerUrl = "https://api.whatsapp.com/send?phone=" . urlencode($rawClientPhone) . "&text=" . urlencode($waLedgerMsg);
      ?>
      <a href="<?= e($waLedgerUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline-success">
        <i class="bi bi-whatsapp me-1"></i>WhatsApp Statement
      </a>
      <a href="<?= APP_URL ?>/payments.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>All Parties
      </a>
      <?php endif; ?>
      <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#recordPaymentModal"
              onclick="initPaymentModal(<?= $filterClientId ?>)">
        <i class="bi bi-plus-lg me-1"></i>Record Payment
      </button>
    </div>
  </div>

  <!-- 3 Big Metric KPI Cards (Total Invoiced, Total Collected, Outstanding Balance) -->
  <div class="row g-3 mb-4">
    <!-- 1. Total Invoiced -->
    <div class="col-12 col-md-4">
      <div class="card h-100 shadow-sm border-0" style="border-radius:12px;border-left:5px solid #4F46E5!important;">
        <div class="card-body p-3 p-md-4">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="text-muted small fw-bold text-uppercase" style="letter-spacing:0.5px">
              Total Invoiced
            </span>
            <div style="width:36px;height:36px;border-radius:8px;background:#EEF2FF;display:flex;align-items:center;justify-content:center;color:#4F46E5">
              <i class="bi bi-file-earmark-ruled fs-5"></i>
            </div>
          </div>
          <div class="fs-3 fw-bold text-dark" style="font-family:var(--font-mono)">
            <?= fmtMoney($partyStats['total_billed'], $user['default_currency'] ?? 'PKR') ?>
          </div>
          <div class="small text-muted mt-1">
            <?= $selectedClient ? 'Gross billed to this party' : 'Total non-cancelled invoices across all clients' ?>
          </div>
        </div>
      </div>
    </div>

    <!-- 2. Total Collected -->
    <div class="col-12 col-md-4">
      <div class="card h-100 shadow-sm border-0" style="border-radius:12px;border-left:5px solid #059669!important;">
        <div class="card-body p-3 p-md-4">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="text-muted small fw-bold text-uppercase" style="letter-spacing:0.5px">
              Total Received
            </span>
            <div style="width:36px;height:36px;border-radius:8px;background:#ECFDF5;display:flex;align-items:center;justify-content:center;color:#059669">
              <i class="bi bi-check2-circle fs-5"></i>
            </div>
          </div>
          <div class="fs-3 fw-bold text-success" style="font-family:var(--font-mono)">
            <?= fmtMoney($partyStats['total_received'], $user['default_currency'] ?? 'PKR') ?>
          </div>
          <div class="small text-muted mt-1">
            Total payments collected &amp; reconciled
          </div>
        </div>
      </div>
    </div>

    <!-- 3. Outstanding Balance -->
    <div class="col-12 col-md-4">
      <?php
      $bal = $partyStats['balance_due'];
      $balColor = ($bal > 0) ? '#DC2626' : (($bal < 0) ? '#2563EB' : '#059669');
      $balBg    = ($bal > 0) ? '#FEF2F2' : (($bal < 0) ? '#EFF6FF' : '#ECFDF5');
      ?>
      <div class="card h-100 shadow-sm border-0" style="border-radius:12px;border-left:5px solid <?= $balColor ?>!important;">
        <div class="card-body p-3 p-md-4">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="text-muted small fw-bold text-uppercase" style="letter-spacing:0.5px">
              Outstanding Due
            </span>
            <div style="width:36px;height:36px;border-radius:8px;background:<?= $balBg ?>;display:flex;align-items:center;justify-content:center;color:<?= $balColor ?>">
              <i class="bi bi-hourglass-split fs-5"></i>
            </div>
          </div>
          <div class="fs-3 fw-bold" style="color:<?= $balColor ?>;font-family:var(--font-mono)">
            <?= fmtMoney(abs($bal), $user['default_currency'] ?? 'PKR') ?>
            <?php if ($bal < 0): ?><span class="fs-6 fw-normal text-muted">(Advance)</span><?php endif; ?>
          </div>
          <div class="small mt-1" style="color:<?= $balColor ?>">
            <?php if ($bal > 0): ?>
              <i class="bi bi-exclamation-triangle-fill me-1"></i> Client owes this pending balance
            <?php elseif ($bal < 0): ?>
              <i class="bi bi-info-circle-fill me-1"></i> Client has an advance credit balance
            <?php else: ?>
              <i class="bi bi-patch-check-fill me-1"></i> All accounts 100% settled
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Filters Bar -->
  <div class="card mb-4 shadow-sm border-0">
    <div class="card-body py-3">
      <form method="GET" action="" class="row g-2 align-items-end">
        <div class="col-12 col-md-4">
          <label class="form-label small fw-bold text-muted mb-1">Select Party / Client</label>
          <select name="client_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="0">— All Parties / Clients —</option>
            <?php foreach ($allClients as $cl): ?>
            <option value="<?= $cl['id'] ?>" <?= $filterClientId === (int)$cl['id'] ? 'selected' : '' ?>>
              <?= e($cl['name']) ?><?= !empty($cl['company']) ? ' — ' . e($cl['company']) : '' ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small fw-bold text-muted mb-1">Method</label>
          <select name="method" class="form-select form-select-sm">
            <option value="">All Methods</option>
            <?php foreach (['Bank Transfer', 'Habib Metropolitan Bank', 'JazzCash', 'Easypaisa', 'Cash', 'Payoneer', 'Cheque'] as $m): ?>
            <option value="<?= e($m) ?>" <?= $filterMethod === $m ? 'selected' : '' ?>><?= e($m) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small fw-bold text-muted mb-1">Date From</label>
          <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filterFrom) ?>">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label small fw-bold text-muted mb-1">Date To</label>
          <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filterTo) ?>">
        </div>
        <div class="col-6 col-md-2 d-flex gap-1">
          <button type="submit" class="btn btn-primary btn-sm flex-fill">
            <i class="bi bi-filter me-1"></i>Filter
          </button>
          <a href="<?= APP_URL ?>/payments.php" class="btn btn-outline-secondary btn-sm" title="Reset Filters">
            <i class="bi bi-x-lg"></i>
          </a>
        </div>
      </form>
    </div>
  </div>

  <?php if ($filterClientId <= 0): ?>
  <!-- ══════════════════════════════════════════════════════════════
       VIEW A: ALL PARTIES LEDGER SUMMARY TABLE
       ══════════════════════════════════════════════════════════════ -->
  <div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
      <h5 class="mb-0 fw-bold" style="font-family:var(--font-display)">
        <i class="bi bi-people-fill text-primary me-2"></i>Party-wise Ledger Overview
      </h5>
      <span class="badge bg-light text-muted border"><?= count($partySummaryList) ?> parties</span>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0" style="font-size:0.9rem">
        <thead class="table-light">
          <tr>
            <th>Party / Client</th>
            <th class="text-end">Total Invoiced</th>
            <th class="text-end">Total Received</th>
            <th class="text-end">Balance Due</th>
            <th class="text-center">Oldest Unsettled Bill (FIFO)</th>
            <th class="text-end">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($partySummaryList)): ?>
          <tr>
            <td colspan="6" class="text-center py-4 text-muted">
              No clients found. Add clients and create invoices to track party payments.
            </td>
          </tr>
          <?php else: ?>
          <?php foreach ($partySummaryList as $p): ?>
          <?php
          $pBal = (float)$p['total_billed'] - (float)$p['total_received'];
          $pBalColor = ($pBal > 0.01) ? 'text-danger' : (($pBal < -0.01) ? 'text-primary' : 'text-success');
          ?>
          <tr>
            <td>
              <a href="?client_id=<?= (int)$p['id'] ?>" class="fw-bold text-dark text-decoration-none">
                <?= e($p['name']) ?>
              </a>
              <?php if (!empty($p['company'])): ?>
              <div class="text-muted small"><?= e($p['company']) ?></div>
              <?php endif; ?>
            </td>
            <td class="text-end fw-semibold" style="font-family:var(--font-mono)">
              <?= fmtMoney((float)$p['total_billed'], $user['default_currency'] ?? 'PKR') ?>
            </td>
            <td class="text-end fw-semibold text-success" style="font-family:var(--font-mono)">
              <?= fmtMoney((float)$p['total_received'], $user['default_currency'] ?? 'PKR') ?>
            </td>
            <td class="text-end fw-bold <?= $pBalColor ?>" style="font-family:var(--font-mono);font-size:0.95rem">
              <?= fmtMoney(abs($pBal), $user['default_currency'] ?? 'PKR') ?>
              <?php if ($pBal > 0.01): ?>
              <div class="small fw-normal text-danger">Due</div>
              <?php elseif ($pBal < -0.01): ?>
              <div class="small fw-normal text-primary">Advance</div>
              <?php else: ?>
              <div class="small fw-normal text-success">Cleared</div>
              <?php endif; ?>
            </td>
            <td class="text-center">
              <?php if (!empty($p['oldest_unpaid_num'])): ?>
              <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">
                <i class="bi bi-clock-history me-1"></i>#<?= e($p['oldest_unpaid_num']) ?> (<?= fmtDate($p['oldest_unpaid_date']) ?>)
              </span>
              <?php else: ?>
              <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                <i class="bi bi-check-all me-1"></i>All Invoices Paid
              </span>
              <?php endif; ?>
            </td>
            <td class="text-end">
              <div class="btn-group btn-group-sm">
                <a href="?client_id=<?= (int)$p['id'] ?>" class="btn btn-outline-primary" title="View Full Ledger">
                  <i class="bi bi-journal-text me-1"></i>Ledger
                </a>
                <button type="button" class="btn btn-primary" title="Record Payment"
                        data-bs-toggle="modal" data-bs-target="#recordPaymentModal"
                        onclick="initPaymentModal(<?= (int)$p['id'] ?>)">
                  <i class="bi bi-plus"></i> Pay
                </button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php else: ?>
  <!-- ══════════════════════════════════════════════════════════════
       VIEW B: SINGLE PARTY FIFO QUEUE & INVOICES STATUS
       ══════════════════════════════════════════════════════════════ -->
  <div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-bold" style="font-family:var(--font-display)">
          <i class="bi bi-receipt-cutoff text-primary me-2"></i>Invoices Settlement Queue (FIFO Order)
        </h5>
        <div class="small text-muted">Oldest invoice is automatically cleared first when payments arrive.</div>
      </div>
      <button type="button" class="btn btn-primary btn-sm"
              data-bs-toggle="modal" data-bs-target="#recordPaymentModal"
              onclick="initPaymentModal(<?= $filterClientId ?>)">
        <i class="bi bi-plus-lg me-1"></i>Record Payment for <?= e($selectedClient['name']) ?>
      </button>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0" style="font-size:0.88rem">
        <thead class="table-light">
          <tr>
            <th>Priority (FIFO)</th>
            <th>Invoice #</th>
            <th>Invoice Date</th>
            <th>Due Date</th>
            <th>Status</th>
            <th class="text-end">Total Billed</th>
            <th class="text-end">Amount Paid</th>
            <th class="text-end">Balance Remaining</th>
            <th class="text-center">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($partyInvoicesQueue)): ?>
          <tr>
            <td colspan="9" class="text-center py-4 text-muted">No invoices found for this party.</td>
          </tr>
          <?php else: ?>
          <?php
          $fifoPriority = 1;
          foreach ($partyInvoicesQueue as $inv):
              $effTot = ((float)$inv['net_payable'] > 0) ? (float)$inv['net_payable'] : (float)$inv['total'];
              $pPaid  = (float)$inv['amount_paid'];
              $rem    = max(0.0, round($effTot - $pPaid, 2));
              $isPaid = ($inv['status'] === 'paid');
          ?>
          <tr class="<?= $isPaid ? 'table-light text-muted' : '' ?>">
            <td>
              <?php if (!$isPaid): ?>
              <span class="badge bg-primary px-2 py-1">
                #<?= $fifoPriority++ ?> in Line
              </span>
              <?php else: ?>
              <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                <i class="bi bi-check2"></i> Settled
              </span>
              <?php endif; ?>
            </td>
            <td>
              <a href="<?= APP_URL ?>/invoice_view.php?id=<?= $inv['id'] ?>" class="fw-bold text-dark text-decoration-none">
                #<?= e($inv['invoice_number']) ?>
              </a>
            </td>
            <td><?= fmtDate($inv['invoice_date']) ?></td>
            <td><?= fmtDate($inv['due_date']) ?></td>
            <td><?= statusBadge($inv['status']) ?></td>
            <td class="text-end fw-semibold" style="font-family:var(--font-mono)">
              <?= fmtMoney($effTot, $inv['currency']) ?>
            </td>
            <td class="text-end fw-semibold text-success" style="font-family:var(--font-mono)">
              <?= fmtMoney($pPaid, $inv['currency']) ?>
            </td>
            <td class="text-end fw-bold <?= $rem > 0 ? 'text-danger' : 'text-muted' ?>" style="font-family:var(--font-mono)">
              <?= fmtMoney($rem, $inv['currency']) ?>
            </td>
            <td class="text-center">
              <a href="<?= APP_URL ?>/invoice_view.php?id=<?= $inv['id'] ?>" class="btn btn-outline-secondary btn-sm" title="View Invoice">
                <i class="bi bi-eye"></i>
              </a>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <!-- ══════════════════════════════════════════════════════════════
       PAYMENT TRANSACTION RECORDS (HISTORY)
       ══════════════════════════════════════════════════════════════ -->
  <div class="card shadow-sm border-0">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
      <h5 class="mb-0 fw-bold" style="font-family:var(--font-display)">
        <i class="bi bi-journal-check text-primary me-2"></i>Payment Receipts &amp; Transaction History
      </h5>
      <span class="badge bg-light text-muted border"><?= count($paymentsList) ?> transaction<?= count($paymentsList) !== 1 ? 's' : '' ?></span>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0" style="font-size:0.88rem">
        <thead class="table-light">
          <tr>
            <th>Receipt #</th>
            <th>Date</th>
            <th>Party / Client</th>
            <th>Method</th>
            <th>Reference / Trx ID</th>
            <th class="text-end">Amount Received</th>
            <th>Invoices Cleared (FIFO)</th>
            <th class="text-center">Receipt Slip</th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($paymentsList)): ?>
          <tr>
            <td colspan="9" class="text-center py-5 text-muted">
              <i class="bi bi-cash-coin fs-1 d-block mb-2 text-muted opacity-50"></i>
              No payments recorded yet. Click "Record Payment" to receive payments and auto-clear client invoices.
            </td>
          </tr>
          <?php else: ?>
          <?php foreach ($paymentsList as $pay): ?>
          <?php $allocs = $allocationsByPayment[$pay['id']] ?? []; ?>
          <tr>
            <td class="fw-bold" style="font-family:var(--font-mono)">
              #RCP-<?= str_pad((string)$pay['id'], 4, '0', STR_PAD_LEFT) ?>
            </td>
            <td><?= fmtDate($pay['payment_date']) ?></td>
            <td>
              <a href="?client_id=<?= (int)$pay['client_id'] ?>" class="fw-bold text-dark text-decoration-none">
                <?= e($pay['client_name']) ?>
              </a>
              <?php if (!empty($pay['client_company'])): ?>
              <div class="text-muted small"><?= e($pay['client_company']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge bg-light text-dark border">
                <i class="bi bi-wallet2 me-1"></i><?= e($pay['payment_method']) ?>
              </span>
            </td>
            <td>
              <?php if (!empty($pay['reference'])): ?>
              <span class="font-monospace small text-dark fw-bold"><?= e($pay['reference']) ?></span>
              <?php else: ?>
              <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
            <td class="text-end fw-bold text-success" style="font-family:var(--font-mono);font-size:0.95rem">
              <?= fmtMoney((float)$pay['amount'], $user['default_currency'] ?? 'PKR') ?>
            </td>
            <td>
              <?php if (!empty($allocs)): ?>
                <div class="d-flex flex-wrap gap-1">
                  <?php foreach ($allocs as $al): ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle small">
                    #<?= e($al['invoice_number']) ?> (<?= fmtMoney((float)$al['allocated_amount'], $user['default_currency'] ?? 'PKR') ?>)
                  </span>
                  <?php endforeach; ?>
                </div>
              <?php elseif ((float)$pay['unallocated_amount'] > 0): ?>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle small">
                  Advance Credit (<?= fmtMoney((float)$pay['unallocated_amount'], $user['default_currency'] ?? 'PKR') ?>)
                </span>
              <?php else: ?>
                <span class="text-muted small">No allocation</span>
              <?php endif; ?>
            </td>
            <td class="text-center">
              <?php if (!empty($pay['receipt_path']) && file_exists(UPLOADS_DIR . $pay['receipt_path'])): ?>
              <a href="<?= UPLOADS_URL . e($pay['receipt_path']) ?>" target="_blank" class="btn btn-sm btn-light border" title="View Receipt Slip">
                <i class="bi bi-paperclip text-primary"></i> View
              </a>
              <?php else: ?>
              <span class="text-muted small">—</span>
              <?php endif; ?>
            </td>
            <td class="text-end">
              <div class="d-inline-flex gap-1 align-items-center">
                <?php
                $payPhone = preg_replace('/[^0-9]/', '', $pay['client_phone'] ?? '');
                if (str_starts_with($payPhone, '03')) { $payPhone = '92' . substr($payPhone, 1); }
                $bizTitle = $user['company_name'] ?? $user['name'] ?? APP_NAME;
                $cur = $user['default_currency'] ?? 'PKR';

                $clearedTxt = '';
                if (!empty($allocs)) {
                    $clearedTxt = implode(', ', array_map(fn($a) => '#' . $a['invoice_number'], $allocs));
                } elseif ((float)$pay['unallocated_amount'] > 0) {
                    $clearedTxt = 'Advance Credit Balance';
                }

                $waReceiptMsg = "Salam " . ($pay['client_name'] ?: 'Customer') . "!\n"
                    . "Payment Received with thanks ✅\n"
                    . "• Receipt #: RCP-" . str_pad((string)$pay['id'], 4, '0', STR_PAD_LEFT) . "\n"
                    . "• Amount: " . fmtMoney((float)$pay['amount'], $cur) . "\n"
                    . "• Method: " . $pay['payment_method'] . (!empty($pay['reference']) ? " (Ref: " . $pay['reference'] . ")" : "") . "\n"
                    . "• Date: " . fmtDate($pay['payment_date']) . "\n"
                    . (!empty($clearedTxt) ? "• Settled against: " . $clearedTxt . "\n" : "")
                    . "\nThank you for choosing " . $bizTitle . "!";
                $waReceiptUrl = "https://api.whatsapp.com/send?phone=" . urlencode($payPhone) . "&text=" . urlencode($waReceiptMsg);
                ?>
                <a href="<?= e($waReceiptUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success" title="Send Receipt on WhatsApp">
                  <i class="bi bi-whatsapp"></i>
                </a>

                <form method="POST" action="" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this payment? All settled invoice balances will be reverted.')">
                  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                  <input type="hidden" name="delete_payment" value="1">
                  <input type="hidden" name="payment_id" value="<?= $pay['id'] ?>">
                  <input type="hidden" name="return_client_id" value="<?= $filterClientId ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Payment & Revert FIFO Settlement">
                    <i class="bi bi-trash3"></i>
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</main>

<!-- ══════════════════════════════════════════════════════════════
     MODAL: RECORD PARTY PAYMENT (WITH LIVE FIFO SIMULATOR)
     ══════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="recordPaymentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border-radius:14px">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" style="font-family:var(--font-display)">
          <i class="bi bi-cash-stack me-2 text-primary"></i>Record Party Payment
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" action="" enctype="multipart/form-data" id="recordPaymentForm">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="record_payment" value="1">

        <div class="modal-body p-4">
          <div class="alert alert-info py-2 px-3 small mb-3" style="border-left:4px solid #4F46E5">
            <i class="bi bi-info-circle-fill me-1"></i>
            <strong>FIFO Settlement:</strong> Is party ki jo oldest (sabse pehle ki) invoice hogi woh sabse pehle clear hogi, phir uske baad wali.
          </div>

          <div class="row g-3">
            <!-- 1. Party -->
            <div class="col-12 col-md-6">
              <label class="form-label fw-bold">Select Party / Client <span class="text-danger">*</span></label>
              <select name="client_id" id="modal_client_id" class="form-select" required onchange="fetchFifoPreview()">
                <option value="">— Choose Client / Party —</option>
                <?php foreach ($allClients as $c): ?>
                <option value="<?= $c['id'] ?>" <?= $filterClientId === (int)$c['id'] ? 'selected' : '' ?>>
                  <?= e($c['name']) ?><?= !empty($c['company']) ? ' (' . e($c['company']) . ')' : '' ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- 2. Amount -->
            <div class="col-12 col-md-6">
              <label class="form-label fw-bold">Amount Received <span class="text-danger">*</span></label>
              <div class="input-group">
                <span class="input-group-text"><?= e($user['default_currency'] ?? 'PKR') ?></span>
                <input type="number" name="amount" id="modal_amount" class="form-control"
                       step="0.01" min="0.01" placeholder="e.g. 50000" required oninput="fetchFifoPreview()">
              </div>
            </div>

            <!-- 3. Date -->
            <div class="col-12 col-md-4">
              <label class="form-label fw-bold">Payment Date <span class="text-danger">*</span></label>
              <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>

            <!-- 4. Method -->
            <div class="col-12 col-md-4">
              <label class="form-label fw-bold">Payment Method</label>
              <select name="payment_method" class="form-select">
                <option value="Habib Metropolitan Bank">Habib Metropolitan Bank</option>
                <option value="Bank Transfer">Bank Transfer (General)</option>
                <option value="JazzCash">JazzCash</option>
                <option value="Easypaisa">Easypaisa</option>
                <option value="Cash">Cash</option>
                <option value="Payoneer">Payoneer</option>
                <option value="Cheque">Cheque</option>
              </select>
            </div>

            <!-- 5. Ref -->
            <div class="col-12 col-md-4">
              <label class="form-label fw-bold">Transaction / Ref ID</label>
              <input type="text" name="reference" class="form-control" placeholder="Trx ID / Cheque #">
            </div>

            <!-- 6. Receipt Slip Upload -->
            <div class="col-12">
              <label class="form-label fw-bold">Payment Receipt / Screenshot (Optional)</label>
              <input type="file" name="receipt" class="form-control" accept="image/*,.pdf">
              <div class="form-text">Attach transfer receipt, bank deposit slip, or JazzCash/Easypaisa screenshot.</div>
            </div>

            <!-- 7. Notes -->
            <div class="col-12">
              <label class="form-label fw-bold">Notes / Remarks</label>
              <textarea name="notes" class="form-control" rows="2" placeholder="e.g. Received via online mobile app transfer"></textarea>
            </div>
          </div>

          <!-- Live FIFO Settlement Simulator Box -->
          <div class="mt-4 p-3 rounded-3" style="background:#F8FAFC;border:1px solid #E2E8F0">
            <h6 class="fw-bold mb-2 text-primary" style="font-size:0.9rem">
              <i class="bi bi-arrow-down-up me-1"></i>Live Settlement Preview (Oldest Invoice First):
            </h6>
            <div id="fifoPreviewContainer">
              <div class="text-muted small py-2">
                Party aur payment amount select karein taake settlement preview live dikhe.
              </div>
            </div>
          </div>

        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary px-4 fw-bold">
            <i class="bi bi-check2-circle me-1"></i>Confirm &amp; Settle Invoices
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
function initPaymentModal(clientId) {
  const select = document.getElementById('modal_client_id');
  if (select && clientId > 0) {
    select.value = clientId;
    fetchFifoPreview();
  }
}

async function fetchFifoPreview() {
  const clientId = document.getElementById('modal_client_id')?.value;
  const amount   = parseFloat(document.getElementById('modal_amount')?.value) || 0;
  const container = document.getElementById('fifoPreviewContainer');
  if (!container) return;

  if (!clientId || clientId === '0') {
    container.innerHTML = '<div class="text-muted small py-2">Please select a party first.</div>';
    return;
  }

  try {
    const res = await fetch(`<?= APP_URL ?>/payments.php?action=preview_fifo&client_id=${clientId}&amount=${amount}`);
    const data = await res.json();

    if (!data.success || !data.invoices || data.invoices.length === 0) {
      container.innerHTML = '<div class="text-success small py-2"><i class="bi bi-check-circle-fill me-1"></i>This party has no pending invoices. Entire amount will be stored as advance credit balance.</div>';
      return;
    }

    let html = '<div class="table-responsive"><table class="table table-sm table-bordered bg-white mb-1" style="font-size:0.8rem">';
    html += '<thead class="table-light"><tr><th>Oldest First</th><th>Invoice #</th><th>Due Date</th><th class="text-end">Pending Due</th><th class="text-end">Will Settle</th><th>Resulting Status</th></tr></thead><tbody>';

    let priority = 1;
    data.invoices.forEach(inv => {
      const willSettle = inv.will_allocate > 0;
      const statusBadge = inv.will_clear
        ? '<span class="badge bg-success">100% Cleared (Paid)</span>'
        : (inv.will_allocate > 0
            ? `<span class="badge bg-warning text-dark">Partial (${inv.new_balance.toFixed(2)} remaining)</span>`
            : '<span class="badge bg-secondary">Pending</span>');

      html += `<tr>
        <td class="fw-bold">#${priority++}</td>
        <td class="fw-bold">#${inv.invoice_number}</td>
        <td>${inv.due_date}</td>
        <td class="text-end">${inv.balance_due.toFixed(2)}</td>
        <td class="text-end fw-bold ${willSettle ? 'text-success' : 'text-muted'}">${inv.will_allocate.toFixed(2)}</td>
        <td>${statusBadge}</td>
      </tr>`;
    });

    html += '</tbody></table></div>';

    if (data.unallocated > 0) {
      html += `<div class="small text-primary fw-semibold mt-1"><i class="bi bi-info-circle me-1"></i>Remaining Rs. ${data.unallocated.toFixed(2)} will be saved as Advance Credit Balance.</div>`;
    }

    container.innerHTML = html;
  } catch(err) {
    container.innerHTML = '<div class="text-danger small py-2">Failed to load preview.</div>';
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
