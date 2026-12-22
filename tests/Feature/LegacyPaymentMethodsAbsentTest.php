<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * FR-PAY-05 (D1): the new system carries no interface or logic for the old
 * payment methods: Syriatel Cash, MTN Cash and Fatora. Electronic payment is
 * limited to the D2 gateways (FR-PAY-01/02), so neither a route nor a
 * configured payment method may name a legacy one.
 *
 * Syriatel and MTN also appear legitimately as SMS operators for sign-in codes;
 * this check therefore looks only at payment routes and payment methods.
 */
#[Group('foundation')]
class LegacyPaymentMethodsAbsentTest extends TestCase
{
    private const LEGACY = '~syriatel[-_. ]?cash|mtn[-_. ]?cash|fatora|fatoora~i';

    public function test_no_route_exposes_a_legacy_payment_method(): void
    {
        $offending = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $signature = $route->uri().' '.$route->getName().' '.$route->getActionName();
            if (preg_match(self::LEGACY, $signature) === 1) {
                $offending[] = $route->uri();
            }
        }

        $this->assertSame([], $offending);
    }

    public function test_no_configured_payment_method_is_a_legacy_one(): void
    {
        /** @var array<string, mixed> $methods */
        $methods = config('payments.methods', []);

        foreach (array_keys($methods) as $method) {
            $this->assertDoesNotMatchRegularExpression(self::LEGACY, (string) $method);
        }
        $this->assertArrayNotHasKey('syriatel_cash', $methods);
        $this->assertArrayNotHasKey('mtn_cash', $methods);
        $this->assertArrayNotHasKey('fatora', $methods);
    }
}
