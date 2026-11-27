<?php
/**
 * InvoQuick — includes/totp.php
 * Pure PHP RFC 6238 TOTP (Time-Based One-Time Password) & Base32 Engine.
 *
 * Compatible with Google Authenticator, Microsoft Authenticator,
 * 1Password, Authy, Apple Keychain, and Bitwarden.
 * Zero external libraries or Composer dependencies required.
 */

declare(strict_types=1);

class InvoQuickTOTP
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * Generate a cryptographically secure Base32 secret key (160 bits / 32 characters).
     */
    public static function generateSecret(int $length = 32): string
    {
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[random_int(0, 31)];
        }
        return $secret;
    }

    /**
     * Calculate 6-digit TOTP code for a secret at a given timestamp.
     */
    public static function getCode(string $secret, ?int $timestamp = null, int $period = 30): string
    {
        if ($timestamp === null) {
            $timestamp = time();
        }

        $timeCounter = (int)floor($timestamp / $period);
        $binaryCounter = pack('J', $timeCounter); // 64-bit big-endian integer

        $binarySecret = self::base32Decode($secret);
        $hash = hash_hmac('sha1', $binaryCounter, $binarySecret, true);

        // Dynamic truncation (RFC 4226)
        $offset = ord(substr($hash, -1)) & 0x0F;
        $truncated = substr($hash, $offset, 4);
        $value = unpack('N', $truncated)[1] & 0x7FFFFFFF;

        $code = (string)($value % 1000000);
        return str_pad($code, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Verify a 6-digit TOTP code against a secret with window drift tolerance (±1 step = 30 seconds).
     */
    public static function verifyCode(string $secret, string $userInput, int $window = 1): bool
    {
        $cleanInput = preg_replace('/\s+/', '', trim($userInput));
        if (strlen($cleanInput) !== 6 || !ctype_digit($cleanInput)) {
            return false;
        }

        $currentTime = time();
        // Check window: -1 (30s ago), 0 (current), +1 (30s future) to account for clock skew
        for ($i = -$window; $i <= $window; $i++) {
            $calcTime = $currentTime + ($i * 30);
            $validCode = self::getCode($secret, $calcTime);
            if (hash_equals($validCode, $cleanInput)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate standard otpauth:// provisioning URI for QR code generation.
     */
    public static function getProvisioningUri(string $companyOrAppName, string $userEmail, string $secret): string
    {
        $label  = rawurlencode($companyOrAppName) . ':' . rawurlencode($userEmail);
        $issuer = rawurlencode($companyOrAppName);
        return "otpauth://totp/{$label}?secret={$secret}&issuer={$issuer}&algorithm=SHA1&digits=6&period=30";
    }

    /**
     * Generate 8 single-use emergency recovery codes (e.g. 5432-8765).
     */
    public static function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $part1 = str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
            $part2 = str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
            $codes[] = "{$part1}-{$part2}";
        }
        return $codes;
    }

    /**
     * Base32 decoder implementation.
     */
    private static function base32Decode(string $b32): string
    {
        $b32 = strtoupper(preg_replace('/[^A-Z2-7]/', '', $b32));
        $buffer = 0;
        $bufferBits = 0;
        $output = '';

        for ($i = 0; $i < strlen($b32); $i++) {
            $val = strpos(self::BASE32_ALPHABET, $b32[$i]);
            if ($val === false) continue;

            $buffer = ($buffer << 5) | $val;
            $bufferBits += 5;

            if ($bufferBits >= 8) {
                $bufferBits -= 8;
                $output .= chr(($buffer >> $bufferBits) & 0xFF);
            }
        }

        return $output;
    }
}
