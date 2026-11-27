<?php
/**
 * InvoQuick — health.php
 * Microservices / Load Balancer Health Probe & Node Identifier.
 *
 * Used by Nginx / HAProxy / AWS ALB / Cloudflare to determine if this backend node
 * is healthy and capable of accepting traffic.
 */

declare(strict_types=1);

$startTime = microtime(true);

// 1. Memory and System Status
$memUsage = memory_get_usage(true);
$phpVersion = PHP_VERSION;

// 2. Database Connectivity Check
$dbStatus = 'unhealthy';
$dbLatencyMs = 0.0;

try {
    require_once __DIR__ . '/config.php';
    require_once __DIR__ . '/includes/db.php';

    $dbStart = microtime(true);
    $pdo = getDB();
    $stmt = $pdo->query("SELECT 1");
    if ($stmt && $stmt->fetchColumn() == 1) {
        $dbStatus = 'healthy';
        $dbLatencyMs = round((microtime(true) - $dbStart) * 1000, 2);
    }
} catch (\Throwable $e) {
    $dbStatus = 'error: ' . $e->getMessage();
}

// 3. Overall Server State
$isHealthy = ($dbStatus === 'healthy');
$httpCode = $isHealthy ? 200 : 503;

http_response_code($httpCode);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

// Unique Node ID (Can be set via environment variable NODE_ID or fallback to hostname/port)
$nodeId = getenv('NODE_ID') ?: ($_SERVER['SERVER_ADDR'] ?? gethostname()) . ':' . ($_SERVER['SERVER_PORT'] ?? '80');
$nodeRole = getenv('NODE_ROLE') ?: 'Application Node';

$response = [
    'status'       => $isHealthy ? 'UP' : 'DOWN',
    'node_id'      => $nodeId,
    'node_role'    => $nodeRole,
    'timestamp'    => date('c'),
    'uptime_check' => [
        'database'        => $dbStatus,
        'db_latency_ms'   => $dbLatencyMs,
        'memory_bytes'    => $memUsage,
        'memory_human'    => round($memUsage / 1048576, 2) . ' MB',
        'php_version'     => $phpVersion,
        'response_time_ms'=> round((microtime(true) - $startTime) * 1000, 2),
    ],
];

echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
exit;
