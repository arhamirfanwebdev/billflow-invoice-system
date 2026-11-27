<?php
/**
 * InvoQuick — captcha_gen.php
 * Dynamic CAPTCHA AJAX refresh endpoint.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/captcha.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$mode = isset($_GET['mode']) && $_GET['mode'] === 'alphanumeric' ? 'alphanumeric' : 'math';
$captcha = generateCaptcha($mode);

echo json_encode([
    'success' => true,
    'svg'     => $captcha['svg'],
]);
exit;
