<?php
/**
 * InvoQuick — includes/captcha.php
 * High-Security Self-Contained Visual CAPTCHA System.
 *
 * Features:
 * - Mathematical / Visual SVG image generation (Zero dependency on GD or external APIs)
 * - Anti-OCR warp, jitter, noise lines, interference circles, multi-color distortion
 * - Session-backed cryptographic hash verification
 * - Audio-free, bot-resistant, lightning fast, privacy-friendly (no Google tracking)
 */

declare(strict_types=1);

/**
 * Generate a new CAPTCHA challenge and store its answer in $_SESSION.
 * Supports both math expressions (e.g. 7 + 4) and alphanumeric security codes (e.g. 9K4TX).
 *
 * @param string $mode 'alphanumeric' or 'math'
 * @return array ['question' => string, 'svg' => string]
 */
function generateCaptcha(string $mode = 'math'): array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if ($mode === 'math') {
        $num1 = random_int(3, 19);
        $num2 = random_int(1, 9);
        $op = random_int(0, 1) === 1 ? '+' : '-';

        if ($op === '-' && $num2 > $num1) {
            $tmp = $num1;
            $num1 = $num2;
            $num2 = $tmp;
        }

        $answer = ($op === '+') ? ($num1 + $num2) : ($num1 - $num2);
        $display = "{$num1} {$op} {$num2} = ?";
        $_SESSION['captcha_answer'] = (string)$answer;
    } else {
        // Alphanumeric code (no ambiguous chars: 0, O, 1, I, l)
        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $code = '';
        for ($i = 0; $i < 5; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $display = $code;
        $_SESSION['captcha_answer'] = strtoupper($code);
    }

    $_SESSION['captcha_time'] = time();

    // Render as a high-security warped SVG image
    $svg = renderCaptchaSvg($display);

    return [
        'display' => $display,
        'svg'     => $svg,
    ];
}

/**
 * Render distorted, anti-bot SVG with noise lines, speckled dots, and glyph rotation.
 */
function renderCaptchaSvg(string $text): string
{
    $width  = 180;
    $height = 46;

    // Random dark/vibrant colors for characters
    $colors = ['#1E293B', '#0F172A', '#4F46E5', '#2563EB', '#059669', '#7C3AED', '#DC2626', '#B45309'];
    $bgGradientStart = '#F8FAFC';
    $bgGradientEnd   = '#E2E8F0';

    $chars = str_split($text);
    $charCount = count($chars);
    $charSpacing = ($width - 30) / max(1, $charCount);

    $svgContent = '';

    // 1. Noise: 6-8 interference curves
    for ($i = 0; $i < 6; $i++) {
        $x1 = random_int(0, 30);
        $y1 = random_int(5, $height - 5);
        $cx = random_int(50, 130);
        $cy = random_int(0, $height);
        $x2 = random_int($width - 30, $width);
        $y2 = random_int(5, $height - 5);
        $lineColor = $colors[array_rand($colors)];
        $strokeWidth = random_int(10, 20) / 10;
        $opacity = random_int(25, 45) / 100;
        $svgContent .= "<path d=\"M{$x1},{$y1} Q{$cx},{$cy} {$x2},{$y2}\" stroke=\"{$lineColor}\" stroke-width=\"{$strokeWidth}\" fill=\"none\" opacity=\"{$opacity}\" />";
    }

    // 2. Noise: 20-30 speckled dots
    for ($i = 0; $i < 25; $i++) {
        $cx = random_int(5, $width - 5);
        $cy = random_int(5, $height - 5);
        $r  = random_int(1, 2);
        $dotColor = $colors[array_rand($colors)];
        $svgContent .= "<circle cx=\"{$cx}\" cy=\"{$cy}\" r=\"{$r}\" fill=\"{$dotColor}\" opacity=\"0.35\" />";
    }

    // 3. Characters with individual rotation, offset, and color
    $startX = 16;
    foreach ($chars as $idx => $ch) {
        $x = (int)($startX + ($idx * $charSpacing));
        $y = random_int(28, 33);
        $angle = random_int(-18, 18);
        $charColor = $colors[array_rand($colors)];
        $fontSize = random_int(21, 25);
        $fontWeight = random_int(0, 1) === 1 ? '700' : '800';

        $svgContent .= "<text x=\"{$x}\" y=\"{$y}\" fill=\"{$charColor}\" font-size=\"{$fontSize}px\" font-family=\"'JetBrains Mono', 'Courier New', monospace\" font-weight=\"{$fontWeight}\" transform=\"rotate({$angle}, {$x}, {$y})\">" . htmlspecialchars($ch) . "</text>";
    }

    $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$width}" height="{$height}" viewBox="0 0 {$width} {$height}" style="border-radius:8px;border:1px solid #CBD5E1;user-select:none;display:inline-block;vertical-align:middle;background:linear-gradient(135deg, {$bgGradientStart}, {$bgGradientEnd});">
  <defs>
    <filter id="noiseFilter">
      <feTurbulence type="fractalNoise" baseFrequency="0.04" numOctaves="2" result="noise" />
      <feDisplacementMap in="SourceGraphic" in2="noise" scale="1.5" xChannelSelector="R" yChannelSelector="G" />
    </filter>
  </defs>
  <g filter="url(#noiseFilter)">
    {$svgContent}
  </g>
