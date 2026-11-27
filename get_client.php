<?php
/**
 * InvoQuick — get_client.php
 * AJAX endpoint: fetch a single client record.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorised.']);
    exit;
}

$userId   = (int)$_SESSION['user_id'];
$clientId = (int)($_GET['id'] ?? 0);

if ($clientId <= 0) {
    echo json_encode(['error' => 'Invalid client ID.']);
    exit;
}

$db   = getDB();
$stmt = $db->prepare(
    "SELECT id, name, company, email, phone, address, city, country, ntn, strn, client_type, atl_status
     FROM clients
     WHERE id = ? AND user_id = ?
     LIMIT 1"
);
$stmt->execute([$clientId, $userId]);
$client = $stmt->fetch();

if (!$client) {
    echo json_encode(['error' => 'Client not found.']);
    exit;
}

echo json_encode($client);
