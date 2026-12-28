<?php

use Modules\Payments\Infrastructure\Gateways\ManualTransferGateway;
use Modules\Payments\Infrastructure\Gateways\UnavailablePaymentGateway;

/**
 * D2 online payment (FR-PAY-01..04). Prices are in USD and collected in the
 * gateway currency at the administration's exchange rate (BR-31).
 *
 * Sham Cash is collected by manual transfer: the administration uploads its
 * Sham Cash QR code in the dashboard, the payer scans it, pays in the Sham
 * Cash app and uploads the receipt, and staff confirm the payment. No provider
 * API is needed. Paymera has no driver yet (no official document or sandbox,
 * GAP-012) and stays disabled. A provider API driver can still be added under
 * `drivers` and selected per method later.
 */
return [
    /** Currency the gateways settle in. */
    'gateway_currency' => 'SYP',

    /** A gateway checkout not confirmed within this many minutes is expired (UC-20 ر2). */
    'checkout_expiry_minutes' => (int) env('PAYMENT_CHECKOUT_EXPIRY_MINUTES', 30),

    /** Where the gateway sends the payer back after paying (app deep link or web page). */
    'return_url' => env('PAYMENT_RETURN_URL'),

    'manual_transfer' => [
        /** Time the payer has to upload the transfer receipt after opening the checkout; a receipt under review never expires. */
        'proof_window_minutes' => (int) env('PAYMENT_MANUAL_PROOF_WINDOW_MINUTES', 1440),
    ],

    'methods' => [
        // FR-PAY-01: the primary method, by QR code and receipt review.
        'sham_cash' => [
            'enabled' => (bool) env('PAYMENT_SHAM_CASH_ENABLED', true),
            'driver' => env('PAYMENT_SHAM_CASH_DRIVER', 'manual_transfer'),
            'name_ar' => 'شام كاش',
            'name_en' => 'Sham Cash',
        ],
        // FR-PAY-02: an additional method, enabled only once Paymera confirms in-app payment.
        'paymera' => [
            'enabled' => (bool) env('PAYMENT_PAYMERA_ENABLED', false),
            'driver' => env('PAYMENT_PAYMERA_DRIVER', 'unavailable'),
            'name_ar' => 'Paymera',
            'name_en' => 'Paymera',
        ],
    ],

    /** Driver name => class implementing Modules\Payments\Domain\Contracts\PaymentGateway. */
    'drivers' => [
        'manual_transfer' => ManualTransferGateway::class,
        'unavailable' => UnavailablePaymentGateway::class,
    ],
];
