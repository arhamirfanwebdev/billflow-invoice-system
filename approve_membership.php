<?php
/**
 * InvoQuick — approve_membership.php
 * Handles Owner's approval or rejection of membership upgrade requests.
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
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

checkCsrf();

$requestId = (int)($_POST['request_id'] ?? 0);
$action    = trim($_POST['action'] ?? 'approve');

if ($requestId <= 0) {
    flash('danger', 'Invalid request ID.');
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

$stmt = $db->prepare("SELECT * FROM membership_requests WHERE id = ? LIMIT 1");
$stmt->execute([$requestId]);
$req = $stmt->fetch();

if (!$req) {
    flash('danger', 'Membership request not found.');
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

if ($action === 'approve') {
    // 1. Update user's plan in users table
    $db->prepare(
        "UPDATE users
         SET plan = ?, subscription_status = 'active'
         WHERE id = ?"
    )->execute([$req['plan'], $req['user_id']]);

    // 2. Mark request as approved
    $db->prepare(
        "UPDATE membership_requests
         SET status = 'approved', updated_at = NOW()
         WHERE id = ?"
    )->execute([$requestId]);

    // 3. Send Subscription Activation Confirmation Email to User
    $uStmt = $db->prepare("SELECT id, name, email FROM users WHERE id = ? LIMIT 1");
    $uStmt->execute([(int)$req['user_id']]);
    $targetUser = $uStmt->fetch();
    if ($targetUser && !empty($targetUser['email'])) {
        sendSubscriptionActivatedMail(
            $targetUser,
            (string)$req['plan'],
            (string)($req['billing'] ?? 'monthly'),
            (float)($req['amount'] ?? 0)
        );
    }

    logActivity((int)$user['id'], 'user', (int)$req['user_id'], 'plan_upgraded', "Approved {$req['plan']} membership upgrade via {$req['payment_method']}");

    flash('success', "Membership for user #{$req['user_id']} approved! Upgraded to " . ucfirst($req['plan']) . " plan and confirmation email sent.");
} elseif ($action === 'reject') {
    $db->prepare(
        "UPDATE membership_requests
         SET status = 'rejected', updated_at = NOW()
         WHERE id = ?"
    )->execute([$requestId]);

    flash('warning', "Membership request #{$requestId} has been rejected.");
}

header('Location: ' . APP_URL . '/dashboard.php');
exit;
