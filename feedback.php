<?php
/**
 * InvoQuick — feedback.php
 * Comprehensive Feedback, Bug Reporting & Customer Complaint Management System.
 *
 * Capabilities:
 * 1. User Complaint / Bug Report submission with screenshots & attachments.
 * 2. User Ticket Status Tracker (Open, In Progress, Resolved).
 * 3. 1-Click WhatsApp Live Support connection.
 * 4. Admin Management Dashboard (for Owner/Admin to inspect, reply, and resolve tickets).
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user   = getCurrentUser();
$db     = getDB();
$userId = (int)$user['id'];
$isAdmin = ($userId === 1); // User #1 is the system owner/admin

$viewAll = $isAdmin && (isset($_GET['view']) && $_GET['view'] === 'all');

// ── Handle POST: Submit New Feedback / Complaint ─────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['submit_ticket'])) {
    checkCsrf();

    $category    = trim($_POST['category'] ?? 'bug');
    $priority    = trim($_POST['priority'] ?? 'medium');
    $subject     = trim($_POST['subject'] ?? '');
    $description = trim($_POST['description'] ?? '');

    $allowedCats = ['bug', 'feature', 'billing', 'question', 'other'];
    $allowedPrio = ['low', 'medium', 'high', 'urgent'];

    if (!in_array($category, $allowedCats, true)) $category = 'bug';
    if (!in_array($priority, $allowedPrio, true)) $priority = 'medium';

    $errors = [];
    if (empty($subject)) {
        $errors[] = 'Please enter a brief subject for your complaint or feedback.';
    }
    if (empty($description)) {
        $errors[] = 'Please provide details or steps to reproduce the issue.';
    }

    // Optional Screenshot / Attachment upload
    $attachmentPath = null;
    if (!empty($_FILES['attachment']['name'])) {
        $up = secureUploadFile(
            file: $_FILES['attachment'],
            type: 'document',
            subDir: 'receipts',
            filenamePrefix: 'ticket_' . $userId,
            maxBytes: 5 * 1024 * 1024
        );
        if ($up['success']) {
            $attachmentPath = $up['path'];
        } else {
            $errors[] = $up['error'];
        }
    }

    if (empty($errors)) {
        $ticketNum = 'TKT-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

        $stmt = $db->prepare(
            "INSERT INTO support_tickets (user_id, ticket_number, category, subject, description, priority, attachment_path, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'open', NOW())"
        );
        $stmt->execute([
            $userId,
            $ticketNum,
            $category,
            $subject,
            $description,
            $priority,
            $attachmentPath
        ]);

        flash('success', "✅ Thank you! Your complaint / feedback <strong>#{$ticketNum}</strong> has been received. Our team will review and resolve it promptly.");
        header('Location: ' . APP_URL . '/feedback.php');
        exit;
    } else {
        flash('danger', implode('<br>', $errors));
    }
}

// ── Handle POST: Admin Reply & Status Update ─────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['admin_update_ticket']) && $isAdmin) {
    checkCsrf();

    $ticketId   = (int)($_POST['ticket_id'] ?? 0);
    $newStatus  = trim($_POST['status'] ?? 'resolved');
    $adminReply = trim($_POST['admin_reply'] ?? '');

    $allowedStatus = ['open', 'in_progress', 'resolved', 'closed'];
    if (!in_array($newStatus, $allowedStatus, true)) $newStatus = 'resolved';

    $resolvedAt = ($newStatus === 'resolved' || $newStatus === 'closed') ? date('Y-m-d H:i:s') : null;

    $stmt = $db->prepare(
        "UPDATE support_tickets
         SET status = ?, admin_reply = ?, resolved_at = ?
         WHERE id = ?"
    );
    $stmt->execute([$newStatus, $adminReply, $resolvedAt, $ticketId]);

    flash('success', 'Ticket updated successfully.');
    header('Location: ' . APP_URL . '/feedback.php' . ($viewAll ? '?view=all' : ''));
    exit;
}

// ── Fetch Tickets ─────────────────────────────────────────────
if ($viewAll) {
    $tktStmt = $db->query(
        "SELECT t.*, u.name AS user_name, u.email AS user_email
         FROM support_tickets t
         JOIN users u ON u.id = t.user_id
         ORDER BY (CASE WHEN t.status = 'open' THEN 1 WHEN t.status = 'in_progress' THEN 2 ELSE 3 END), t.created_at DESC"
    );
    $tickets = $tktStmt->fetchAll();
} else {
    $tktStmt = $db->prepare(
        "SELECT * FROM support_tickets
         WHERE user_id = ?
         ORDER BY created_at DESC"
    );
    $tktStmt->execute([$userId]);
    $tickets = $tktStmt->fetchAll();
}

$pageTitle = 'Help, Feedback & Complaints';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
  <?php showFlash(); ?>

  <!-- Header -->
  <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
    <div>
      <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-1">
          <li class="breadcrumb-item"><a href="<?= APP_URL ?>/dashboard.php">Dashboard</a></li>
          <li class="breadcrumb-item active">Support &amp; Feedback</li>
        </ol>
      </nav>
      <h1 class="page-title mb-0">Help, Feedback &amp; Complaints</h1>
      <p class="text-muted small mb-0">Kuch masla arha hai? Report karein, hamari team foran fix karegi!</p>
    </div>
    <div class="d-flex gap-2">
      <?php if ($isAdmin): ?>
        <?php if ($viewAll): ?>
          <a href="<?= APP_URL ?>/feedback.php" class="btn btn-outline-secondary">
            <i class="bi bi-person me-1"></i>My Own Tickets
          </a>
        <?php else: ?>
          <a href="<?= APP_URL ?>/feedback.php?view=all" class="btn btn-primary">
            <i class="bi bi-shield-check me-1"></i>Admin: View All User Tickets
          </a>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- WhatsApp Instant Support Banner -->
  <div class="card border-0 shadow-sm mb-4 text-white" style="border-radius:14px;background:linear-gradient(135deg,#059669,#10B981)">
    <div class="card-body p-4">
      <div class="row align-items-center g-3">
        <div class="col-12 col-md-8">
          <div class="d-flex align-items-center gap-3">
            <div style="width:54px;height:54px;border-radius:14px;background:rgba(255,255,255,0.2);display:flex;align-items:center;justify-content:center;font-size:1.8rem">
              <i class="bi bi-whatsapp"></i>
            </div>
            <div>
              <h5 class="fw-bold mb-1">Need Urgent Help? Chat Directly on WhatsApp</h5>
              <div class="small opacity-90">
                Agar koi emergency issue hai, aap seedha hamari engineering team se WhatsApp par rabta kar sakte hain.
              </div>
            </div>
          </div>
        </div>
        <div class="col-12 col-md-4 text-md-end">
          <?php
          $waSupportMsg = "Assalam-o-Alaikum Support Team!\nI am using InvoQuick (User: " . $user['name'] . ", Email: " . $user['email'] . ") and need help with: ";
          $waSupportUrl = "https://api.whatsapp.com/send?phone=" . urlencode(SUPPORT_WHATSAPP) . "&text=" . urlencode($waSupportMsg);
          ?>
          <a href="<?= e($waSupportUrl) ?>" target="_blank" rel="noopener" class="btn btn-light text-success fw-bold px-4 py-2 shadow-sm">
            <i class="bi bi-whatsapp me-2"></i>Live WhatsApp Chat
          </a>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4">
    <!-- Left: Submit Feedback / Complaint Form -->
    <div class="col-12 col-lg-5">
      <div class="card border-0 shadow-sm" style="border-radius:14px;">
        <div class="card-body p-4">
          <div class="d-flex align-items-center gap-2 mb-3">
            <i class="bi bi-chat-square-text-fill text-primary fs-5"></i>
            <h5 class="fw-bold mb-0">Report an Issue or Feedback</h5>
          </div>
          <p class="text-muted small mb-4">
            Bataiye kya masla arha hai ya aapko konsa naya feature chahiye. Hamari technical team har complaint ko personally review karti hai.
          </p>

          <form method="POST" action="" enctype="multipart/form-data">
            <?= csrfField() ?>
            <input type="hidden" name="submit_ticket" value="1">

            <!-- Category -->
            <div class="mb-3">
              <label class="form-label small fw-bold text-dark">Category / Masla kis bare mein hai?</label>
              <select name="category" class="form-select" required>
                <option value="bug">🐛 Bug / Error ("Kuch masla / error arha hai")</option>
                <option value="feature">💡 Feature Request ("Naya feature chahiye")</option>
                <option value="billing">💳 Billing &amp; Payment ("Subscription / Payment issue")</option>
                <option value="question">❓ General Inquiry &amp; Help ("Madad / Sawal")</option>
                <option value="other">📌 Other Feedback</option>
              </select>
            </div>

            <!-- Priority -->
            <div class="mb-3">
              <label class="form-label small fw-bold text-dark">Priority Level</label>
              <select name="priority" class="form-select">
                <option value="low">Low (Aam feedback / sujhav)</option>
                <option value="medium" selected>Medium (Standard issue)</option>
                <option value="high">High (Kaam me rukawat arhi hai)</option>
                <option value="urgent">🔥 Urgent (Critical error / block ho raha hai)</option>
              </select>
            </div>

            <!-- Subject -->
            <div class="mb-3">
              <label class="form-label small fw-bold text-dark">Subject / Mukhtasir Unwan</label>
              <input type="text" name="subject" class="form-control" placeholder="e.g. Invoice print layout issue on mobile..." required>
            </div>

            <!-- Description -->
            <div class="mb-3">
              <label class="form-label small fw-bold text-dark">Description / Tafseelat</label>
              <textarea name="description" class="form-control" rows="4" placeholder="Detail se likhein kya masla hua ya aap kya chahte hain..." required></textarea>
            </div>

            <!-- Attachment -->
            <div class="mb-4">
              <label class="form-label small fw-bold text-dark">
                Attach Screenshot (Optional)
              </label>
              <input type="file" name="attachment" class="form-control" accept="image/*,.pdf">
              <div class="form-text small">JPG, PNG, WEBP, PDF (Max 5MB). Screenshot lagane se masla jaldi fix ho jata hai.</div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 fw-bold">
              <i class="bi bi-send-fill me-1"></i>Submit Complaint / Feedback
            </button>
          </form>
        </div>
      </div>
    </div>

    <!-- Right: Tickets History & Status -->
    <div class="col-12 col-lg-7">
      <div class="card border-0 shadow-sm" style="border-radius:14px;">
        <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
          <h5 class="fw-bold mb-0">
            <i class="bi bi-clock-history text-primary me-2"></i>
            <?= $viewAll ? 'All Registered User Complaints' : 'My Complaints & Status' ?>
          </h5>
          <span class="badge bg-light text-muted border"><?= count($tickets) ?> Ticket<?= count($tickets) !== 1 ? 's' : '' ?></span>
        </div>

        <div class="card-body p-0">
          <?php if (empty($tickets)): ?>
          <div class="text-center py-5 text-muted">
            <i class="bi bi-emoji-smile fs-1 d-block mb-2 text-success"></i>
            <strong>No complaints registered!</strong>
            <p class="small text-muted mb-0">Sab theek chal raha hai. Agar kabhi koi masla aaye toh yahan submit karein.</p>
          </div>
          <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($tickets as $t): ?>
            <?php
            $catBadge = match ($t['category']) {
                'bug'      => ['bg-danger-subtle text-danger border-danger-subtle', 'bi-bug-fill', 'Bug / Error'],
                'feature'  => ['bg-info-subtle text-info-emphasis border-info-subtle', 'bi-lightbulb-fill', 'Feature Request'],
                'billing'  => ['bg-warning-subtle text-warning-emphasis border-warning-subtle', 'bi-credit-card-fill', 'Billing Issue'],
                default    => ['bg-secondary-subtle text-secondary border-secondary-subtle', 'bi-question-circle-fill', 'Inquiry'],
            };

            $statusBadge = match ($t['status']) {
                'open'        => ['bg-warning text-dark', 'bi-hourglass-split', 'Open / Reviewing'],
                'in_progress' => ['bg-primary', 'bi-tools', 'In Progress / Fixing'],
                'resolved'    => ['bg-success', 'bi-check-circle-fill', 'Resolved / Fixed ✅'],
                default       => ['bg-secondary', 'bi-archive-fill', 'Closed'],
            };
            ?>
            <div class="list-group-item p-3 p-md-4">
              <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                <div>
                  <span class="badge bg-dark font-monospace me-1"><?= e($t['ticket_number']) ?></span>
                  <span class="badge border <?= $catBadge[0] ?> me-1">
                    <i class="bi <?= $catBadge[1] ?> me-1"></i><?= $catBadge[2] ?>
                  </span>
                  <?php if ($t['priority'] === 'urgent'): ?>
                  <span class="badge bg-danger">🔥 Urgent</span>
                  <?php endif; ?>
                  <h6 class="fw-bold text-dark mt-2 mb-1"><?= e($t['subject']) ?></h6>
                  <?php if ($viewAll && isset($t['user_name'])): ?>
                  <div class="small text-muted mb-1">
                    Submitted by: <strong><?= e($t['user_name']) ?></strong> (<?= e($t['user_email']) ?>)
                  </div>
                  <?php endif; ?>
                </div>
                <div class="text-md-end">
                  <span class="badge <?= $statusBadge[0] ?> px-2 py-1">
                    <i class="bi <?= $statusBadge[1] ?> me-1"></i><?= $statusBadge[2] ?>
                  </span>
                  <div class="text-muted small mt-1" style="font-size:0.75rem"><?= fmtDate($t['created_at']) ?></div>
                </div>
              </div>

              <p class="text-muted small mb-2" style="line-height:1.6;white-space:pre-wrap"><?= e($t['description']) ?></p>

              <?php if (!empty($t['attachment_path'])): ?>
              <div class="mb-2">
                <a href="<?= UPLOADS_URL . e($t['attachment_path']) ?>" target="_blank" class="btn btn-sm btn-light border py-0 px-2" style="font-size:0.75rem">
                  <i class="bi bi-paperclip text-primary me-1"></i>View Attached Screenshot
                </a>
              </div>
              <?php endif; ?>

              <!-- Admin Resolution Reply (If available) -->
              <?php if (!empty($t['admin_reply'])): ?>
              <div class="p-3 rounded mt-3" style="background:#ECFDF5;border-left:4px solid #10B981">
                <div class="d-flex align-items-center gap-1 text-success fw-bold small mb-1">
                  <i class="bi bi-check-circle-fill"></i> Engineering Team Response:
                </div>
                <div class="small text-dark" style="white-space:pre-wrap"><?= e($t['admin_reply']) ?></div>
                <?php if (!empty($t['resolved_at'])): ?>
                <div class="text-muted small mt-1" style="font-size:0.72rem">Resolved on: <?= fmtDate($t['resolved_at']) ?></div>
                <?php endif; ?>
              </div>
              <?php endif; ?>

              <!-- Admin Action Trigger (If Admin) -->
              <?php if ($isAdmin): ?>
              <div class="mt-3 text-end">
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#adminModal_<?= $t['id'] ?>">
                  <i class="bi bi-reply-fill me-1"></i>Admin: Reply &amp; Update Status
                </button>
              </div>

              <!-- Admin Modal -->
              <div class="modal fade text-start" id="adminModal_<?= $t['id'] ?>" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered">
                  <div class="modal-content border-0 shadow">
                    <form method="POST" action="">
                      <?= csrfField() ?>
                      <input type="hidden" name="admin_update_ticket" value="1">
                      <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">

                      <div class="modal-header">
                        <h6 class="modal-title fw-bold">Update Ticket #<?= e($t['ticket_number']) ?></h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                      </div>
                      <div class="modal-body p-4">
                        <div class="mb-3">
                          <label class="form-label small fw-bold">Ticket Status</label>
                          <select name="status" class="form-select">
                            <option value="open" <?= $t['status'] === 'open' ? 'selected' : '' ?>>Open</option>
                            <option value="in_progress" <?= $t['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress (Fixing)</option>
                            <option value="resolved" <?= $t['status'] === 'resolved' ? 'selected' : '' ?>>Resolved / Fixed</option>
                            <option value="closed" <?= $t['status'] === 'closed' ? 'selected' : '' ?>>Closed</option>
                          </select>
                        </div>
                        <div class="mb-3">
                          <label class="form-label small fw-bold">Resolution Note / Reply to User</label>
                          <textarea name="admin_reply" class="form-control" rows="3" placeholder="Explain what was fixed or answer the customer's question..."><?= e($t['admin_reply'] ?? '') ?></textarea>
                        </div>
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary fw-bold">Save &amp; Send Update</button>
                      </div>
                    </form>
                  </div>
                </div>
              </div>
              <?php endif; ?>

            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