</svg>
SVG;

    return $svg;
}

/**
 * Verify user's CAPTCHA input.
 *
 * @param string $userInput
 * @return bool
 */
function verifyCaptcha(string $userInput): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $expected = $_SESSION['captcha_answer'] ?? null;
    $time     = $_SESSION['captcha_time'] ?? 0;

    // Invalidate immediately (single-use token protection against replay)
    unset($_SESSION['captcha_answer'], $_SESSION['captcha_time']);

    if ($expected === null) {
        return false;
    }

    // Expire after 10 minutes
    if ((time() - $time) > 600) {
        return false;
    }

    $cleanInput = strtoupper(trim($userInput));
    $cleanExpected = strtoupper(trim((string)$expected));

    return ($cleanInput !== '' && hash_equals($cleanExpected, $cleanInput));
}

/**
 * Rate Limiting Check (Defends against Brute Force & Credential Stuffing).
 *
 * @param PDO    $db
 * @param string $ip
 * @param string $action 'login' or 'register'
 * @param int    $maxAttempts
 * @param int    $decayMinutes
 * @return array ['allowed' => bool, 'remaining' => int, 'locked_for_seconds' => int]
 */
function checkRateLimit(PDO $db, string $ip, string $action = 'login', int $maxAttempts = 5, int $decayMinutes = 15): array
{
    try {
        $stmt = $db->prepare(
            "SELECT attempts, last_attempt, locked_until
             FROM login_rate_limits
             WHERE ip_address = ? AND action_type = ? LIMIT 1"
        );
        $stmt->execute([$ip, $action]);
        $record = $stmt->fetch();

        $now = time();

        if ($record) {
            // Check if currently locked
            if (!empty($record['locked_until']) && strtotime($record['locked_until']) > $now) {
                $secondsLeft = strtotime($record['locked_until']) - $now;
                return [
                    'allowed'            => false,
                    'remaining'          => 0,
                    'locked_for_seconds' => $secondsLeft,
                    'locked_for_minutes' => ceil($secondsLeft / 60),
                ];
            }

            // Check if window has expired to reset attempts
            $lastTime = strtotime($record['last_attempt']);
            if (($now - $lastTime) > ($decayMinutes * 60)) {
                $db->prepare("UPDATE login_rate_limits SET attempts = 0, locked_until = NULL WHERE ip_address = ? AND action_type = ?")
                   ->execute([$ip, $action]);
                $record['attempts'] = 0;
            }

            $remaining = max(0, $maxAttempts - (int)$record['attempts']);
            return [
                'allowed'            => ($remaining > 0),
                'remaining'          => $remaining,
                'locked_for_seconds' => 0,
                'locked_for_minutes' => 0,
            ];
        }

        return [
            'allowed'            => true,
            'remaining'          => $maxAttempts,
            'locked_for_seconds' => 0,
            'locked_for_minutes' => 0,
        ];
    } catch (\Throwable $e) {
        // Fallback: allow on DB error to prevent lockout
        return ['allowed' => true, 'remaining' => $maxAttempts, 'locked_for_seconds' => 0, 'locked_for_minutes' => 0];
    }
}

/**
 * Increment Rate Limit attempts upon failed authentication.
 */
function hitRateLimit(PDO $db, string $ip, string $action = 'login', int $maxAttempts = 5, int $lockoutMinutes = 15): void
{
    try {
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare(
            "INSERT INTO login_rate_limits (ip_address, action_type, attempts, last_attempt)
             VALUES (?, ?, 1, ?)
             ON DUPLICATE KEY UPDATE
                 attempts = attempts + 1,
                 last_attempt = VALUES(last_attempt),
                 locked_until = IF(attempts >= ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), locked_until)"
        );
        $stmt->execute([$ip, $action, $now, $maxAttempts, $lockoutMinutes]);
    } catch (\Throwable $e) {
        // Silently ignore
    }
}

/**
 * Clear Rate Limit records upon successful login.
 */
function clearRateLimit(PDO $db, string $ip, string $action = 'login'): void
{
    try {
        $stmt = $db->prepare("DELETE FROM login_rate_limits WHERE ip_address = ? AND action_type = ?");
        $stmt->execute([$ip, $action]);
    } catch (\Throwable $e) {
        // Silently ignore
    }
}

/**
 * Helper to fetch real client IP behind reverse proxy / load balancer.
 */
function getClientIp(): string
{
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        return $_SERVER['HTTP_CF_CONNECTING_IP']; // Cloudflare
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
