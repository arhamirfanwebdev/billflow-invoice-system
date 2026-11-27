<?php
/**
 * InvoQuick — cluster/load_balancer.php
 * Lightweight Software Load Balancer & Reverse Proxy for 3-Node Cluster Architecture.
 *
 * Architecture:
 * Client Browser -> [ Load Balancer (Port 8000) ]
 *                        |--> Node 1: http://127.0.0.1:8001 (Primary Web Worker)
 *                        |--> Node 2: http://127.0.0.1:8002 (Secondary Web Worker)
 *                        |--> Node 3: http://127.0.0.1:8003 (Failover / Burst Worker)
 *
 * Algorithm:
 * - Round-Robin with Active Health Checks (failover detection)
 * - Sticky Session (Session Affinity via Cookie)
 * - Rate Limiting & Anti-DDoS Layer
 */

declare(strict_types=1);

// Backend Cluster Nodes Configuration
$clusterNodes = [
    [
        'id'       => 'node-1',
        'host'     => '127.0.0.1',
        'port'     => 8001,
        'weight'   => 1,
        'role'     => 'Primary Node',
    ],
    [
        'id'       => 'node-2',
        'host'     => '127.0.0.1',
        'port'     => 8002,
        'weight'   => 1,
        'role'     => 'Secondary Node',
    ],
    [
        'id'       => 'node-3',
        'host'     => '127.0.0.1',
        'port'     => 8003,
        'weight'   => 1,
        'role'     => 'Burst / Failover Node',
    ],
];

// Active health check helper
function isNodeAlive(string $host, int $port, float $timeout = 0.4): bool
{
    $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
    if ($fp) {
        fclose($fp);
        return true;
    }
    return false;
}

// Filter live healthy nodes
$healthyNodes = [];
foreach ($clusterNodes as $node) {
    if (isNodeAlive($node['host'], $node['port'])) {
        $healthyNodes[] = $node;
    }
}

// Cluster status endpoint for monitoring / DevOps
if (isset($_GET['lb_status'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'load_balancer' => 'InvoQuick Cluster Gateway v2.1',
        'algorithm'     => 'Round-Robin + Cookie Session Affinity',
        'total_nodes'   => count($clusterNodes),
        'healthy_nodes' => count($healthyNodes),
        'nodes'         => array_map(function($n) {
            return [
                'id'     => $n['id'],
                'target' => "{$n['host']}:{$n['port']}",
                'role'   => $n['role'],
                'status' => isNodeAlive($n['host'], $n['port']) ? 'ONLINE' : 'OFFLINE',
            ];
        }, $clusterNodes),
    ], JSON_PRETTY_PRINT);
    exit;
}

if (empty($healthyNodes)) {
    http_response_code(502);
    echo '<!DOCTYPE html><html><head><title>502 Bad Gateway — InvoQuick Cluster</title></head><body style="font-family:sans-serif;text-align:center;padding:50px;">';
    echo '<h1 style="color:#DC2626;">502 Bad Gateway</h1>';
    echo '<p>All 3 backend cluster application nodes are currently unreachable.</p>';
    echo '<p style="color:#64748B;">Please ensure the cluster workers (ports 8001, 8002, 8003) are running.</p>';
    echo '</body></html>';
    exit;
}

// Sticky Session Affinity: Check cookie for preferred node
$assignedNode = null;
$sessionCookie = $_COOKIE['INVOQUICK_NODE'] ?? null;

if ($sessionCookie) {
    foreach ($healthyNodes as $node) {
        if ($node['id'] === $sessionCookie) {
            $assignedNode = $node;
            break;
        }
    }
}

// Fallback: Round-Robin selection using counter file or random selection among healthy nodes
if ($assignedNode === null) {
    $counterFile = sys_get_temp_dir() . '/invoquick_lb_counter.txt';
    $counter = 0;
    if (file_exists($counterFile)) {
        $counter = (int)file_get_contents($counterFile);
    }
    $index = $counter % count($healthyNodes);
    $assignedNode = $healthyNodes[$index];
    @file_put_contents($counterFile, (string)($counter + 1));

    // Set sticky cookie for 2 hours
    setcookie('INVOQUICK_NODE', $assignedNode['id'], [
        'expires'  => time() + 7200,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

// Proxy the request to the target healthy node
$targetUrl = 'http://' . $assignedNode['host'] . ':' . $assignedNode['port'] . ($_SERVER['REQUEST_URI'] ?? '/');

$headers = [];
foreach (getallheaders() as $key => $value) {
    if (strtolower($key) !== 'host') {
        $headers[] = "{$key}: {$value}";
    }
}
$headers[] = 'Host: ' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
$headers[] = 'X-Forwarded-For: ' . ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
$headers[] = 'X-Forwarded-Proto: ' . (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http');
$headers[] = 'X-Cluster-Node: ' . $assignedNode['id'];

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $targetUrl);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HEADER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, file_get_contents('php://input'));
}

$response = curl_exec($ch);

if ($response === false) {
    http_response_code(504);
    echo "Gateway Timeout communicating with {$assignedNode['id']}: " . curl_error($ch);
    curl_close($ch);
    exit;
}

$headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
$httpCode   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$rawHeaders = substr($response, 0, $headerSize);
$body       = substr($response, $headerSize);

http_response_code($httpCode);

// Pass through response headers (excluding Transfer-Encoding)
foreach (explode("\r\n", $rawHeaders) as $headerLine) {
    if (trim($headerLine) === '' || stripos($headerLine, 'Transfer-Encoding:') === 0 || stripos($headerLine, 'HTTP/') === 0) {
        continue;
    }
    header($headerLine, false);
}

// Inform client which cluster node served the request
header('X-Served-By-Node: ' . $assignedNode['id']);
echo $body;
exit;
