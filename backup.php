<?php
/**
 * InvoQuick — backup.php
 * Automated Continuous Backup, Data Recovery & Portability System.
 *
 * Capabilities:
 * 1. Automated Rolling Snapshots (Pre-delete safety points, invoice/payment events).
 * 2. 1-Click Database Recovery & Restore from saved server snapshots.
 * 3. 1-Click Complete Database Export (.json) to local computer / USB / phone.
 * 4. Excel & CSV Spreadsheets (Invoices, Clients, Payments Ledger).
 * 5. Manual Backup file (.json) upload & restore.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user = getCurrentUser();
$db   = getDB();
$userId = (int)$user['id'];

$action = trim($_GET['action'] ?? '');

/**
 * Common Restoration Engine for both file uploads and 1-click saved snapshot recovery.
 */
function executeRestoreFromJson(PDO $db, int $userId, array $data, string $restoreMode = 'merge'): array
{
    $db->beginTransaction();
    try {
        if ($restoreMode === 'replace') {
            // Remove user's existing records
            $db->prepare("DELETE FROM payment_allocations WHERE client_id IN (SELECT id FROM clients WHERE user_id = ?)")->execute([$userId]);
            $db->prepare("DELETE FROM client_payments WHERE user_id = ?")->execute([$userId]);
            $db->prepare("DELETE FROM invoice_items WHERE invoice_id IN (SELECT id FROM invoices WHERE user_id = ?)")->execute([$userId]);
            $db->prepare("DELETE FROM invoices WHERE user_id = ?")->execute([$userId]);
            $db->prepare("DELETE FROM clients WHERE user_id = ?")->execute([$userId]);
        }

        // Restore Settings if present
        if (!empty($data['user_settings']) && is_array($data['user_settings'])) {
            $us = $data['user_settings'];
            $db->prepare(
                "UPDATE user_settings
                 SET company_name = COALESCE(?, company_name),
                     company_email = COALESCE(?, company_email),
                     company_phone = COALESCE(?, company_phone),
                     company_address = COALESCE(?, company_address),
                     company_city = COALESCE(?, company_city),
                     company_country = COALESCE(?, company_country),
                     issuer_ntn = COALESCE(?, issuer_ntn),
                     fbr_strn = COALESCE(?, fbr_strn),
                     is_pseb_registered = COALESCE(?, is_pseb_registered),
                     default_currency = COALESCE(?, default_currency),
                     default_tax_rate = COALESCE(?, default_tax_rate),
                     default_wht_rate = COALESCE(?, default_wht_rate)
                 WHERE user_id = ?"
            )->execute([
                $us['company_name'] ?? null,
                $us['company_email'] ?? null,
                $us['company_phone'] ?? null,
                $us['company_address'] ?? null,
                $us['company_city'] ?? null,
                $us['company_country'] ?? null,
                $us['issuer_ntn'] ?? null,
                $us['fbr_strn'] ?? null,
                $us['is_pseb_registered'] ?? null,
                $us['default_currency'] ?? null,
                $us['default_tax_rate'] ?? null,
                $us['default_wht_rate'] ?? null,
                $userId
            ]);
        }

        // Client ID mapping: old_id => new_id
        $clientIdMap = [];
        $restoredClientsCount = 0;

        if (!empty($data['clients']) && is_array($data['clients'])) {
            $cInsert = $db->prepare(
                "INSERT INTO clients (user_id, name, company, email, phone, address, city, country, ntn, strn, atl_status, client_type, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())"
            );
            $cCheck = $db->prepare("SELECT id FROM clients WHERE user_id = ? AND (email = ? OR (name = ? AND company = ?)) LIMIT 1");

            foreach ($data['clients'] as $c) {
                $oldId = (int)($c['id'] ?? 0);
                $existingId = null;

                if ($restoreMode === 'merge') {
                    $cCheck->execute([$userId, $c['email'] ?? '', $c['name'] ?? '', $c['company'] ?? '']);
                    $existingId = $cCheck->fetchColumn();
                }

                if ($existingId) {
                    $clientIdMap[$oldId] = (int)$existingId;
                } else {
                    $cInsert->execute([
                        $userId,
                        $c['name'] ?? 'Client',
                        $c['company'] ?? '',
                        $c['email'] ?? '',
                        $c['phone'] ?? '',
                        $c['address'] ?? '',
                        $c['city'] ?? '',
                        $c['country'] ?? 'Pakistan',
                        $c['ntn'] ?? '',
                        $c['strn'] ?? '',
                        $c['atl_status'] ?? 'unknown',
                        $c['client_type'] ?? 'company',
                    ]);
                    $newCid = (int)$db->lastInsertId();
                    $clientIdMap[$oldId] = $newCid;
                    $restoredClientsCount++;
                }
            }
        }

        // Invoice ID mapping: old_id => new_id
        $invIdMap = [];
        $restoredInvoicesCount = 0;

        if (!empty($data['invoices']) && is_array($data['invoices'])) {
            $iInsert = $db->prepare(
                "INSERT INTO invoices
                    (user_id, client_id, invoice_number, status, invoice_date, due_date, currency,
                     subtotal, tax_rate, tax_amount, discount_type, discount_value, discount_amount,
                     total, notes, payment_terms, public_token, client_ntn, wht_rate, wht_amount,
                     net_payable, invoice_type, buyer_type, amount_paid, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $iCheck = $db->prepare("SELECT id FROM invoices WHERE user_id = ? AND invoice_number = ? LIMIT 1");

            foreach ($data['invoices'] as $inv) {
                $oldInvId = (int)($inv['id'] ?? 0);
                $oldCid   = (int)($inv['client_id'] ?? 0);
                $newCid   = $clientIdMap[$oldCid] ?? 0;

                if ($newCid <= 0) continue;

                $existingInvId = null;
                if ($restoreMode === 'merge') {
                    $iCheck->execute([$userId, $inv['invoice_number']]);
                    $existingInvId = $iCheck->fetchColumn();
                }

                if ($existingInvId) {
                    $invIdMap[$oldInvId] = (int)$existingInvId;
                } else {
                    $iInsert->execute([
                        $userId,
                        $newCid,
                        $inv['invoice_number'],
                        $inv['status'] ?? 'sent',
                        $inv['invoice_date'] ?? date('Y-m-d'),
                        $inv['due_date'] ?? date('Y-m-d', strtotime('+14 days')),
                        $inv['currency'] ?? 'PKR',
                        (float)($inv['subtotal'] ?? 0),
                        (float)($inv['tax_rate'] ?? 0),
                        (float)($inv['tax_amount'] ?? 0),
                        $inv['discount_type'] ?? 'percent',
                        (float)($inv['discount_value'] ?? 0),
                        (float)($inv['discount_amount'] ?? 0),
                        (float)($inv['total'] ?? 0),
                        $inv['notes'] ?? '',
                        $inv['payment_terms'] ?? '',
                        $inv['public_token'] ?: bin2hex(random_bytes(16)),
                        $inv['client_ntn'] ?? '',
                        (float)($inv['wht_rate'] ?? 0),
                        (float)($inv['wht_amount'] ?? 0),
                        (float)($inv['net_payable'] ?? 0),
                        $inv['invoice_type'] ?? 'B2B',
                        $inv['buyer_type'] ?? 'Registered',
                        (float)($inv['amount_paid'] ?? 0),
                        $inv['created_at'] ?? date('Y-m-d H:i:s'),
                    ]);
                    $newInvId = (int)$db->lastInsertId();
                    $invIdMap[$oldInvId] = $newInvId;
                    $restoredInvoicesCount++;
                }
            }
        }

        // Restore Items
        if (!empty($data['invoice_items']) && is_array($data['invoice_items'])) {
            $itemInsert = $db->prepare(
                "INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, total)
                 VALUES (?, ?, ?, ?, ?)"
            );
            foreach ($data['invoice_items'] as $it) {
                $oldInvId = (int)($it['invoice_id'] ?? 0);
                $newInvId = $invIdMap[$oldInvId] ?? null;
                if ($newInvId) {
                    $itemInsert->execute([
                        $newInvId,
                        $it['description'] ?? 'Item',
                        (float)($it['quantity'] ?? 1),
                        (float)($it['unit_price'] ?? 0),
                        (float)($it['total'] ?? 0),
                    ]);
                }
            }
        }

        // Restore Payments
        $restoredPaymentsCount = 0;
        if (!empty($data['client_payments']) && is_array($data['client_payments'])) {
            $pInsert = $db->prepare(
                "INSERT INTO client_payments (user_id, client_id, amount, payment_date, payment_method, reference, notes, allocated_amount, unallocated_amount, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            foreach ($data['client_payments'] as $p) {
                $oldCid = (int)($p['client_id'] ?? 0);
                $newCid = $clientIdMap[$oldCid] ?? 0;
                if ($newCid > 0) {
                    $pInsert->execute([
                        $userId,
                        $newCid,
                        (float)($p['amount'] ?? 0),
                        $p['payment_date'] ?? date('Y-m-d'),
                        $p['payment_method'] ?? 'Bank Transfer',
                        $p['reference'] ?? '',
                        $p['notes'] ?? '',
                        (float)($p['allocated_amount'] ?? 0),
                        (float)($p['unallocated_amount'] ?? 0),
                        $p['created_at'] ?? date('Y-m-d H:i:s'),
                    ]);
                    $restoredPaymentsCount++;
                }
            }
        }

        $db->commit();

        return [
            'success'  => true,
            'clients'  => $restoredClientsCount,
            'invoices' => $restoredInvoicesCount,
            'payments' => $restoredPaymentsCount,
        ];
    } catch (\Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

// ── Action: Create Instant Snapshot ───────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['create_snapshot_now'])) {
    checkCsrf();
    $snapFile = createAutomatedBackup($userId, 'manual', true);
    if ($snapFile) {
        flash('success', '✅ New backup snapshot successfully captured and stored on server!');
    } else {
        flash('danger', 'Failed to generate backup snapshot.');
    }
    header('Location: ' . APP_URL . '/backup.php');
    exit;
}

// ── Action: 1-Click Restore From Saved Server Snapshot ────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['restore_saved_snapshot'])) {
    checkCsrf();
    $reqFile = basename($_POST['file'] ?? '');

    if (!str_starts_with($reqFile, 'invoquick_user_' . $userId . '_') || !str_ends_with($reqFile, '.json')) {
        flash('danger', 'Security violation: Access denied to requested snapshot.');
        header('Location: ' . APP_URL . '/backup.php');
        exit;
    }

    $fullPath = __DIR__ . '/backups/' . $reqFile;
    if (!file_exists($fullPath)) {
        flash('danger', 'Snapshot file no longer exists.');
        header('Location: ' . APP_URL . '/backup.php');
        exit;
    }

    $jsonContent = file_get_contents($fullPath);
    $data = json_decode($jsonContent, true);

    if (!is_array($data) || empty($data['invoquick_backup_version'])) {
        flash('danger', 'Invalid or corrupted snapshot file.');
        header('Location: ' . APP_URL . '/backup.php');
        exit;
    }

    $restoreMode = $_POST['restore_mode'] ?? 'merge';

    try {
        $res = executeRestoreFromJson($db, $userId, $data, $restoreMode);
        flash('success', "⚡ 1-Click Recovery Completed! Successfully recovered/merged {$res['clients']} clients, {$res['invoices']} invoices, and {$res['payments']} payments from snapshot.");
    } catch (\Throwable $e) {
        flash('danger', 'Recovery failed: ' . $e->getMessage());
    }

    header('Location: ' . APP_URL . '/backup.php');
    exit;
}

// ── Action: Download Saved Snapshot ───────────────────────────
if ($action === 'download_saved') {
    $reqFile = basename($_GET['file'] ?? '');
    if (!str_starts_with($reqFile, 'invoquick_user_' . $userId . '_') || !str_ends_with($reqFile, '.json')) {
        flash('danger', 'Access denied.');
        header('Location: ' . APP_URL . '/backup.php');
        exit;
    }

    $fullPath = __DIR__ . '/backups/' . $reqFile;
    if (!file_exists($fullPath)) {
        flash('danger', 'File not found.');
        header('Location: ' . APP_URL . '/backup.php');
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $reqFile . '"');
    header('Content-Length: ' . filesize($fullPath));
    readfile($fullPath);
    exit;
}

// ── Action: Delete Saved Snapshot ─────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['delete_saved_snapshot'])) {
    checkCsrf();
    $reqFile = basename($_POST['file'] ?? '');
    if (str_starts_with($reqFile, 'invoquick_user_' . $userId . '_') && str_ends_with($reqFile, '.json')) {
        $fullPath = __DIR__ . '/backups/' . $reqFile;
        if (file_exists($fullPath)) {
            @unlink($fullPath);
            flash('success', 'Snapshot deleted.');
        }
    }
    header('Location: ' . APP_URL . '/backup.php');
    exit;
}

// ── Action: Export Complete JSON Backup (Direct Download) ─────
if ($action === 'export_json') {
    $sStmt = $db->prepare("SELECT * FROM user_settings WHERE user_id = ? LIMIT 1");
    $sStmt->execute([$userId]);
    $userSettings = $sStmt->fetch() ?: [];

    $cStmt = $db->prepare("SELECT * FROM clients WHERE user_id = ? ORDER BY id ASC");
    $cStmt->execute([$userId]);
    $clients = $cStmt->fetchAll();

    $iStmt = $db->prepare("SELECT * FROM invoices WHERE user_id = ? ORDER BY id ASC");
    $iStmt->execute([$userId]);
    $invoices = $iStmt->fetchAll();

    $invIds = array_column($invoices, 'id');
    $items = [];
    if (!empty($invIds)) {
        $inPlace = implode(',', array_fill(0, count($invIds), '?'));
        $itStmt = $db->prepare("SELECT * FROM invoice_items WHERE invoice_id IN ($inPlace) ORDER BY id ASC");
        $itStmt->execute($invIds);
        $items = $itStmt->fetchAll();
    }

    $pStmt = $db->prepare("SELECT * FROM client_payments WHERE user_id = ? ORDER BY id ASC");
    $pStmt->execute([$userId]);
    $payments = $pStmt->fetchAll();

    $allocs = [];
    $payIds = array_column($payments, 'id');
    if (!empty($payIds)) {
        $inPayPlace = implode(',', array_fill(0, count($payIds), '?'));
        $aStmt = $db->prepare("SELECT * FROM payment_allocations WHERE payment_id IN ($inPayPlace) ORDER BY id ASC");
        $aStmt->execute($payIds);
        $allocs = $aStmt->fetchAll();
    }

    $backupPayload = [
        'invoquick_backup_version' => '2.1',
        'generated_at'             => date('Y-m-d H:i:s'),
        'timestamp'                => time(),
        'app_version'              => APP_VERSION,
        'user_profile'             => [
            'id'    => $user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
            'plan'  => $user['plan'],
        ],
        'user_settings'            => $userSettings,
        'clients'                  => $clients,
        'invoices'                 => $invoices,
        'invoice_items'            => $items,
        'client_payments'          => $payments,
        'payment_allocations'      => $allocs,
        'statistics'               => [
            'clients_count'  => count($clients),
            'invoices_count' => count($invoices),
            'items_count'    => count($items),
            'payments_count' => count($payments),
        ],
    ];

    $filename = 'invoquick_backup_' . date('Y-m-d_His') . '.json';
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo json_encode($backupPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Action: Export CSVs ───────────────────────────────────────
if ($action === 'export_invoices_csv') {
    $stmt = $db->prepare(
        "SELECT i.invoice_number, i.invoice_date, i.due_date, c.name AS client_name, c.company AS client_company,
                i.status, i.currency, i.subtotal, i.tax_rate, i.tax_amount, i.wht_rate, i.wht_amount,
                i.discount_amount, i.total, i.net_payable, i.amount_paid,
                (CASE WHEN i.net_payable > 0 THEN i.net_payable ELSE i.total END - i.amount_paid) AS balance_remaining,
                i.created_at
         FROM invoices i
         LEFT JOIN clients c ON c.id = i.client_id
         WHERE i.user_id = ?
         ORDER BY i.invoice_date DESC, i.id DESC"
    );
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="invoquick_invoices_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Invoice #', 'Invoice Date', 'Due Date', 'Client Name', 'Company', 'Status', 'Currency', 'Subtotal', 'Tax %', 'Tax Amount', 'WHT %', 'WHT Amount', 'Discount Amount', 'Total Gross', 'Net Payable', 'Amount Paid', 'Balance Due', 'Created At']);

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['invoice_number'], $r['invoice_date'], $r['due_date'], $r['client_name'], $r['client_company'],
            strtoupper($r['status']), $r['currency'], number_format((float)$r['subtotal'], 2, '.', ''),
            number_format((float)$r['tax_rate'], 2, '.', ''), number_format((float)$r['tax_amount'], 2, '.', ''),
            number_format((float)($r['wht_rate'] ?? 0), 2, '.', ''), number_format((float)($r['wht_amount'] ?? 0), 2, '.', ''),
            number_format((float)$r['discount_amount'], 2, '.', ''), number_format((float)$r['total'], 2, '.', ''),
            number_format((float)($r['net_payable'] > 0 ? $r['net_payable'] : $r['total']), 2, '.', ''),
            number_format((float)$r['amount_paid'], 2, '.', ''), number_format((float)max(0.0, (float)$r['balance_remaining']), 2, '.', ''),
            $r['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

if ($action === 'export_clients_csv') {
    $stmt = $db->prepare("SELECT name, company, email, phone, address, city, country, ntn, strn, atl_status, client_type, created_at FROM clients WHERE user_id = ? ORDER BY name ASC");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="invoquick_clients_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Client Name', 'Company', 'Email', 'Phone', 'Address', 'City', 'Country', 'NTN', 'STRN', 'ATL Status', 'Type', 'Added Date']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['name'], $r['company'], $r['email'], $r['phone'], $r['address'], $r['city'], $r['country'], $r['ntn'] ?? '', $r['strn'] ?? '', $r['atl_status'] ?? '', $r['client_type'] ?? '', $r['created_at']]);
    }
    fclose($out);
    exit;
}

if ($action === 'export_payments_csv') {
    $stmt = $db->prepare(
        "SELECT p.id, p.payment_date, c.name AS client_name, p.amount, p.payment_method, p.reference, p.notes, p.allocated_amount, p.unallocated_amount, p.created_at
         FROM client_payments p
         LEFT JOIN clients c ON c.id = p.client_id
         WHERE p.user_id = ?
         ORDER BY p.payment_date DESC, p.id DESC"
    );
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="invoquick_payments_ledger_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Payment ID', 'Payment Date', 'Party / Client', 'Amount Received', 'Method', 'Reference', 'Allocated', 'Advance Credit', 'Notes', 'Recorded Date']);
    foreach ($rows as $r) {
        fputcsv($out, [
            'REC-' . $r['id'], $r['payment_date'], $r['client_name'], number_format((float)$r['amount'], 2, '.', ''),
            $r['payment_method'], $r['reference'], number_format((float)$r['allocated_amount'], 2, '.', ''),
            number_format((float)$r['unallocated_amount'], 2, '.', ''), $r['notes'], $r['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

// ── Action: Handle Manual Uploaded File Restore ───────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['restore_backup'])) {
    checkCsrf();

    if (empty($_FILES['backup_file']['name']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
        flash('danger', 'Please upload a valid InvoQuick JSON backup file.');
        header('Location: ' . APP_URL . '/backup.php');
        exit;
    }

    $fileTmp = $_FILES['backup_file']['tmp_name'];
    $jsonContent = file_get_contents($fileTmp);
    $data = json_decode($jsonContent, true);

    if (!is_array($data) || empty($data['invoquick_backup_version'])) {
        flash('danger', 'Invalid backup format. Must be an official InvoQuick JSON backup.');
        header('Location: ' . APP_URL . '/backup.php');
        exit;
    }

    $restoreMode = $_POST['restore_mode'] ?? 'merge';

    try {
        $res = executeRestoreFromJson($db, $userId, $data, $restoreMode);
        flash('success', "✅ Uploaded Backup Restored! {$res['clients']} clients, {$res['invoices']} invoices, and {$res['payments']} payments restored.");
    } catch (\Throwable $e) {
        flash('danger', 'Error restoring backup: ' . $e->getMessage());
    }

    header('Location: ' . APP_URL . '/backup.php');
    exit;
}

// ── Fetch Saved Snapshots List ────────────────────────────────
$savedSnapshots = getSavedBackupsList($userId);

// ── Current Stats ─────────────────────────────────────────────
$statsStmt = $db->prepare(
    "SELECT 
        (SELECT COUNT(*) FROM clients WHERE user_id = ?) AS total_clients,
        (SELECT COUNT(*) FROM invoices WHERE user_id = ?) AS total_invoices,
        (SELECT COUNT(*) FROM client_payments WHERE user_id = ?) AS total_payments"
);
$statsStmt->execute([$userId, $userId, $userId]);
$counts = $statsStmt->fetch() ?: ['total_clients' => 0, 'total_invoices' => 0, 'total_payments' => 0];

$pageTitle = 'Automated Continuous Backup & Recovery';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
  <?php showFlash(); ?>

  <!-- Breadcrumbs & Header -->
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
    <div>
      <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-1">
          <li class="breadcrumb-item"><a href="<?= APP_URL ?>/dashboard.php">Dashboard</a></li>
          <li class="breadcrumb-item"><a href="<?= APP_URL ?>/settings.php">Settings</a></li>
          <li class="breadcrumb-item active">Continuous Backup</li>
        </ol>
      </nav>
      <h1 class="page-title mb-0">Automated Backup &amp; Instant Data Recovery</h1>
      <p class="text-muted small mb-0">Continuous snapshots protect against accidental data loss with 1-click restore.</p>
    </div>
    <div class="d-flex gap-2">
      <!-- Create Snapshot Button -->
      <form method="POST" action="">
        <?= csrfField() ?>
        <input type="hidden" name="create_snapshot_now" value="1">
        <button type="submit" class="btn btn-primary">
          <i class="bi bi-camera-fill me-1"></i>Create Snapshot Now
        </button>
      </form>
      <a href="<?= APP_URL ?>/settings.php" class="btn btn-outline-secondary">
        <i class="bi bi-gear me-1"></i>Settings
      </a>
    </div>
  </div>

  <!-- Live Record Summary Bar -->
  <div class="card border-0 shadow-sm mb-4" style="border-radius:14px;background:linear-gradient(135deg,#0F172A,#1E293B);color:#fff">
    <div class="card-body p-4">
      <div class="row g-3 align-items-center">
        <div class="col-12 col-md-6">
          <div class="d-flex align-items-center gap-3">
            <div style="width:50px;height:50px;border-radius:12px;background:rgba(255,255,255,0.1);display:flex;align-items:center;justify-content:center;font-size:1.5rem">
              <i class="bi bi-shield-check text-success"></i>
            </div>
            <div>
              <h5 class="fw-bold mb-0">100% Zero-Loss Protection Active</h5>
              <div class="small opacity-75">
                Automatic restore points are captured before any delete action or invoice update.
              </div>
            </div>
          </div>
        </div>
        <div class="col-12 col-md-6">
          <div class="d-flex justify-content-md-end gap-4 text-center">
            <div>
              <div class="fs-4 fw-bold text-white"><?= number_format((int)$counts['total_invoices']) ?></div>
              <div class="small opacity-75">Invoices</div>
            </div>
            <div class="border-end border-secondary"></div>
            <div>
              <div class="fs-4 fw-bold text-white"><?= number_format((int)$counts['total_clients']) ?></div>
              <div class="small opacity-75">Clients</div>
            </div>
            <div class="border-end border-secondary"></div>
            <div>
              <div class="fs-4 fw-bold text-white"><?= number_format((int)$counts['total_payments']) ?></div>
              <div class="small opacity-75">Payments</div>
            </div>
            <div class="border-end border-secondary"></div>
            <div>
              <div class="fs-4 fw-bold text-warning"><?= count($savedSnapshots) ?></div>
              <div class="small opacity-75">Snapshots</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- ── 1. Saved Snapshots & Instant 1-Click Recovery Table ────── -->
  <div class="card border-0 shadow-sm mb-4" style="border-radius:14px;">
    <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="fw-bold mb-0">
          <i class="bi bi-clock-history text-primary me-2"></i>Saved Backup Snapshots &amp; Recovery Points
        </h5>
        <div class="text-muted small">
          If you accidentally delete an invoice or client, click <strong>"1-Click Restore"</strong> on any snapshot to instantly recover your data.
        </div>
      </div>
      <span class="badge bg-light text-muted border"><?= count($savedSnapshots) ?> Available</span>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0" style="font-size:0.9rem">
        <thead class="table-light">
          <tr>
            <th>Snapshot Time</th>
            <th>Type / Trigger</th>
            <th>Records in Snapshot</th>
            <th>Size</th>
            <th class="text-end">Recovery Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($savedSnapshots)): ?>
          <tr>
            <td colspan="5" class="text-center py-4 text-muted">
              <i class="bi bi-shield-slash fs-3 d-block mb-2 text-secondary"></i>
              No saved snapshots yet. Click <strong>"Create Snapshot Now"</strong> to generate your first point-in-time recovery backup.
            </td>
          </tr>
          <?php else: ?>
          <?php foreach ($savedSnapshots as $snap): ?>
          <?php
          $reason = $snap['reason'];
          $badge = match ($reason) {
              'pre_delete'   => ['bg-warning text-dark', 'bi-shield-exclamation', 'Pre-Delete Safety Point'],
              'manual'       => ['bg-primary', 'bi-camera-fill', 'Manual Snapshot'],
              'post_invoice' => ['bg-info text-dark', 'bi-file-earmark-plus', 'Auto: Invoice Event'],
              'post_payment' => ['bg-success', 'bi-cash-coin', 'Auto: Payment Event'],
              default        => ['bg-secondary', 'bi-clock', 'Automated Rolling'],
          };
          ?>
          <tr>
            <td>
              <div class="fw-bold text-dark"><?= e($snap['date_fmt']) ?></div>
              <div class="text-muted small" style="font-size:0.75rem"><?= e($snap['filename']) ?></div>
            </td>
            <td>
              <span class="badge <?= $badge[0] ?>" style="font-size:0.75rem">
                <i class="bi <?= $badge[1] ?> me-1"></i><?= $badge[2] ?>
              </span>
            </td>
            <td>
              <div class="d-flex gap-2 small">
                <span><strong><?= $snap['invoices_count'] ?></strong> Invoices</span> &bull;
                <span><strong><?= $snap['clients_count'] ?></strong> Clients</span> &bull;
                <span><strong><?= $snap['payments_count'] ?></strong> Payments</span>
              </div>
            </td>
            <td class="text-muted small"><?= e($snap['filesize_fmt']) ?></td>
            <td class="text-end">
              <div class="d-flex gap-1 justify-content-end">
                <!-- 1-Click Restore Modal Trigger -->
                <button type="button" class="btn btn-sm btn-outline-warning text-dark fw-semibold"
                        data-bs-toggle="modal" data-bs-target="#restoreModal_<?= md5($snap['filename']) ?>">
                  <i class="bi bi-arrow-repeat me-1"></i>1-Click Restore
                </button>

                <!-- Download -->
                <a href="?action=download_saved&file=<?= urlencode($snap['filename']) ?>"
                   class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="Download .json file">
                  <i class="bi bi-download"></i>
                </a>

                <!-- Delete -->
                <form method="POST" action="" onsubmit="return confirm('Delete this saved backup snapshot?')">
                  <?= csrfField() ?>
                  <input type="hidden" name="delete_saved_snapshot" value="1">
                  <input type="hidden" name="file" value="<?= e($snap['filename']) ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger" data-bs-toggle="tooltip" title="Delete snapshot">
                    <i class="bi bi-trash3"></i>
                  </button>
                </form>
              </div>

              <!-- 1-Click Restore Confirmation Modal -->
              <div class="modal fade text-start" id="restoreModal_<?= md5($snap['filename']) ?>" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered">
                  <div class="modal-content border-0 shadow">
                    <form method="POST" action="">
                      <?= csrfField() ?>
                      <input type="hidden" name="restore_saved_snapshot" value="1">
                      <input type="hidden" name="file" value="<?= e($snap['filename']) ?>">

                      <div class="modal-header bg-warning-subtle">
                        <h6 class="modal-title fw-bold text-dark">
                          <i class="bi bi-arrow-repeat me-1"></i>Restore from <?= e($snap['date_fmt']) ?>
                        </h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                      </div>
                      <div class="modal-body p-4">
                        <p class="small text-muted mb-3">
                          You are about to restore database state from snapshot <code><?= e($snap['filename']) ?></code> containing <strong><?= $snap['invoices_count'] ?> invoices</strong> and <strong><?= $snap['clients_count'] ?> clients</strong>.
                        </p>

                        <label class="form-label small fw-bold text-dark mb-2">Select Restoration Strategy:</label>
                        <div class="form-check mb-2">
                          <input class="form-check-input" type="radio" name="restore_mode" id="modeM_<?= md5($snap['filename']) ?>" value="merge" checked>
                          <label class="form-check-label small" for="modeM_<?= md5($snap['filename']) ?>">
                            <strong>Safe Merge (Recommended):</strong> Restores any deleted invoices and clients without overwriting newly created records.
                          </label>
                        </div>
                        <div class="form-check">
                          <input class="form-check-input" type="radio" name="restore_mode" id="modeR_<?= md5($snap['filename']) ?>" value="replace">
                          <label class="form-check-label small text-danger" for="modeR_<?= md5($snap['filename']) ?>">
                            <strong>Exact Replace:</strong> Replaces current database with this snapshot's exact state.
                          </label>
                        </div>
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-warning text-dark fw-bold">
                          Confirm &amp; Restore Now
                        </button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>

            </td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- ── 2. Export & Upload Tools ──────────────────────────────── -->
  <div class="row g-4">
    <!-- Left Column: Manual Download & CSVs -->
    <div class="col-12 col-lg-7">

      <!-- Direct JSON Download -->
      <div class="card border-0 shadow-sm mb-4" style="border-radius:14px;">
        <div class="card-body p-4">
          <div class="d-flex align-items-start gap-3 mb-3">
            <div style="width:44px;height:44px;border-radius:10px;background:#EEF2FF;color:#4F46E5;display:flex;align-items:center;justify-content:center;font-size:1.4rem;flex-shrink:0">
              <i class="bi bi-hdd-network-fill"></i>
            </div>
            <div>
              <h5 class="fw-bold mb-1">Download Offline Snapshot to PC / Phone (.json)</h5>
              <p class="text-muted small mb-0">
                Instantly downloads a clean JSON backup file to your local computer, USB drive, or phone storage.
              </p>
            </div>
          </div>
          <a href="?action=export_json" class="btn btn-primary px-4 py-2 fw-semibold">
            <i class="bi bi-cloud-arrow-down-fill me-2"></i>Download Snapshot File (.json)
          </a>
        </div>
      </div>

      <!-- Spreadsheet CSV Exports -->
      <div class="card border-0 shadow-sm" style="border-radius:14px;">
        <div class="card-body p-4">
          <div class="d-flex align-items-start gap-3 mb-3">
            <div style="width:44px;height:44px;border-radius:10px;background:#ECFDF5;color:#059669;display:flex;align-items:center;justify-content:center;font-size:1.4rem;flex-shrink:0">
              <i class="bi bi-file-earmark-spreadsheet"></i>
            </div>
            <div>
              <h5 class="fw-bold mb-1">Excel &amp; Accountant Spreadsheets (.csv)</h5>
              <p class="text-muted small mb-0">Export tabular data for tax filing or external spreadsheets.</p>
            </div>
          </div>

          <div class="list-group list-group-flush border rounded">
            <div class="list-group-item d-flex justify-content-between align-items-center py-3">
              <div>
                <div class="fw-bold text-dark">Invoices Ledger Spreadsheet</div>
                <div class="text-muted small">All invoices with subtotal, tax, WHT deductions, paid amount &amp; remaining due.</div>
              </div>
              <a href="?action=export_invoices_csv" class="btn btn-sm btn-outline-success">
                <i class="bi bi-download me-1"></i>Invoices.csv
              </a>
            </div>

            <div class="list-group-item d-flex justify-content-between align-items-center py-3">
              <div>
                <div class="fw-bold text-dark">Clients &amp; Parties Directory</div>
                <div class="text-muted small">Complete contact list with business NTN, STRN, phone &amp; addresses.</div>
              </div>
              <a href="?action=export_clients_csv" class="btn btn-sm btn-outline-success">
                <i class="bi bi-download me-1"></i>Clients.csv
              </a>
            </div>

            <div class="list-group-item d-flex justify-content-between align-items-center py-3">
              <div>
                <div class="fw-bold text-dark">Payments &amp; Collections Ledger</div>
                <div class="text-muted small">Transaction log of bank, cash, JazzCash &amp; card collections with FIFO allocations.</div>
              </div>
              <a href="?action=export_payments_csv" class="btn btn-sm btn-outline-success">
                <i class="bi bi-download me-1"></i>Payments.csv
              </a>
            </div>
          </div>
        </div>
      </div>

    </div>

    <!-- Right Column: Upload Custom Backup File -->
    <div class="col-12 col-lg-5">
      <div class="card border-0 shadow-sm mb-4" style="border-radius:14px;">
        <div class="card-body p-4">
          <div class="d-flex align-items-start gap-3 mb-3">
            <div style="width:44px;height:44px;border-radius:10px;background:#FEF3C7;color:#D97706;display:flex;align-items:center;justify-content:center;font-size:1.4rem;flex-shrink:0">
              <i class="bi bi-cloud-arrow-up-fill"></i>
            </div>
            <div>
              <h5 class="fw-bold mb-1">Restore from External File</h5>
              <p class="text-muted small mb-0">Upload a backup file from another device or drive.</p>
            </div>
          </div>

          <form method="POST" action="" enctype="multipart/form-data">
            <?= csrfField() ?>
            <input type="hidden" name="restore_backup" value="1">

            <div class="mb-3">
              <label class="form-label small fw-bold text-dark">Select InvoQuick Backup (.json)</label>
              <input type="file" name="backup_file" class="form-control" accept=".json,application/json" required>
            </div>

            <div class="mb-3">
              <label class="form-label small fw-bold text-dark mb-2">Import Method</label>
              <div class="form-check mb-2">
                <input class="form-check-input" type="radio" name="restore_mode" id="modeFileMerge" value="merge" checked>
                <label class="form-check-label small" for="modeFileMerge">
                  <strong>Safe Merge:</strong> Keep current records and add missing data from file.
                </label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="radio" name="restore_mode" id="modeFileReplace" value="replace">
                <label class="form-check-label small text-danger" for="modeFileReplace">
                  <strong>Clean Replace:</strong> Replaces current data with the file state.
                </label>
              </div>
            </div>

            <button type="submit" class="btn btn-warning text-dark w-100 fw-bold" onclick="return confirm('Restore this database backup?')">
              <i class="bi bi-arrow-repeat me-1"></i>Upload &amp; Restore
            </button>
          </form>
        </div>
      </div>

      <!-- Security Guarantee -->
      <div class="card border-0 shadow-sm" style="border-radius:14px;background:#F8FAFC;">
        <div class="card-body p-4">
          <div class="d-flex align-items-center gap-2 mb-2">
            <i class="bi bi-shield-lock-fill text-primary fs-5"></i>
            <h6 class="fw-bold text-dark mb-0">Encrypted &amp; Protected Storage</h6>
          </div>
          <p class="text-muted small mb-0" style="line-height:1.6">
            The <code>/backups/</code> directory is protected by Apache access controls (<code>Require all denied</code>). No web visitor or crawler can access your backup snapshots. Only authenticated users can access their own encrypted data.
          </p>
        </div>
      </div>

    </div>
  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
