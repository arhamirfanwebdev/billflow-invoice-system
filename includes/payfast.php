<?php
/**
 * InvoQuick — includes/payfast.php
 * PayFast (APG) Payment Gateway Integration for Pakistan.
 * Supports: Visa/MasterCard, PayPak, UnionPay, Bank Direct Debit, JazzCash & Easypaisa.
 */

declare(strict_types=1);

/**
 * Check if PayFast is configured for user or system
 */
function isPayfastConfigured(array $userSettings = []): bool
{
    $merchantId = $userSettings['payfast_merchant_id'] ?? (defined('PAYFAST_MERCHANT_ID') ? PAYFAST_MERCHANT_ID : '');
    $securedKey = $userSettings['payfast_secured_key'] ?? (defined('PAYFAST_SECURED_KEY') ? PAYFAST_SECURED_KEY : '');

    return !empty($merchantId) && !empty($securedKey) && $merchantId !== 'YOUR_PAYFAST_MERCHANT_ID';
}

/**
 * Generate PayFast Checkout Data
 */
function payfastGetCheckoutData(array $invoice, array $client, array $userSettings): array
{
    $merchantId = !empty($userSettings['payfast_merchant_id']) ? $userSettings['payfast_merchant_id'] : (defined('PAYFAST_MERCHANT_ID') ? PAYFAST_MERCHANT_ID : '');
    $securedKey = !empty($userSettings['payfast_secured_key']) ? $userSettings['payfast_secured_key'] : (defined('PAYFAST_SECURED_KEY') ? PAYFAST_SECURED_KEY : '');

    $txId       = 'INV-' . $invoice['id'] . '-' . time();
    $amount     = number_format((float)$invoice['total'], 2, '.', '');
    $currency   = $invoice['currency'];

    $returnUrl  = APP_URL . '/payfast_return.php?token=' . urlencode($invoice['public_token']);

    return [
        'MERCHANT_ID'   => $merchantId,
        'MERCHANT_NAME' => $userSettings['company_name'] ?: APP_NAME,
        'TOKEN'         => $securedKey,
        'PROCCODE'      => '00',
        'TRANSACTION_ID'=> $txId,
        'AMOUNT'        => $amount,
        'CURRENCY_CODE' => strtoupper($currency) === 'PKR' ? 'PKR' : 'USD',
        'SUCCESS_URL'   => $returnUrl . '&status=success',
        'FAILURE_URL'   => $returnUrl . '&status=failed',
        'CHECKOUT_URL'  => $returnUrl,
        'CUSTOMER_NAME' => $client['name'] ?? 'Customer',
        'CUSTOMER_EMAIL'=> $client['email'] ?? '',
        'CUSTOMER_MOBILE'=> $client['phone'] ?? '',
        'ORDER_DATE'    => date('Y-m-d H:i:s'),
    ];
}
