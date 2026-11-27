<?php
/**
 * InvoQuick — invoices.php
 * Invoice list with filters, pagination, bulk actions.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user = getCurrentUser();
$db   = getDB();

// ── Handle POST actions ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    // Single: delete (Auto-create restore point first)
    if (isset($_POST['delete_invoice'])) {
        $id = (int)($_POST['invoice_id'] ?? 0);
        createAutomatedBackup((int)$user['id'], 'pre_delete', true);
        $db->prepare("DELETE FROM invoices WHERE id = ? AND user_id = ?")->execute([$id, $user['id']]);
        flash('success', 'Invoice deleted. An automatic restore point was saved in <a href="' . APP_URL . '/backup.php" class="alert-link">Offline Backup</a> in case you need to recover it.');
        header('Location: ' . APP_URL . '/invoices.php');
        exit;
    }

    // Single: mark paid
    if (isset($_POST['mark_paid'])) {
        $id = (int)($_POST['invoice_id'] ?? 0);
        $db->prepare("UPDATE invoices SET status='paid', amount_paid = CASE WHEN net_payable > 0 THEN net_payable ELSE total END, paid_at=NOW(), updated_at=NOW() WHERE id = ? AND user_id = ?")->execute([$id, $user['id']]);
        flash('success', 'Invoice marked as paid.');
        header('Location: ' . APP_URL . '/invoices.php');
        exit;
    }

    // Single: send email
    if (isset($_POST['send_email'])) {
        $id   = (int)($_POST['invoice_id'] ?? 0);
        $stmt = $db->prepare(
            "SELECT i.*, c.name AS client_name, c.email AS client_email,
                    c.company, c.phone, c.address, c.city, c.country
             FROM invoices i JOIN clients c ON c.id = i.client_id
             WHERE i.id = ? AND i.user_id = ? LIMIT 1"
        );
        $stmt->execute([$id, $user['id']]);
        $inv = $stmt->fetch();
        if ($inv && $inv['client_email']) {
            if (empty($inv['public_token'])) {
                $token = makeToken(32);
                $db->prepare("UPDATE invoices SET public_token=?, status='sent', updated_at=NOW() WHERE id=?")->execute([$token, $id]);
                $inv['public_token'] = $token;
                $inv['status'] = 'sent';
            }
            $client = ['name' => $inv['client_name'], 'email' => $inv['client_email']];
            sendInvoiceMail($inv, $client, $user);
            flash('success', 'Invoice emailed to ' . $inv['client_email'] . '.');
        } else {
            flash('danger', 'Client has no email address.');
        }
        header('Location: ' . APP_URL . '/invoices.php');
        exit;
    }

    // Bulk action
    if (isset($_POST['bulk_action'])) {
        $action = $_POST['bulk_action'];
        $ids    = array_map('intval', $_POST['ids'] ?? []);
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            if ($action === 'delete') {
                createAutomatedBackup((int)$user['id'], 'pre_delete', true);
                $params = array_merge($ids, [$user['id']]);
                $db->prepare("DELETE FROM invoices WHERE id IN ($placeholders) AND user_id = ?")
                   ->execute($params);
                flash('success', count($ids) . ' invoice(s) deleted. An automatic restore point was saved in <a href="' . APP_URL . '/backup.php" class="alert-link">Offline Backup</a>.');
            } elseif ($action === 'mark_sent') {
                $params = array_merge($ids, [$user['id']]);
                $db->prepare("UPDATE invoices SET status='sent', updated_at=NOW() WHERE id IN ($placeholders) AND user_id = ?")
                   ->execute($params);
                flash('success', count($ids) . ' invoice(s) marked as sent.');
            }
        }
        header('Location: ' . APP_URL . '/invoices.php');
        exit;
    }
}

// ── GET filters ──────────────────────────────────────────────
$search    = trim($_GET['search']    ?? '');
$status    = trim($_GET['status']    ?? '');
$dateFrom  = trim($_GET['date_from'] ?? '');
$dateTo    = trim($_GET['date_to']   ?? '');
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 20;
$offset    = ($page - 1) * $perPage;

$where  = ["i.user_id = ?"];
$params = [$user['id']];

if ($search !== '') {
    $where[]  = "(i.invoice_number LIKE ? OR c.name LIKE ? OR c.company LIKE ?)";
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($status !== '') {
    $where[]  = "i.status = ?";
    $params[] = $status;
}
if ($dateFrom !== '') {
    $where[]  = "i.invoice_date >= ?";
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[]  = "i.invoice_date <= ?";
    $params[] = $dateTo;
}

$whereSQL = 'WHERE ' . implode(' AND ', $where);

// Count
$countStmt = $db->prepare(
    "SELECT COUNT(*) FROM invoices i JOIN clients c ON c.id = i.client_id $whereSQL"
);
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = (int)ceil($totalRows / $perPage);

// Fetch
$listParams   = array_merge($params, [$perPage, $offset]);
$listStmt     = $db->prepare(
    "SELECT i.id, i.invoice_number, i.status, i.invoice_date, i.due_date,
            i.total, i.net_payable, i.amount_paid, i.currency, i.public_token, i.manual_payment_status, i.manual_payment_ref,
            c.name AS client_name, c.company AS client_company, c.email AS client_email, c.phone AS client_phone
     FROM invoices i
     JOIN clients c ON c.id = i.client_id
     $whereSQL
     ORDER BY i.created_at DESC
     LIMIT ? OFFSET ?"
);
$listStmt->execute($listParams);
$invoices = $listStmt->fetchAll();

$pageTitle = 'Invoices';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
  <?php showFlash(); ?>

  <!-- Header -->
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
    <div>
      <h1 class="page-title">Invoices</h1>
      <p class="page-subtitle"><?= number_format($totalRows) ?> invoice<?= $totalRows !== 1 ? 's' : '' ?> total</p>
    </div>
    <a href="<?= APP_URL ?>/invoice_form.php" class="btn btn-primary">
      <i class="bi bi-plus-lg me-1"></i>New Invoice
    </a>
  </div>

  <!-- Filters -->
  <div class="card mb-3">
    <div class="card-body py-3">
      <form method="GET" action="" class="row g-2 align-items-end">
        <div class="col-12 col-md-4">
          <label class="form-label">Search</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" name="search" class="form-control"
                   placeholder="Invoice # or client name…"
                   value="<?= e($search) ?>">
          </div>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label">Status</label>
          <select name="status" class="form-select">
            <option value="">All Statuses</option>
            <?php foreach (['draft','sent','partially_paid','paid','overdue','cancelled'] as $s): ?>
            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>>
              <?= $s === 'partially_paid' ? 'Partially Paid' : ucfirst($s) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label">From Date</label>
          <input type="date" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label">To Date</label>
          <input type="date" name="date_to" class="form-control" value="<?= e($dateTo) ?>">
        </div>
        <div class="col-6 col-md-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-funnel-fill me-1"></i>Filter
          </button>
          <a href="<?= APP_URL ?>/invoices.php" class="btn btn-outline-secondary" title="Clear filters">
            <i class="bi bi-x-lg"></i>
          </a>
        </div>
      </form>
    </div>
  </div>

  <!-- Bulk Action Bar -->
  <div id="bulkActionBar" class="d-none alert alert-primary d-flex align-items-center gap-3 mb-3 py-2">
    <span><strong id="bulkCount">0</strong> selected</span>
    <button type="button" class="btn btn-sm btn-outline-primary" onclick="bulkAction('mark_sent')">
      <i class="bi bi-send me-1"></i>Mark Sent
    </button>
    <button type="button" class="btn btn-sm btn-outline-danger" onclick="bulkAction('delete')">
      <i class="bi bi-trash3 me-1"></i>Delete Selected
    </button>
  </div>

  <!-- Hidden bulk form -->
  <form id="bulkForm" method="POST" action="">
    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
    <input type="hidden" name="bulk_action" value="">
  </form>

  <!-- Invoice Table -->
  <div class="card">
    <?php if (empty($invoices)): ?>
    <div class="empty-state">
      <i class="bi bi-file-earmark-text empty-state-icon"></i>
      <div class="empty-state-title">No invoices found</div>
      <p class="empty-state-text">
        <?= $search || $status || $dateFrom || $dateTo
            ? 'Try adjusting your filters or clear them to see all invoices.'
            : 'Create your first invoice and start getting paid professionally.' ?>
      </p>
      <?php if (!$search && !$status && !$dateFrom && !$dateTo): ?>
      <a href="<?= APP_URL ?>/invoice_form.php" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1"></i>Create Invoice
      </a>
      <?php else: ?>
      <a href="<?= APP_URL ?>/invoices.php" class="btn btn-outline-primary">Clear Filters</a>
      <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-app mb-0">
        <thead>
          <tr>
            <th style="width:40px">
              <input type="checkbox" class="form-check-input" id="selectAll">
            </th>
            <th>Invoice #</th>
            <th>Client</th>
            <th>Date</th>
            <th>Due Date</th>
            <th>Total</th>
            <th>Status</th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($invoices as $inv): ?>
          <tr>
            <td>
              <input type="checkbox" class="form-check-input row-check" value="<?= $inv['id'] ?>">
            </td>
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
              <?php $overdue = $inv['status'] !== 'paid' && strtotime($inv['due_date']) < time(); ?>
              <span class="<?= $overdue ? 'text-danger fw-semibold' : '' ?>">
                <?= date('M j, Y', strtotime($inv['due_date'])) ?>
              </span>
            </td>
            <td class="amount-cell">
              <?php
              $invPayable = (float)(!empty($inv['net_payable']) && (float)$inv['net_payable'] > 0 ? $inv['net_payable'] : ($inv['total'] ?? 0));
              $invPaid    = (float)($inv['amount_paid'] ?? 0);
              ?>
              <div><?= fmtMoney($invPayable, $inv['currency']) ?></div>
              <?php if ($inv['status'] === 'partially_paid' && $invPaid > 0): ?>
              <?php $balRem = max(0.0, $invPayable - $invPaid); ?>
              <div class="small text-success" style="font-size:0.75rem;">Paid: <?= fmtMoney($invPaid, $inv['currency']) ?></div>
              <div class="small text-danger fw-semibold" style="font-size:0.75rem;">Rem: <?= fmtMoney($balRem, $inv['currency']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <?= statusBadge($inv['status']) ?>
              <?php if ($inv['manual_payment_status'] === 'submitted' && $inv['status'] !== 'paid'): ?>
              <div class="mt-1">
                <span class="badge bg-warning text-dark" style="font-size:.68rem;">
                  <i class="bi bi-clock-history me-1"></i>Proof Pending
                </span>
              </div>
              <?php endif; ?>
            </td>
            <td class="text-end">
              <div class="d-flex gap-1 justify-content-end flex-wrap">

                <!-- View -->
                <a href="<?= APP_URL ?>/invoice_view.php?id=<?= $inv['id'] ?>"
                   class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="View Invoice">
                  <i class="bi bi-eye"></i>
                </a>

                <!-- WhatsApp Share -->
                <?php
                $cPhone = preg_replace('/[^0-9]/', '', $inv['client_phone'] ?? '');
                if (str_starts_with($cPhone, '03')) { $cPhone = '92' . substr($cPhone, 1); }
                $pLink = APP_URL . '/invoice_view.php?token=' . urlencode($inv['public_token'] ?? '');
                $wMsg = "Salam " . ($inv['client_name'] ?: 'Customer') . "!\n"
                      . "Your invoice #" . $inv['invoice_number'] . " (" . fmtMoney((float)$inv['total'], $inv['currency']) . ") is ready:\n" . $pLink;
                $wUrl = "https://api.whatsapp.com/send?phone=" . urlencode($cPhone) . "&text=" . urlencode($wMsg);
                ?>
                <a href="<?= e($wUrl) ?>" target="_blank" rel="noopener"
                   class="btn btn-sm btn-outline-success" data-bs-toggle="tooltip" title="Share via WhatsApp">
                  <i class="bi bi-whatsapp"></i>
                </a>

                <!-- Edit -->
                <a href="<?= APP_URL ?>/invoice_form.php?id=<?= $inv['id'] ?>"
                   class="btn btn-sm btn-outline-secondary" data-bs-toggle="tooltip" title="Edit">
                  <i class="bi bi-pencil"></i>
                </a>

                <!-- Send Email -->
                <?php if ($inv['client_email'] && $inv['status'] !== 'paid'): ?>
                <form method="POST" action="" class="d-inline">
                  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                  <input type="hidden" name="send_email" value="1">
                  <input type="hidden" name="invoice_id" value="<?= $inv['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-info"
                          data-bs-toggle="tooltip" title="Email to Client">
                    <i class="bi bi-envelope"></i>
                  </button>
                </form>
                <?php endif; ?>

                <!-- Mark Paid -->
                <?php if (!in_array($inv['status'], ['paid', 'cancelled'])): ?>
                <form method="POST" action="" class="d-inline">
                  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                  <input type="hidden" name="mark_paid" value="1">
                  <input type="hidden" name="invoice_id" value="<?= $inv['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-success"
                          data-bs-toggle="tooltip" title="Mark as Paid">
                    <i class="bi bi-check2-circle"></i>
                  </button>
                </form>
                <?php endif; ?>

                <!-- Delete -->
                <button type="button" class="btn btn-sm btn-outline-danger"
                        data-bs-toggle="tooltip" title="Delete"
                        onclick="confirmDelete('Delete invoice <?= e($inv['invoice_number']) ?>?', 'del_inv_<?= $inv['id'] ?>')">
                  <i class="bi bi-trash3"></i>
                </button>
                <form id="del_inv_<?= $inv['id'] ?>" method="POST" action="" class="d-none">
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

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="card-footer d-flex align-items-center justify-content-between py-3 px-4">
      <small class="text-muted">
        Showing <?= ($offset + 1) ?>–<?= min($offset + $perPage, $totalRows) ?> of <?= $totalRows ?>
      </small>
      <nav>
        <ul class="pagination pagination-sm mb-0">
          <?php if ($page > 1): ?>
          <li class="page-item">
            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
              <i class="bi bi-chevron-left"></i>
            </a>
          </li>
          <?php endif; ?>

          <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
          <li class="page-item <?= $p === $page ? 'active' : '' ?>">
            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>">
              <?= $p ?>
            </a>
          </li>
          <?php endfor; ?>

          <?php if ($page < $totalPages): ?>
          <li class="page-item">
            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
              <i class="bi bi-chevron-right"></i>
            </a>
          </li>
          <?php endif; ?>
        </ul>
      </nav>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
