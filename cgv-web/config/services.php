<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services
    | actively integrated into the application.
    |
    */

    'payos' => [
        'client_id' => env('PAYOS_CLIENT_ID'),
        'api_key' => env('PAYOS_API_KEY'),
        'checksum_key' => env('PAYOS_CHECKSUM_KEY'),
        'payout_client_id' => env('PAYOS_PAYOUT_CLIENT_ID'),
        'payout_api_key' => env('PAYOS_PAYOUT_API_KEY'),
        'payout_checksum_key' => env('PAYOS_PAYOUT_CHECKSUM_KEY'),
        'auto_refund_late_payment' => filter_var(env('PAYOS_AUTO_REFUND_LATE_PAYMENT', false), FILTER_VALIDATE_BOOL),
        'base_url' => rtrim((string) env('PAYOS_BASE_URL', 'https://api-merchant.payos.vn'), '/'),
        'return_url' => env('PAYOS_RETURN_URL'),
        'cancel_url' => env('PAYOS_CANCEL_URL'),
        'ca_bundle' => env('PAYOS_CA_BUNDLE'),
        'connect_timeout' => (int) env('PAYOS_CONNECT_TIMEOUT', 8),
        'timeout' => (int) env('PAYOS_TIMEOUT', 25),
    ],

];
