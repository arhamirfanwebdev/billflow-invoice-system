<?php
/**
 * InvoQuick — includes/db.php
 * Enterprise Dual-Pool Database Manager (Master/Replica Read-Write Splitting).
 *
 * Architecture:
 * - Master Node: Receives all INSERT, UPDATE, DELETE, and transactional queries (ACID guarantees).
 * - Replica Pool: Round-Robin distributes heavy SELECT read queries across slave database nodes.
 * - Automatic Failover: If a replica node fails, queries seamlessly fall back to Master.
 */

declare(strict_types=1);

class InvoQuickDB
{
    private static ?PDO $master = null;
    private static array $replicas = [];
    private static int $replicaIndex = 0;

    /**
     * Get Master Database Connection (for Writes and Transactions).
     */
    public static function getMaster(): PDO
    {
        if (self::$master !== null) {
            return self::$master;
        }

        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );

        try {
            self::$master = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            ]);
            return self::$master;
        } catch (PDOException $e) {
            self::renderErrorPage($e);
            exit;
        }
    }

    /**
     * Get Read-Replica Database Connection (or Master if replication is disabled/unavailable).
     */
    public static function getReplica(): PDO
    {
        if (!defined('DB_REPLICATION_ENABLED') || !DB_REPLICATION_ENABLED || empty(DB_REPLICAS)) {
            return self::getMaster();
        }

        $replicasConfig = DB_REPLICAS;
        $totalReplicas = count($replicasConfig);

        // Round-robin selection
        $selectedIndex = self::$replicaIndex % $totalReplicas;
        self::$replicaIndex++;

        if (isset(self::$replicas[$selectedIndex])) {
            return self::$replicas[$selectedIndex];
        }

        $rep = $replicasConfig[$selectedIndex];
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $rep['host'], $rep['name'], DB_CHARSET);

        try {
            $pdo = new PDO($dsn, $rep['user'], $rep['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_TIMEOUT            => 2,
            ]);
            self::$replicas[$selectedIndex] = $pdo;
            return $pdo;
        } catch (\Throwable $e) {
            // Failover to Master seamlessly if slave replica is down
            return self::getMaster();
        }
    }

    private static function renderErrorPage(PDOException $e): void
    {
        http_response_code(500);
        echo '<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><title>Database Error — InvoQuick</title>
<style>
  body{font-family:sans-serif;background:#F8FAFC;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
  .card{background:#fff;border-radius:16px;padding:2.5rem;max-width:480px;text-align:center;box-shadow:0 4px 24px rgba(0,0,0,.08)}
  h1{font-size:1.4rem;color:#0F172A;margin-bottom:.5rem}
  p{color:#64748B;font-size:.9rem}
</style>
</head><body><div class="card">
<h1>Database Connection Offline</h1>
<p>InvoQuick could not establish a connection to the primary database master cluster.</p>
</div></body></html>';
    }
}

/**
 * Global legacy shorthand: maintains 100% backward compatibility with all codebase calls.
 */
function getDB(): PDO
{
    return InvoQuickDB::getMaster();
}

/**
 * Get Read Replica connection for high-volume read queries.
 */
function getReadDB(): PDO
{
    return InvoQuickDB::getReplica();
}
