<?php
/**
 * InvoQuick — reports.php
 * Revenue analytics & reporting dashboard.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user = getCurrentUser();
$db   = getDB();

// ── Date range ────────────────────────────────────────────────
$year  = (int)($_GET['year']  ?? date('Y'));
$month = (int)($_GET['month'] ?? 0);  // 0 = full year

// ── Overview stats ────────────────────────────────────────────
$overviewStmt = $db->prepare(
    "SELECT
        COUNT(*)                                                              AS total,
        SUM(total)                                                            AS gross,
        SUM(CASE WHEN status='paid'    THEN total ELSE 0 END)                AS paid,
        SUM(CASE WHEN status='sent'    THEN total ELSE 0 END)                AS pending,
        SUM(CASE WHEN status='overdue' THEN total ELSE 0 END)                AS overdue,
        COUNT(CASE WHEN status='paid'  THEN 1 END)                           AS paid_count,
        COUNT(CASE WHEN status='overdue' THEN 1 END)                         AS overdue_count,
        AVG(CASE WHEN status='paid'    THEN total END)                       AS avg_invoice,
        SUM(CASE WHEN YEAR(invoice_date)=? AND status='paid' THEN total END) AS year_earned
     FROM invoices WHERE user_id = ?"
);
$overviewStmt->execute([$year, $user['id']]);
$overview = $overviewStmt->fetch();

// ── Monthly revenue (12 months of current year) ───────────────
$monthlyStmt = $db->prepare(
    "SELECT MONTH(invoice_date) AS mo,
            SUM(CASE WHEN status='paid' THEN total ELSE 0 END) AS paid,
            SUM(total)                                         AS invoiced,
            COUNT(*)                                           AS count
     FROM invoices
     WHERE user_id = ? AND YEAR(invoice_date) = ?
     GROUP BY MONTH(invoice_date)
     ORDER BY mo ASC"
);
$monthlyStmt->execute([$user['id'], $year]);
$monthlyRows = $monthlyStmt->fetchAll();
$monthly = array_fill(1, 12, ['paid' => 0, 'invoiced' => 0, 'count' => 0]);
foreach ($monthlyRows as $r) {
    $monthly[(int)$r['mo']] = $r;
}
$maxMonthlyPaid = max(array_column($monthly, 'paid') ?: [0]);

// ── Top clients by revenue ────────────────────────────────────
$topClientsStmt = $db->prepare(
    "SELECT c.name, c.company,
            COUNT(i.id)                                           AS inv_count,
            SUM(i.total)                                          AS total_invoiced,
            SUM(CASE WHEN i.status='paid' THEN i.total ELSE 0 END) AS total_paid
     FROM clients c
     JOIN invoices i ON i.client_id = c.id
     WHERE c.user_id = ? AND YEAR(i.invoice_date) = ?
     GROUP BY c.id
     ORDER BY total_paid DESC
     LIMIT 8"
);
$topClientsStmt->execute([$user['id'], $year]);
$topClients = $topClientsStmt->fetchAll();

// ── Invoice status breakdown ──────────────────────────────────
$statusStmt = $db->prepare(
    "SELECT status, COUNT(*) AS cnt, SUM(total) AS total
     FROM invoices WHERE user_id = ? AND YEAR(invoice_date) = ?
     GROUP BY status"
);
$statusStmt->execute([$user['id'], $year]);
$statusBreakdown = [];
foreach ($statusStmt->fetchAll() as $r) {
    $statusBreakdown[$r['status']] = $r;
}

// ── Year picker ───────────────────────────────────────────────
$yearsStmt = $db->prepare(
    "SELECT DISTINCT YEAR(invoice_date) AS yr FROM invoices WHERE user_id = ? ORDER BY yr DESC"
);
$yearsStmt->execute([$user['id']]);
$years = array_column($yearsStmt->fetchAll(), 'yr');
if (empty($years)) $years = [date('Y')];

$months = ['','Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
$pageTitle = 'Reports & Analytics';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
  <?php showFlash(); ?>

  <!-- Header -->
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
    <div>
      <h1 class="page-title">Reports & Analytics</h1>
      <p class="page-subtitle">Your financial overview for <?= $year ?></p>
    </div>
    <form method="GET" action="" class="d-flex gap-2 align-items-center">
      <select name="year" class="form-select form-select-sm" onchange="this.form.submit()">
        <?php foreach ($years as $y): ?>
        <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <!-- Overview Stats -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
      <div class="stat-card green">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="stat-label">Revenue (<?= $year ?>)</div>
            <div class="stat-value" style="font-size:1.3rem">
              <?= fmtMoney((float)($overview['year_earned'] ?? 0), $user['default_currency']) ?>
            </div>
            <div class="stat-sub">Paid invoices</div>
          </div>
          <div class="stat-icon green"><i class="bi bi-graph-up-arrow"></i></div>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="stat-card amber">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="stat-label">Outstanding</div>
            <div class="stat-value" style="font-size:1.3rem">
              <?= fmtMoney((float)($overview['pending'] ?? 0), $user['default_currency']) ?>
            </div>
            <div class="stat-sub">Awaiting payment</div>
          </div>
          <div class="stat-icon amber"><i class="bi bi-hourglass-split"></i></div>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="stat-card indigo">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="stat-label">Avg Invoice Value</div>
            <div class="stat-value" style="font-size:1.3rem">
              <?= fmtMoney((float)($overview['avg_invoice'] ?? 0), $user['default_currency']) ?>
            </div>
            <div class="stat-sub">Per paid invoice</div>
          </div>
          <div class="stat-icon indigo"><i class="bi bi-calculator"></i></div>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="stat-card red">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="stat-label">Overdue</div>
            <div class="stat-value">
              <?= fmtMoney((float)($overview['overdue'] ?? 0), $user['default_currency']) ?>
            </div>
            <div class="stat-sub"><?= (int)($overview['overdue_count'] ?? 0) ?> invoices</div>
          </div>
          <div class="stat-icon red"><i class="bi bi-exclamation-triangle-fill"></i></div>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4">
    <!-- Monthly Revenue Chart (CSS bars) -->
    <div class="col-12 col-lg-8">
      <div class="card h-100">
        <div class="card-header py-3 px-4 d-flex align-items-center justify-content-between">
          <h6 class="mb-0 fw-bold" style="font-family:var(--font-display)">
            <i class="bi bi-bar-chart-fill me-2 text-primary"></i>Monthly Revenue — <?= $year ?>
          </h6>
          <div class="d-flex gap-3" style="font-size:.75rem">
            <span><span style="display:inline-block;width:10px;height:10px;background:var(--primary);border-radius:2px;margin-right:4px"></span>Paid</span>
            <span><span style="display:inline-block;width:10px;height:10px;background:var(--border);border-radius:2px;margin-right:4px"></span>Invoiced</span>
          </div>
        </div>
        <div class="card-body px-4 pb-4">
          <div style="display:flex;align-items:flex-end;gap:6px;height:200px;padding-bottom:.5rem">
            <?php foreach ($monthly as $m => $data): ?>
            <?php
            $paidH    = $maxMonthlyPaid > 0 ? max(4, (float)$data['paid']     / $maxMonthlyPaid * 170) : 4;
            $invH     = $maxMonthlyPaid > 0 ? max(4, (float)$data['invoiced'] / $maxMonthlyPaid * 170) : 4;
            $isCurrent = $m === (int)date('n') && $year === (int)date('Y');
            ?>
            <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:3px">
              <div style="width:100%;display:flex;align-items:flex-end;gap:2px;height:170px;justify-content:center">
                <!-- Invoiced bar (background) -->
                <div style="width:45%;height:<?= $invH ?>px;background:var(--border);border-radius:3px 3px 0 0;
                            position:relative"
                     title="Invoiced: <?= fmtMoney((float)$data['invoiced'], $user['default_currency']) ?>">
                </div>
                <!-- Paid bar (foreground) -->
                <div style="width:45%;height:<?= $paidH ?>px;
                            background:<?= $isCurrent ? 'var(--accent)' : 'var(--primary)' ?>;
                            border-radius:3px 3px 0 0;opacity:<?= $data['paid'] > 0 ? '.9' : '.3' ?>"
                     title="Paid: <?= fmtMoney((float)$data['paid'], $user['default_currency']) ?>">
                </div>
              </div>
              <div style="font-size:.62rem;color:var(--text-muted);text-align:center;
                          font-weight:<?= $isCurrent ? '700' : '400' ?>;
                          color:<?= $isCurrent ? 'var(--primary)' : 'var(--text-muted)' ?>">
                <?= $months[$m] ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>

          <!-- Month details table -->
          <div class="table-responsive mt-3">
            <table class="table table-sm" style="font-size:.8rem">
              <thead>
                <tr style="background:#F8FAFC">
                  <th>Month</th>
                  <th class="text-end">Invoiced</th>
                  <th class="text-end">Paid</th>
                  <th class="text-center">Count</th>
                </tr>
              </thead>
              <tbody>
                <?php $hasData = false; ?>
                <?php foreach ($monthly as $m => $data): ?>
                <?php if ((float)$data['invoiced'] > 0): $hasData = true; ?>
                <tr>
                  <td><?= $months[$m] ?> <?= $year ?></td>
                  <td class="text-end"><?= fmtMoney((float)$data['invoiced'], $user['default_currency']) ?></td>
                  <td class="text-end text-success fw-semibold"><?= fmtMoney((float)$data['paid'], $user['default_currency']) ?></td>
                  <td class="text-center"><?= $data['count'] ?></td>
                </tr>
                <?php endif; ?>
                <?php endforeach; ?>
                <?php if (!$hasData): ?>
                <tr><td colspan="4" class="text-center text-muted py-3">No invoices in <?= $year ?></td></tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Right column -->
    <div class="col-12 col-lg-4">

      <!-- Status Breakdown -->
      <div class="card mb-4">
        <div class="card-header py-3 px-4">
          <h6 class="mb-0 fw-bold" style="font-family:var(--font-display)">
            <i class="bi bi-pie-chart-fill me-2 text-primary"></i>Status Breakdown
          </h6>
        </div>
        <div class="card-body px-4">
          <?php
          $statusColors = [
            'paid'      => ['var(--accent)',   'Paid'],
            'sent'      => ['var(--primary)',  'Sent'],
            'overdue'   => ['var(--danger)',   'Overdue'],
            'draft'     => ['var(--text-muted)','Draft'],
            'cancelled' => ['#94A3B8',         'Cancelled'],
          ];
          $totalAll = (float)($overview['gross'] ?? 1);
          foreach ($statusColors as $st => [$color, $label]):
            if (!isset($statusBreakdown[$st])) continue;
            $r = $statusBreakdown[$st];
            $pct = $totalAll > 0 ? round((float)$r['total'] / $totalAll * 100) : 0;
          ?>
          <div class="mb-3">
            <div class="d-flex justify-content-between mb-1" style="font-size:.82rem">
              <span class="fw-semibold"><?= $label ?></span>
              <span class="text-muted"><?= $r['cnt'] ?> &nbsp;·&nbsp; <?= $pct ?>%</span>
            </div>
            <div style="height:8px;background:var(--border);border-radius:4px;overflow:hidden">
              <div style="width:<?= $pct ?>%;height:100%;background:<?= $color ?>;border-radius:4px;transition:.5s"></div>
            </div>
            <div style="font-size:.75rem;color:var(--text-muted);margin-top:.2rem">
              <?= fmtMoney((float)$r['total'], $user['default_currency']) ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Top Clients -->
      <div class="card">
        <div class="card-header py-3 px-4">
          <h6 class="mb-0 fw-bold" style="font-family:var(--font-display)">
            <i class="bi bi-trophy-fill me-2" style="color:var(--warning)"></i>Top Clients
          </h6>
        </div>
        <div class="card-body p-0">
          <?php if (empty($topClients)): ?>
          <div class="text-center text-muted py-4 small">No data for <?= $year ?></div>
          <?php else: ?>
          <ul class="list-group list-group-flush">
            <?php foreach ($topClients as $i => $c): ?>
            <li class="list-group-item px-4 py-2 d-flex align-items-center gap-3">
              <span style="width:22px;height:22px;border-radius:50%;
                           background:<?= ['var(--warning)','#94A3B8','#CD7F32'][$i] ?? 'var(--border)' ?>;
                           color:<?= $i < 3 ? '#fff' : 'var(--text-muted)' ?>;
                           display:flex;align-items:center;justify-content:center;
                           font-size:.7rem;font-weight:700;flex-shrink:0">
                <?= $i + 1 ?>
              </span>
              <div class="flex-grow-1 min-width-0">
                <div class="fw-semibold text-truncate" style="font-size:.83rem"><?= e($c['name']) ?></div>
                <?php if ($c['company']): ?>
                <div class="text-muted text-truncate" style="font-size:.72rem"><?= e($c['company']) ?></div>
                <?php endif; ?>
              </div>
              <div class="text-end flex-shrink-0">
                <div class="fw-bold" style="font-size:.82rem;font-family:var(--font-mono)">
                  <?= fmtMoney((float)$c['total_paid'], $user['default_currency']) ?>
                </div>
                <div class="text-muted" style="font-size:.7rem"><?= $c['inv_count'] ?> inv</div>
              </div>
            </li>
            <?php endforeach; ?>
          </ul>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
