<?php
/**
 * InvoQuick — clients.php
 * Client management: list, add, edit, delete.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user = getCurrentUser();
$db   = getDB();

// ── POST: delete client ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_client'])) {
    checkCsrf();
    $id = (int)($_POST['client_id'] ?? 0);

    // Check invoice count
    $chkStmt = $db->prepare("SELECT COUNT(*) FROM invoices WHERE client_id = ? AND user_id = ?");
    $chkStmt->execute([$id, $user['id']]);
    $invCount = (int)$chkStmt->fetchColumn();

    if ($invCount > 0) {
        flash('danger', 'Cannot delete client — they have ' . $invCount . ' invoice(s). Delete those invoices first.');
    } else {
        createAutomatedBackup((int)$user['id'], 'pre_delete', true);
        $db->prepare("DELETE FROM clients WHERE id = ? AND user_id = ?")->execute([$id, $user['id']]);
        flash('success', 'Client deleted. A recovery restore point was saved in <a href="' . APP_URL . '/backup.php" class="alert-link">Offline Backup</a>.');
    }

    header('Location: ' . APP_URL . '/clients.php');
    exit;
}

// ── GET filters ──────────────────────────────────────────────
$search = trim($_GET['search'] ?? '');
$where  = ['c.user_id = ?'];
$params = [$user['id']];

if ($search !== '') {
    $where[]  = '(c.name LIKE ? OR c.company LIKE ? OR c.email LIKE ?)';
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSQL = 'WHERE ' . implode(' AND ', $where);

$stmt = $db->prepare(
    "SELECT c.*,
            COUNT(i.id)       AS invoice_count,
            COALESCE(SUM(i.total), 0) AS total_billed
     FROM clients c
     LEFT JOIN invoices i ON i.client_id = c.id AND i.user_id = c.user_id
     $whereSQL
     GROUP BY c.id
     ORDER BY c.name ASC"
);
$stmt->execute($params);
$clients = $stmt->fetchAll();

$pageTitle = 'Clients';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
  <?php showFlash(); ?>

  <!-- Header -->
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
    <div>
      <h1 class="page-title">Clients</h1>
      <p class="page-subtitle"><?= count($clients) ?> client<?= count($clients) !== 1 ? 's' : '' ?></p>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#clientModal"
            onclick="resetClientModal()">
      <i class="bi bi-person-plus-fill me-1"></i>Add Client
    </button>
  </div>

  <!-- Search -->
  <div class="card mb-3">
    <div class="card-body py-3">
      <form method="GET" action="" class="row g-2 align-items-end">
        <div class="col-12 col-md-8">
          <label class="form-label">Search Clients</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" name="search" class="form-control"
                   placeholder="Name, company, or email…" value="<?= e($search) ?>">
          </div>
        </div>
        <div class="col-6 col-md-2">
          <button type="submit" class="btn btn-primary w-100">Search</button>
        </div>
        <div class="col-6 col-md-2">
          <a href="<?= APP_URL ?>/clients.php" class="btn btn-outline-secondary w-100">Clear</a>
        </div>
      </form>
    </div>
  </div>

  <!-- Clients Table -->
  <div class="card">
    <?php if (empty($clients)): ?>
    <div class="empty-state">
      <i class="bi bi-people empty-state-icon"></i>
      <div class="empty-state-title">No clients yet</div>
      <p class="empty-state-text">
        <?= $search ? 'No clients match your search.' : 'Add your first client to get started.' ?>
      </p>
      <?php if (!$search): ?>
      <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#clientModal"
              onclick="resetClientModal()">
        <i class="bi bi-person-plus-fill me-1"></i>Add First Client
      </button>
      <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-app mb-0">
        <thead>
          <tr>
            <th>Name</th>
            <th>Company</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Country</th>
            <th class="text-center">Invoices</th>
            <th class="text-end">Total Billed</th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($clients as $c): ?>
          <tr>
            <td>
              <div class="d-flex align-items-center gap-2">
                <div style="width:34px;height:34px;border-radius:50%;
                            background:linear-gradient(135deg,var(--primary),#7C3AED);
                            color:#fff;display:flex;align-items:center;
                            justify-content:center;font-weight:700;font-size:.85rem;
                            flex-shrink:0">
                  <?= strtoupper(substr($c['name'], 0, 1)) ?>
                </div>
                <span class="fw-semibold"><?= e($c['name']) ?></span>
              </div>
            </td>
            <td style="font-size:.875rem">
              <?= e($c['company']) ?: '<span class="text-muted">—</span>' ?>
              <?php if (!empty($c['ntn'])): ?>
              <div class="small mt-1"><span class="badge bg-light text-dark border font-monospace">NTN: <?= e($c['ntn']) ?></span></div>
              <?php endif; ?>
            </td>
            <td style="font-size:.875rem">
              <?php if ($c['email']): ?>
              <a href="mailto:<?= e($c['email']) ?>" class="text-decoration-none" style="color:var(--primary)">
                <?= e($c['email']) ?>
              </a>
              <?php else: ?>
              <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
            <td style="font-size:.875rem">
              <?php if (!empty($c['phone'])): ?>
                <?php
                $clPhone = preg_replace('/[^0-9]/', '', $c['phone']);
                if (str_starts_with($clPhone, '03')) { $clPhone = '92' . substr($clPhone, 1); }
                ?>
                <a href="https://api.whatsapp.com/send?phone=<?= urlencode($clPhone) ?>" target="_blank" rel="noopener" class="text-success text-decoration-none fw-semibold" title="Chat on WhatsApp">
                  <i class="bi bi-whatsapp text-success me-1"></i><?= e($c['phone']) ?>
                </a>
              <?php else: ?>
                <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
            <td style="font-size:.875rem"><?= e($c['country']) ?: '<span class="text-muted">—</span>' ?></td>
            <td class="text-center">
              <?php if ($c['invoice_count'] > 0): ?>
              <a href="<?= APP_URL ?>/invoices.php?search=<?= urlencode($c['name']) ?>"
                 class="badge text-decoration-none"
                 style="background:var(--primary-light);color:var(--primary)">
                <?= $c['invoice_count'] ?>
              </a>
              <?php else: ?>
              <span class="text-muted">0</span>
              <?php endif; ?>
            </td>
            <td class="text-end amount-cell">
              <?= fmtMoney((float)$c['total_billed'], $user['default_currency']) ?>
            </td>
            <td class="text-end">
              <div class="d-flex gap-1 justify-content-end">
                <a href="<?= APP_URL ?>/payments.php?client_id=<?= $c['id'] ?>"
                   class="btn btn-sm btn-outline-success" data-bs-toggle="tooltip" title="Party Ledger & Payments">
                  <i class="bi bi-cash-stack"></i>
                </a>
                <a href="<?= APP_URL ?>/invoice_form.php?client_id=<?= $c['id'] ?>"
                   class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="New Invoice">
                  <i class="bi bi-file-earmark-plus"></i>
                </a>
                <button type="button"
                        class="btn btn-sm btn-outline-secondary"
                        data-bs-toggle="tooltip" title="Edit Client"
                        onclick="editClient(<?= $c['id'] ?>)">
                  <i class="bi bi-pencil"></i>
                </button>
                <button type="button"
                        class="btn btn-sm btn-outline-danger"
                        data-bs-toggle="tooltip" title="Delete Client"
                        onclick="confirmDelete('Delete client <?= e(addslashes($c['name'])) ?>?', 'del_client_<?= $c['id'] ?>')">
                  <i class="bi bi-trash3"></i>
                </button>
                <form id="del_client_<?= $c['id'] ?>" method="POST" action="" class="d-none">
                  <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                  <input type="hidden" name="delete_client" value="1">
                  <input type="hidden" name="client_id" value="<?= $c['id'] ?>">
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

<!-- ── Client Modal ──────────────────────────────────────────── -->
<div class="modal fade" id="clientModal" tabindex="-1" aria-labelledby="clientModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border-radius:var(--radius)">
      <div class="modal-header border-bottom" style="border-color:var(--border)!important">
        <h5 class="modal-title" id="clientModalLabel" style="font-family:var(--font-display);font-weight:700">
          <i class="bi bi-person-plus-fill me-2 text-primary"></i>
          <span id="clientModalTitleText">Add New Client</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="clientModalForm" novalidate>
          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="client_id" value="0">

          <div class="row g-3">
            <div class="col-12 col-md-6">
              <label class="form-label">Full Name <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control" placeholder="Jane Smith" required>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label">Company / Organization</label>
              <input type="text" name="company" class="form-control" placeholder="Acme Corp Ltd.">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label">Email Address</label>
              <input type="email" name="email" class="form-control" placeholder="jane@acme.com">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label">Phone Number</label>
              <input type="tel" name="phone" class="form-control" placeholder="+1 555 000 0000">
            </div>
            <div class="col-12">
              <label class="form-label">Address</label>
              <textarea name="address" class="form-control" rows="2" placeholder="123 Main Street, Suite 100"></textarea>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label">City</label>
              <input type="text" name="city" class="form-control" placeholder="New York">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label">Country</label>
              <select name="country" class="form-select">
                <option value="">Select country…</option>
                <?php foreach (countries() as $ctry): ?>
                <option value="<?= e($ctry) ?>"><?= e($ctry) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label">NTN / Tax ID (Optional)</label>
              <input type="text" name="ntn" class="form-control" placeholder="e.g. 7192840-9">
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer border-top" style="border-color:var(--border)!important">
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
  form.reset();
  form.querySelector('[name="client_id"]').value = '0';
  document.getElementById('clientModalTitleText').textContent = 'Add New Client';
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
