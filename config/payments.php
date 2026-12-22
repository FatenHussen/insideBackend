<?php

use Modules\Payments\Infrastructure\Gateways\UnavailablePaymentGateway;

/**
 * D2 online payment (FR-PAY-01..04). Prices are in USD and collected in the
 * gateway currency at the administration's exchange rate (BR-31).
 *
 * No gateway protocol is implemented yet: Sham Cash and Paymera have supplied
 * no official API document or sandbox (GAP-012), so every method uses the
 * `unavailable` driver, which refuses checkout with 503 instead of pretending
 * to collect money. A real driver is added under `drivers` and selected per
 * method once the provider's document and credentials exist.
 */
return [
    /** Currency the gateways settle in. */
    'gateway_currency' => 'SYP',

    /** A checkout not confirmed within this many minutes is expired (UC-20 ر2). */
    'checkout_expiry_minutes' => (int) env('PAYMENT_CHECKOUT_EXPIRY_MINUTES', 30),

    /** Where the gateway sends the payer back after paying (app deep link or web page). */
    'return_url' => env('PAYMENT_RETURN_URL'),

    'methods' => [
        // FR-PAY-01: the primary method.
        'sham_cash' => [
            'enabled' => (bool) env('PAYMENT_SHAM_CASH_ENABLED', true),
            'driver' => env('PAYMENT_SHAM_CASH_DRIVER', 'unavailable'),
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
        'unavailable' => UnavailablePaymentGateway::class,
    ],
];
