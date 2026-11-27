<?php
/**
 * InvoQuick — expenses.php
 * Simple expense tracker: add/edit/delete expenses, totals by category.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
header('Location: ' . APP_URL . '/payments.php');
exit;
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user = getCurrentUser();
$db   = getDB();

// ── POST: save expense ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $action      = $_POST['action']      ?? '';
    $expenseId   = (int)($_POST['expense_id'] ?? 0);
    $category    = trim($_POST['category']    ?? 'General');
    $description = trim($_POST['description'] ?? '');
    $amount      = (float)($_POST['amount']   ?? 0);
    $currency    = trim($_POST['currency']    ?? $user['default_currency'] ?? 'USD');
    $expDate     = trim($_POST['expense_date'] ?? date('Y-m-d'));
    $clientId    = (int)($_POST['client_id']  ?? 0) ?: null;

    if ($action === 'delete' && $expenseId > 0) {
        $db->prepare("DELETE FROM expenses WHERE id = ? AND user_id = ?")->execute([$expenseId, $user['id']]);
        flash('success', 'Expense deleted.');
        header('Location: ' . APP_URL . '/expenses.php');
        exit;
    }

    if ($description === '' || $amount <= 0) {
        flash('danger', 'Please fill in description and a valid amount.');
    } else {
        if ($expenseId > 0) {
            $db->prepare(
                "UPDATE expenses SET category=?,description=?,amount=?,currency=?,expense_date=?,client_id=?
                 WHERE id=? AND user_id=?"
            )->execute([$category, $description, $amount, $currency, $expDate, $clientId, $expenseId, $user['id']]);
            flash('success', 'Expense updated.');
        } else {
            $db->prepare(
                "INSERT INTO expenses (user_id,client_id,category,description,amount,currency,expense_date)
                 VALUES (?,?,?,?,?,?,?)"
            )->execute([$user['id'], $clientId, $category, $description, $amount, $currency, $expDate]);
            flash('success', 'Expense added.');
        }
    }
    header('Location: ' . APP_URL . '/expenses.php');
    exit;
}

// ── Load expenses ─────────────────────────────────────────────
$year = (int)($_GET['year'] ?? date('Y'));

$stmt = $db->prepare(
    "SELECT e.*, c.name AS client_name
     FROM expenses e
     LEFT JOIN clients c ON c.id = e.client_id
     WHERE e.user_id = ? AND YEAR(e.expense_date) = ?
     ORDER BY e.expense_date DESC"
);
$stmt->execute([$user['id'], $year]);
$expenses = $stmt->fetchAll();

// Totals by category
$byCat = [];
foreach ($expenses as $e) {
    $byCat[$e['category']] = ($byCat[$e['category']] ?? 0) + (float)$e['amount'];
}
arsort($byCat);

$totalExpenses = array_sum(array_column($expenses, 'amount'));

// Load clients for dropdown
$clientsStmt = $db->prepare("SELECT id, name FROM clients WHERE user_id = ? ORDER BY name");
$clientsStmt->execute([$user['id']]);
$clients = $clientsStmt->fetchAll();

$categories = ['General','Software & Tools','Office Supplies','Marketing',
               'Travel & Transport','Meals','Freelancer/Contractor','Internet & Phone',
               'Design Assets','Other'];

$pageTitle = 'Expenses';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
  <?php showFlash(); ?>

  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
    <div>
      <h1 class="page-title">Expenses</h1>
      <p class="page-subtitle">Track your business costs for <?= $year ?></p>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#expenseModal">
      <i class="bi bi-plus-lg me-1"></i>Add Expense
    </button>
  </div>

  <!-- Summary Cards -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="stat-card red">
        <div class="stat-label">Total Expenses</div>
        <div class="stat-value" style="font-size:1.2rem">
          <?= fmtMoney($totalExpenses, $user['default_currency']) ?>
        </div>
        <div class="stat-sub"><?= count($expenses) ?> entries</div>
      </div>
    </div>
    <?php foreach (array_slice($byCat, 0, 3) as $cat => $amt): ?>
    <div class="col-6 col-md-3">
      <div class="stat-card indigo">
        <div class="stat-label"><?= e($cat) ?></div>
        <div class="stat-value" style="font-size:1.1rem"><?= fmtMoney($amt, $user['default_currency']) ?></div>
        <div class="stat-sub">Top category</div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Category breakdown -->
  <?php if (!empty($byCat)): ?>
  <div class="card mb-4">
    <div class="card-header py-3 px-4">
      <h6 class="mb-0 fw-bold" style="font-family:var(--font-display)">
        <i class="bi bi-pie-chart me-2 text-primary"></i>By Category
      </h6>
    </div>
    <div class="card-body px-4 pb-3">
      <?php foreach ($byCat as $cat => $amt): ?>
      <?php $pct = $totalExpenses > 0 ? round($amt / $totalExpenses * 100) : 0; ?>
      <div class="mb-2">
        <div class="d-flex justify-content-between mb-1" style="font-size:.82rem">
          <span class="fw-semibold"><?= e($cat) ?></span>
          <span class="text-muted"><?= $pct ?>% — <?= fmtMoney($amt, $user['default_currency']) ?></span>
        </div>
        <div style="height:7px;background:var(--border);border-radius:4px;overflow:hidden">
          <div style="width:<?= $pct ?>%;height:100%;background:var(--danger);border-radius:4px"></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- Expenses Table -->
  <div class="card">
    <div class="card-header py-3 px-4 d-flex justify-content-between">
      <h6 class="mb-0 fw-bold" style="font-family:var(--font-display)">
        <i class="bi bi-receipt me-2 text-primary"></i>All Expenses — <?= $year ?>
      </h6>
      <form method="GET" class="d-flex gap-1">
        <select name="year" class="form-select form-select-sm" onchange="this.form.submit()">
          <?php for ($y = date('Y'); $y >= date('Y') - 4; $y--): ?>
          <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
          <?php endfor; ?>
        </select>
      </form>
    </div>
    <?php if (empty($expenses)): ?>
    <div class="empty-state">
      <i class="bi bi-receipt empty-state-icon"></i>
      <div class="empty-state-title">No expenses recorded</div>
      <p class="empty-state-text">Track your business expenses to better understand your profitability.</p>
      <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#expenseModal">
        <i class="bi bi-plus-lg me-1"></i>Add First Expense
      </button>
    </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-app mb-0">
        <thead>
          <tr>
            <th>Date</th>
            <th>Category</th>
            <th>Description</th>
            <th>Client</th>
            <th class="text-end">Amount</th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($expenses as $e): ?>
          <tr>
            <td style="font-size:.85rem"><?= fmtDate($e['expense_date']) ?></td>
            <td>
              <span class="badge" style="background:var(--primary-light);color:var(--primary);font-size:.75rem">
                <?= e($e['category']) ?>
              </span>
            </td>
            <td style="font-size:.875rem"><?= e($e['description']) ?></td>
            <td style="font-size:.8rem;color:var(--text-muted)"><?= e($e['client_name'] ?? '—') ?></td>
            <td class="text-end amount-cell"><?= fmtMoney((float)$e['amount'], $e['currency']) ?></td>
            <td class="text-end">
              <div class="d-flex gap-1 justify-content-end">
                <button class="btn btn-sm btn-outline-secondary"
                        onclick="editExpense(<?= htmlspecialchars(json_encode($e), ENT_QUOTES) ?>)">
                  <i class="bi bi-pencil"></i>
                </button>
                <form method="POST" action="" class="d-inline">
                  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="expense_id" value="<?= $e['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger"
                          onclick="return confirm('Delete this expense?')">
                    <i class="bi bi-trash3"></i>
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr style="background:#F8FAFC;font-weight:700">
            <td colspan="4" class="text-end">Total:</td>
            <td class="text-end amount-cell"><?= fmtMoney($totalExpenses, $user['default_currency']) ?></td>
            <td></td>
          </tr>
        </tfoot>
      </table>
    </div>
    <?php endif; ?>
  </div>
</main>

<!-- Expense Modal -->
<div class="modal fade" id="expenseModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content" style="border-radius:var(--radius)">
      <div class="modal-header">
        <h5 class="modal-title" style="font-family:var(--font-display);font-weight:700">
          <i class="bi bi-receipt me-2 text-danger"></i>
          <span id="expenseModalTitle">Add Expense</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="expenseForm" method="POST" action="">
          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="expense_id" id="exp_id" value="0">

          <div class="row g-3">
            <div class="col-12 col-md-6">
              <label class="form-label">Category</label>
              <select name="category" id="exp_cat" class="form-select">
                <?php foreach ($categories as $cat): ?>
                <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label">Date</label>
              <input type="date" name="expense_date" id="exp_date" class="form-control"
                     value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-12">
              <label class="form-label">Description <span class="text-danger">*</span></label>
              <input type="text" name="description" id="exp_desc" class="form-control"
                     placeholder="What was this expense for?" required>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label">Amount <span class="text-danger">*</span></label>
              <input type="number" name="amount" id="exp_amount" class="form-control"
                     min="0.01" step="0.01" placeholder="0.00" required>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label">Currency</label>
              <select name="currency" id="exp_currency" class="form-select">
                <?php foreach (currencies() as $code => $label): ?>
                <option value="<?= e($code) ?>"
                  <?= ($user['default_currency'] ?? 'USD') === $code ? 'selected' : '' ?>>
                  <?= e($label) ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label">Client (optional)</label>
              <select name="client_id" id="exp_client" class="form-select">
                <option value="">No client</option>
                <?php foreach ($clients as $c): ?>
                <option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" form="expenseForm" class="btn btn-danger">
          <i class="bi bi-floppy-fill me-1"></i>Save Expense
        </button>
      </div>
    </div>
  </div>
</div>

<script>
function editExpense(data) {
  document.getElementById('expenseModalTitle').textContent = 'Edit Expense';
  document.getElementById('exp_id').value       = data.id;
  document.getElementById('exp_cat').value      = data.category;
  document.getElementById('exp_date').value     = data.expense_date;
  document.getElementById('exp_desc').value     = data.description;
  document.getElementById('exp_amount').value   = data.amount;
  document.getElementById('exp_currency').value = data.currency;
  document.getElementById('exp_client').value   = data.client_id || '';
  new bootstrap.Modal(document.getElementById('expenseModal')).show();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
