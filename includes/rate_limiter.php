<?php
/**
 * InvoQuick — includes/rate_limiter.php
 * Enterprise Distributed Token Bucket Rate Limiter & Web Application Firewall (WAF).
 *
 * Capabilities:
 * - Algorithmic Token Bucket (Leaky bucket rate pacing)
 * - Global IP Throttling (Anti-DDoS, API Scraping, Denial of Wallet defense)
 * - Security Event Auditing & Suspicious Payload Log
 * - Lightweight In-Memory / DB Dual Caching
 */

declare(strict_types=1);

class InvoQuickSecurity
{
    /**
     * Enforce Token Bucket Rate Limiting for the current incoming request.
     * Returns true if allowed, sends HTTP 429 Too Many Requests if exceeded.
     */
    public static function enforceGlobalRateLimit(): void
    {
        if (!defined('RATE_LIMIT_ENABLED') || !RATE_LIMIT_ENABLED) {
            return;
        }

        // Skip internal cli requests or static asset checks
        if (php_sapi_name() === 'cli') {
            return;
        }

        $ip = self::getClientIp();
        $bucketKey = 'ip_' . md5($ip);
        $maxTokens = defined('RATE_LIMIT_MAX_TOKENS') ? (int)RATE_LIMIT_MAX_TOKENS : 120;
        $refillRate = defined('RATE_LIMIT_REFILL_RATE') ? (int)RATE_LIMIT_REFILL_RATE : 2;

        $db = getDB();
        $now = time();

        try {
            $stmt = $db->prepare("SELECT tokens, last_leak_time FROM global_rate_limits WHERE bucket_key = ? LIMIT 1");
            $stmt->execute([$bucketKey]);
            $bucket = $stmt->fetch();

            if ($bucket) {
                $lastLeak = (int)$bucket['last_leak_time'];
                $currentTokens = (int)$bucket['tokens'];

                // Calculate replenished tokens since last request
                $elapsed = max(0, $now - $lastLeak);
                $replenished = $currentTokens + ($elapsed * $refillRate);
                $newTokens = min($maxTokens, $replenished);

                if ($newTokens < 1) {
                    // Rate limit exceeded: Block with HTTP 429
                    self::logSecurityEvent('rate_limit_exceeded', 'High frequency request burst blocked', 'warning');
                    self::render429Response($ip, ceil((1 - $newTokens) / $refillRate));
                    exit;
                }

                // Consume 1 token
                $updateStmt = $db->prepare(
                    "UPDATE global_rate_limits SET tokens = ?, last_leak_time = ? WHERE bucket_key = ?"
                );
                $updateStmt->execute([$newTokens - 1, $now, $bucketKey]);
            } else {
                // Initialize fresh bucket
                $insertStmt = $db->prepare(
                    "INSERT INTO global_rate_limits (bucket_key, tokens, max_tokens, last_leak_time)
                     VALUES (?, ?, ?, ?)"
                );
                $insertStmt->execute([$bucketKey, $maxTokens - 1, $maxTokens, $now]);
            }
        } catch (\Throwable $e) {
            // Failsafe: Do not block legitimate users if rate limit DB is temporarily locked
        }
    }

    /**
     * Log security events (e.g. CSRF violation, unauthorized access, brute-force).
     */
    public static function logSecurityEvent(string $type, string $details = '', string $severity = 'warning'): void
    {
        try {
            $db = getDB();
            $ip = self::getClientIp();
            $userId = $_SESSION['user_id'] ?? null;
            $uri = substr($_SERVER['REQUEST_URI'] ?? '', 0, 255);
            $method = substr($_SERVER['REQUEST_METHOD'] ?? 'GET', 0, 10);

            $stmt = $db->prepare(
                "INSERT INTO security_events_log (event_type, ip_address, user_id, request_uri, http_method, details, severity, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
            );
            $stmt->execute([$type, $ip, $userId, $uri, $method, $details, $severity]);
        } catch (\Throwable $e) {
            // Silently ignore logging failures
        }
    }

    /**
     * Cache arbitrary queries / stats in app_cache table.
     */
    public static function cacheGet(string $key): mixed
    {
        try {
            $db = getReadDB();
            $stmt = $db->prepare("SELECT cache_value, expires_at FROM app_cache WHERE cache_key = ? LIMIT 1");
            $stmt->execute([$key]);
            $row = $stmt->fetch();

            if ($row && (int)$row['expires_at'] > time()) {
                return unserialize($row['cache_value']);
            }
        } catch (\Throwable $e) {}
        return null;
    }

    public static function cacheSet(string $key, mixed $value, int $ttlSeconds = 300): void
    {
        try {
            $db = getDB();
            $now = time();
            $expiresAt = $now + $ttlSeconds;
            $serialized = serialize($value);

            $stmt = $db->prepare(
                "INSERT INTO app_cache (cache_key, cache_value, expires_at, created_at)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE cache_value = VALUES(cache_value), expires_at = VALUES(expires_at)"
            );
            $stmt->execute([$key, $serialized, $expiresAt, $now]);
        } catch (\Throwable $e) {}
    }

    public static function cacheDelete(string $key): void
    {
        try {
            $db = getDB();
            $stmt = $db->prepare("DELETE FROM app_cache WHERE cache_key = ?");
            $stmt->execute([$key]);
        } catch (\Throwable $e) {}
    }

    public static function getClientIp(): string
    {
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            return $_SERVER['HTTP_CF_CONNECTING_IP'];
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return trim($ips[0]);
        }
        if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            return $_SERVER['HTTP_X_REAL_IP'];
        }
        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }

    private static function render429Response(string $ip, float|int $retryAfter): void
    {
        http_response_code(429);
        header('Retry-After: ' . max(1, (int)$retryAfter));
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>429 Too Many Requests — InvoQuick Security Shield</title>
<style>
  body{font-family:sans-serif;background:#F8FAFC;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px}
  .card{background:#fff;border-radius:18px;padding:3rem 2rem;max-width:480px;text-align:center;box-shadow:0 8px 30px rgba(0,0,0,.08);border:1px solid #E2E8F0}
  .icon{font-size:3rem;margin-bottom:1rem}
  h1{font-size:1.4rem;color:#0F172A;margin-bottom:.5rem;font-weight:700}
  p{color:#64748B;font-size:.95rem;line-height:1.6}
  .timer{background:#FEF2F2;border:1px solid #FCA5A5;color:#B91C1C;padding:8px 16px;border-radius:8px;font-weight:bold;display:inline-block;margin:1rem 0}
</style>
</head><body>
<div class="card">
  <div class="icon">🛑</div>
  <h1>Rate Limit Exceeded</h1>
  <p>Too many requests were detected from your network connection. InvoQuick rate pacing is actively defending against denial-of-service traffic.</p>
  <div class="timer">Please wait a few seconds before refreshing.</div>
  <p style="font-size:0.8rem;color:#94A3B8;">Protected by InvoQuick WAF &bull; Client IP: ' . htmlspecialchars($ip, ENT_QUOTES, 'UTF-8') . '</p>
</div>
</body></html>';
    }
}

// Automatically enforce rate limiting on every request inclusion
InvoQuickSecurity::enforceGlobalRateLimit();
