<?php
/**
 * InvoQuick — save_client.php
 * AJAX endpoint: create or update a client.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/json');

// Auth check (session only — no redirect)
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorised.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

// CSRF
$posted = $_POST['csrf_token'] ?? '';
$stored = $_SESSION['csrf_token'] ?? '';
if (!hash_equals($stored, $posted)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']);
    exit;
}

$userId    = (int)$_SESSION['user_id'];
$clientId  = (int)($_POST['client_id'] ?? 0);
$name      = trim($_POST['name']    ?? '');
$company   = trim($_POST['company'] ?? '');
$email     = trim($_POST['email']   ?? '');
$phone     = trim($_POST['phone']   ?? '');
$address   = trim($_POST['address'] ?? '');
$city      = trim($_POST['city']    ?? '');
$country   = trim($_POST['country'] ?? '');
$ntn       = trim($_POST['ntn']     ?? '');
$strn      = trim($_POST['strn']    ?? '');
$clientType= in_array($_POST['client_type'] ?? '', ['individual', 'company'], true) ? $_POST['client_type'] : 'company';
$atlStatus = in_array($_POST['atl_status'] ?? '', ['filer', 'non_filer', 'unknown'], true) ? $_POST['atl_status'] : 'unknown';

// Validate
if ($name === '') {
    echo json_encode(['success' => false, 'error' => 'Client name is required.']);
    exit;
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'error' => 'Invalid email address.']);
    exit;
}

$db = getDB();

try {
    if ($clientId > 0) {
        // Update — must belong to this user
        $stmt = $db->prepare(
            "UPDATE clients
             SET name=?, company=?, email=?, phone=?, address=?, city=?, country=?, ntn=?, strn=?, client_type=?, atl_status=?
             WHERE id=? AND user_id=?"
        );
        $stmt->execute([$name, $company, $email, $phone, $address, $city, $country, $ntn, $strn, $clientType, $atlStatus, $clientId, $userId]);

        if ($stmt->rowCount() === 0) {
            // Either not found or not owned
            echo json_encode(['success' => false, 'error' => 'Client not found.']);
            exit;
        }

        $id = $clientId;
    } else {
        // Insert
        $stmt = $db->prepare(
            "INSERT INTO clients (user_id, name, company, email, phone, address, city, country, ntn, strn, client_type, atl_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$userId, $name, $company, $email, $phone, $address, $city, $country, $ntn, $strn, $clientType, $atlStatus]);
        $id = (int)$db->lastInsertId();
    }

    // Build display name for the select option
    $displayName = $name;
    if ($company !== '') {
        $displayName .= ' — ' . $company;
    }

    echo json_encode(['success' => true, 'id' => $id, 'name' => $displayName, 'ntn' => $ntn]);

} catch (\PDOException $e) {
    error_log('save_client.php PDO error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Database error. Please try again.']);
}
