<?php

namespace Modules\Investments\Http\Requests;

/**
 * BR-26 / FR-INV-05 AC-3: investments are for display and registering
 * interest only. Any payment, wallet or collection field is refused outright
 * rather than silently ignored, so no client can believe money was taken.
 */
trait ProhibitsPaymentFields
{
    /** @return array<string, array<int, string>> */
    protected function paymentFieldRules(): array
    {
        $fields = [
            'payment', 'payment_reference', 'payment_link', 'payment_url', 'payment_instructions', 'paid_amount', 'amount_paid',
            'card_number', 'wallet', 'wallet_id', 'wallet_address', 'transaction_id', 'iban', 'bank_account', 'collection_account',
        ];

        return array_fill_keys($fields, ['prohibited']);
    }
}
