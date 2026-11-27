<?php
/**
 * InvoQuick — dashboard.php
 * Main dashboard with stats and recent invoices.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user = getCurrentUser();
$db   = getDB();

// Auto-detect and mark overdue invoices (no cron needed)
autoMarkOverdue((int)$user['id']);


// ── Stats ────────────────────────────────────────────────────
$statsStmt = $db->prepare(
    "SELECT
        COUNT(*) AS total_invoices,
        COALESCE(SUM(amount_paid), 0) AS total_earned,
        COALESCE(SUM(CASE WHEN status != 'cancelled' THEN GREATEST(0.00, (CASE WHEN net_payable > 0 THEN net_payable ELSE total END) - amount_paid) ELSE 0 END), 0) AS outstanding,
        SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) AS overdue_count
     FROM invoices
     WHERE user_id = ?"
);
$statsStmt->execute([$user['id']]);
$stats = $statsStmt->fetch();

// ── Recent Invoices (last 10) ────────────────────────────────
$recentStmt = $db->prepare(
    "SELECT i.id, i.invoice_number, i.status, i.invoice_date, i.due_date,
            i.total, i.currency,
            c.name AS client_name, c.company AS client_company
     FROM invoices i
     JOIN clients c ON c.id = i.client_id
     WHERE i.user_id = ?
     ORDER BY i.created_at DESC
     LIMIT 10"
);
$recentStmt->execute([$user['id']]);
$recentInvoices = $recentStmt->fetchAll();

// ── Handle Delete ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_invoice'])) {
    checkCsrf();
    $delId = (int)($_POST['invoice_id'] ?? 0);
    $stmt  = $db->prepare("DELETE FROM invoices WHERE id = ? AND user_id = ?");
    $stmt->execute([$delId, $user['id']]);
    flash('success', 'Invoice deleted.');
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

// Free plan usage
$invoiceCount = (int)$stats['total_invoices'];
$atLimit      = $user['plan'] === 'free' && $invoiceCount >= FREE_INVOICE_LIMIT;

// Pending manual payment proofs check
$pendingProofsStmt = $db->prepare(
    "SELECT COUNT(*) FROM invoices WHERE user_id = ? AND manual_payment_status = 'submitted' AND status != 'paid'"
);
$pendingProofsStmt->execute([$user['id']]);
$pendingProofsCount = (int)$pendingProofsStmt->fetchColumn();

// Pending membership upgrade requests check
$pendingMembStmt = $db->query(
    "SELECT m.*, u.name AS subscriber_name, u.email AS subscriber_email
     FROM membership_requests m
     JOIN users u ON u.id = m.user_id
     WHERE m.status = 'pending'
     ORDER BY m.created_at DESC"
);
$pendingMemberships = $pendingMembStmt->fetchAll();

// Open support complaints check (for Admin)
$openTicketsCount = 0;
if ((int)$user['id'] === 1) {
    $tCheck = $db->query("SELECT COUNT(*) FROM support_tickets WHERE status = 'open'");
    $openTicketsCount = (int)$tCheck->fetchColumn();
}

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
  <?php showFlash(); ?>

  <!-- Page header -->
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
    <div>
      <h1 class="page-title">Dashboard</h1>
      <p class="page-subtitle">Welcome back, <?= e(explode(' ', $user['name'])[0]) ?>! 👋</p>
    </div>
    <a href="<?= APP_URL ?>/invoice_form.php" class="btn btn-primary">
      <i class="bi bi-plus-lg me-1"></i>New Invoice
    </a>
  </div>

  <!-- Open User Complaints Alert (Admin Only) -->
  <?php if ((int)$user['id'] === 1 && $openTicketsCount > 0): ?>
  <div class="alert alert-warning mb-3 shadow-sm border-2 border-warning d-flex align-items-center justify-content-between flex-wrap gap-2">
    <div>
      <i class="bi bi-exclamation-triangle-fill me-2 text-warning fs-5"></i>
      <strong>You have <?= $openTicketsCount ?> open User Complaint(s) / Feedback!</strong>
      <div class="small mt-1 text-muted">A user has reported an issue or problem that needs review and fixing.</div>
    </div>
    <a href="<?= APP_URL ?>/feedback.php?view=all" class="btn btn-sm btn-warning text-dark fw-bold">
      <i class="bi bi-eye me-1"></i>View &amp; Resolve Complaints
    </a>
  </div>
  <?php endif; ?>

  <!-- Pending Membership Upgrades Alert -->
  <?php if (!empty($pendingMemberships)): ?>
  <?php foreach ($pendingMemberships as $pMem): ?>
  <div class="alert alert-primary mb-3 shadow-sm border-2 border-primary d-flex align-items-center justify-content-between flex-wrap gap-2">
    <div>
      <i class="bi bi-stars me-2 text-primary fs-5"></i>
      <strong>New <?= ucfirst($pMem['plan']) ?> Membership Upgrade Request!</strong>
      <div class="small mt-1 text-muted">
        User: <strong><?= e($pMem['subscriber_name']) ?></strong> (<?= e($pMem['subscriber_email']) ?>) &bull;
        Method: <strong><?= e($pMem['payment_method']) ?></strong> &bull;
        Trx ID: <span class="badge bg-dark font-monospace"><?= e($pMem['payment_ref']) ?></span>
      </div>
      <?php if (!empty($pMem['receipt_path'])): ?>
      <div class="mt-1">
        <a href="<?= APP_URL ?>/uploads/<?= e($pMem['receipt_path']) ?>" target="_blank" class="small text-decoration-none">
          <i class="bi bi-image me-1"></i>View Uploaded Receipt
        </a>
      </div>
      <?php endif; ?>
    </div>
    <div class="d-flex gap-2">
      <form method="POST" action="<?= APP_URL ?>/approve_membership.php" class="d-inline">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="request_id" value="<?= $pMem['id'] ?>">
        <input type="hidden" name="action" value="approve">
        <button type="submit" class="btn btn-success btn-sm fw-bold">
          <i class="bi bi-check-circle-fill me-1"></i>Approve &amp; Activate <?= ucfirst($pMem['plan']) ?>
        </button>
      </form>
    </div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>

  <!-- Pending Proofs Alert -->
  <?php if ($pendingProofsCount > 0): ?>
  <div class="alert alert-warning mb-4 shadow-sm border-2 border-warning d-flex align-items-center justify-content-between flex-wrap gap-2">
    <div>
      <i class="bi bi-bell-fill me-2 text-warning fs-5"></i>
      <strong>You have <?= $pendingProofsCount ?> payment proof<?= $pendingProofsCount > 1 ? 's' : '' ?> submitted by clients awaiting verification!</strong>
    </div>
    <a href="<?= APP_URL ?>/invoices.php" class="btn btn-warning btn-sm fw-bold">
      <i class="bi bi-eye me-1"></i>View &amp; Approve
    </a>
  </div>
  <?php endif; ?>

  <!-- Free plan banner -->
  <?php if ($user['plan'] === 'free'): ?>
  <div class="plan-banner mb-4">
    <i class="bi bi-info-circle-fill text-warning fs-5"></i>
    <div class="flex-grow-1">
      <strong><?= $invoiceCount ?>/<?= FREE_INVOICE_LIMIT ?> invoices used</strong>
      <?php if ($atLimit): ?>
        — You've reached the free plan limit.
      <?php else: ?>
        on the free plan. <?= FREE_INVOICE_LIMIT - $invoiceCount ?> remaining.
      <?php endif; ?>
    </div>
    <a href="<?= APP_URL ?>/pricing.php" class="btn btn-warning btn-sm fw-semibold">
      <i class="bi bi-stars me-1"></i>Upgrade for Unlimited
    </a>
  </div>
  <?php endif; ?>

  <!-- Stats Grid -->
  <div class="row g-3 mb-4">

    <div class="col-6 col-lg-3">
      <div class="stat-card indigo">
        <div class="d-flex align-items-start justify-content-between">
          <div>
            <div class="stat-label">Total Invoices</div>
            <div class="stat-value"><?= number_format((int)$stats['total_invoices']) ?></div>
            <div class="stat-sub">All time</div>
          </div>
          <div class="stat-icon indigo"><i class="bi bi-file-earmark-text-fill"></i></div>
        </div>
      </div>
    </div>

    <div class="col-6 col-lg-3">
      <div class="stat-card green">
        <div class="d-flex align-items-start justify-content-between">
          <div>
            <div class="stat-label">Total Earned</div>
            <div class="stat-value" style="font-size:1.4rem">
              <?= fmtMoney((float)$stats['total_earned'], $user['default_currency']) ?>
            </div>
            <div class="stat-sub">Paid invoices</div>
          </div>
          <div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
        </div>
      </div>
    </div>

    <div class="col-6 col-lg-3">
      <div class="stat-card amber">
        <div class="d-flex align-items-start justify-content-between">
          <div>
            <div class="stat-label">Outstanding</div>
            <div class="stat-value" style="font-size:1.4rem">
              <?= fmtMoney((float)$stats['outstanding'], $user['default_currency']) ?>
            </div>
            <div class="stat-sub">Sent + overdue</div>
          </div>
          <div class="stat-icon amber"><i class="bi bi-clock-fill"></i></div>
        </div>
      </div>
    </div>

    <div class="col-6 col-lg-3">
      <div class="stat-card red">
        <div class="d-flex align-items-start justify-content-between">
          <div>
            <div class="stat-label">Overdue</div>
            <div class="stat-value"><?= (int)$stats['overdue_count'] ?></div>
            <div class="stat-sub">Need attention</div>
          </div>
          <div class="stat-icon red"><i class="bi bi-exclamation-triangle-fill"></i></div>
        </div>
      </div>
    </div>

  </div>

  <!-- Recent Invoices -->
  <div class="card">
    <div class="card-header d-flex align-items-center justify-content-between py-3 px-4">
      <h5 class="mb-0" style="font-family:var(--font-display);font-weight:700">
        <i class="bi bi-clock-history me-2 text-muted"></i>Recent Invoices
      </h5>
      <a href="<?= APP_URL ?>/invoices.php" class="btn btn-sm btn-outline-primary">
        View All <i class="bi bi-arrow-right ms-1"></i>
      </a>
    </div>

    <?php if (empty($recentInvoices)): ?>
    <div class="empty-state">
      <i class="bi bi-file-earmark-plus empty-state-icon"></i>
      <div class="empty-state-title">No invoices yet</div>
      <p class="empty-state-text">Create your first invoice and start getting paid professionally.</p>
      <a href="<?= APP_URL ?>/invoice_form.php" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1"></i>Create First Invoice
      </a>
    </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-app mb-0">
        <thead>
          <tr>
            <th>Invoice #</th>
            <th>Client</th>
            <th>Date</th>
            <th>Due Date</th>
            <th>Amount</th>
            <th>Status</th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentInvoices as $inv): ?>
          <tr>
            <td>
              <a href="<?= APP_URL ?>/invoice_view.php?id=<?= $inv['id'] ?>"
                 class="inv-number text-decoration-none">
                <?= e($inv['invoice_number']) ?>
              </a>
            </td>
            <td>
              <div class="fw-semibold" style="font-size:.875rem"><?= e($inv['client_name']) ?></div>
              <?php if ($inv['client_company']): ?>
              <div class="text-muted" style="font-size:.78rem"><?= e($inv['client_company']) ?></div>
              <?php endif; ?>
            </td>
            <td style="font-size:.85rem"><?= date('M j, Y', strtotime($inv['invoice_date'])) ?></td>
            <td style="font-size:.85rem">
              <?php
              $isOverdue = $inv['status'] !== 'paid' && strtotime($inv['due_date']) < time();
              ?>
              <span class="<?= $isOverdue ? 'text-danger fw-semibold' : '' ?>">
                <?= date('M j, Y', strtotime($inv['due_date'])) ?>
              </span>
            </td>
            <td class="amount-cell"><?= fmtMoney((float)$inv['total'], $inv['currency']) ?></td>
            <td><?= statusBadge($inv['status']) ?></td>
            <td class="text-end">
              <div class="d-flex gap-1 justify-content-end">
                <a href="<?= APP_URL ?>/invoice_view.php?id=<?= $inv['id'] ?>"
                   class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="View">
                  <i class="bi bi-eye"></i>
                </a>
                <a href="<?= APP_URL ?>/invoice_form.php?id=<?= $inv['id'] ?>"
                   class="btn btn-sm btn-outline-secondary" data-bs-toggle="tooltip" title="Edit">
                  <i class="bi bi-pencil"></i>
                </a>
                <button type="button" class="btn btn-sm btn-outline-danger"
                        data-bs-toggle="tooltip" title="Delete"
                        onclick="confirmDelete('Delete invoice <?= e($inv['invoice_number']) ?>?', 'del_<?= $inv['id'] ?>')">
                  <i class="bi bi-trash3"></i>
                </button>
                <form id="del_<?= $inv['id'] ?>" method="POST" action="" class="d-none">
                  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                  <input type="hidden" name="delete_invoice" value="1">
                  <input type="hidden" name="invoice_id" value="<?= $inv['id'] ?>">
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
