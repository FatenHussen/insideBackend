<?php

namespace Modules\Payments\Tests\Feature;

use App\Shared\Payments\VerifiedPayment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Payments\Application\Services\PaymentCheckout;
use Modules\Payments\Application\Services\PaymentSettings;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Payments\Infrastructure\Persistence\Models\PaymentReceipt;
use Modules\Subscriptions\Tests\Feature\SubscriptionTestHelpers;
use Tests\TestCase;

/**
 * The payment screens as designed: the history filter chips and the yearly
 * total («الدفعات والإيصالات»), the payment line of a package payment («ترقية
 * إلى نخبة (7 أيام)», «اشتراك «احترافية» شهري»), the payment notifications
 * («تم الدفع · باقة نخبة فعّالة»), the daily promotion rates after the
 * settings migration, and the financial step of an account deletion.
 */
class PaymentScreensTest extends TestCase
{
    use PaymentTestHelpers;
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        $this->openPayments();
    }

    public function test_the_history_filters_by_several_statuses_and_sums_this_damascus_year_per_currency(): void
    {
        // 22:30 UTC on 31 December is already 01:30 on 1 January in Damascus (UTC+3).
        $this->travelTo(CarbonImmutable::parse('2026-12-31 22:30:00', 'UTC'));
        $payer = User::factory()->create();
        $someoneElse = User::factory()->create();

        $this->storedPayment($payer, Payment::STATUS_SUCCEEDED, '9.3300', 'USD', '2026-12-31 21:30:00');
        $this->storedPayment($payer, Payment::STATUS_SUCCEEDED, '59.0000', 'USD', '2026-12-31 22:00:00');
        $this->storedPayment($payer, Payment::STATUS_SUCCEEDED, '1000.0000', 'SYP', '2026-12-31 22:10:00');
        $this->storedPayment($payer, Payment::STATUS_SUCCEEDED, '100.0000', 'USD', '2026-12-31 20:59:59');
        $this->storedPayment($payer, Payment::STATUS_FAILED, '9.3300', 'USD');
        $this->storedPayment($payer, Payment::STATUS_EXPIRED, '9.3300', 'USD');
        $this->storedPayment($payer, Payment::STATUS_CANCELLED, '9.3300', 'USD');
        $this->storedPayment($someoneElse, Payment::STATUS_SUCCEEDED, '500.0000', 'USD', '2026-12-31 22:00:00');

        $summary = ['year' => 2027, 'paid' => [['amount' => '1000.00', 'currency' => 'SYP'], ['amount' => '68.33', 'currency' => 'USD']]];
        $this->actingAsCustomer($payer);
        $this->getJson('/api/v1/mobile/payments')->assertOk()
            ->assertJsonPath('data.pagination.total', 7)
            ->assertJsonPath('data.summary', $summary);
        $this->getJson('/api/v1/mobile/payments?status=succeeded')->assertOk()->assertJsonPath('data.pagination.total', 4);
        $this->getJson('/api/v1/mobile/payments?status=failed')->assertOk()->assertJsonPath('data.pagination.total', 1);
        $failedChip = $this->getJson('/api/v1/mobile/payments?status=failed,expired')->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.summary', $summary);
        $this->assertEqualsCanonicalizing(['failed', 'expired'], array_column($failedChip->json('data.items'), 'status'));
        $this->getJson('/api/v1/mobile/payments?status=failed,%20cancelled,failed')->assertOk()->assertJsonPath('data.pagination.total', 2);

        $this->getJson('/api/v1/mobile/payments?status=failed,refunded')->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')->assertJsonStructure(['error' => ['details' => ['status']]]);
        $this->getJson('/api/v1/mobile/payments?status=,')->assertUnprocessable();

        $newPayer = User::factory()->create();
        $this->actingAsCustomer($newPayer);
        $this->getJson('/api/v1/mobile/payments')->assertOk()->assertJsonPath('data.summary', ['year' => 2027, 'paid' => []]);
    }

    public function test_the_package_payment_line_follows_the_payment_screens(): void
    {
        $this->usdRate('10000');
        $this->signInAdmin();
        $basic = $this->publishVersionFor($this->createPackage('basic'), ['name_ar' => 'أساسية', 'name_en' => 'Basic', 'price_amount' => '30', 'duration_days' => 30]);
        $elite = $this->publishVersionFor($this->createPackage('elite'), ['name_ar' => 'نخبة', 'name_en' => 'Elite', 'price_amount' => '90', 'duration_days' => 30]);
        $yearly = $this->publishVersionFor($this->createPackage('yearly'), ['name_ar' => 'سنوية', 'name_en' => 'Yearly', 'price_amount' => '300', 'duration_days' => 365]);
        [$owner, $organization] = $this->verifiedOffice('CR 501');
        [$newOwner] = $this->verifiedOffice('CR 502');
        [$yearlyOwner] = $this->verifiedOffice('CR 503');
        $this->postJson('/api/v1/admin/subscriptions/manual-activation', [
            'organization_id' => $organization->id, 'package_version_id' => $basic, 'duration_days' => 30, 'reason' => 'Pilot office',
        ])->assertCreated();

        $this->actingAsCustomer($newOwner);
        $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $basic, 'method' => 'sham_cash'])->assertCreated()
            ->assertJsonPath('data.payment.description', ['ar' => 'اشتراك «أساسية» شهري', 'en' => 'Monthly "Basic" subscription'])
            ->assertJsonMissingPath('data.payment.subject.remaining_days');
        $this->actingAsCustomer($yearlyOwner);
        $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $yearly, 'method' => 'sham_cash'])->assertCreated()
            ->assertJsonPath('data.payment.description.ar', 'اشتراك «سنوية» سنوي');

        $this->actingAsCustomer($owner);
        $renewal = Payment::query()->findOrFail($this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $basic, 'method' => 'sham_cash'])
            ->assertCreated()
            ->assertJsonPath('data.payment.description', ['ar' => 'تجديد «أساسية» شهري', 'en' => 'Monthly "Basic" renewal'])
            ->json('data.payment.id'));
        $this->gatewayCallback($renewal, 'succeeded')->assertOk();
        $this->assertSame('تجدّدت باقة أساسية', $this->notificationFor($owner, $renewal)->data['headline_ar']);

        $this->actingAsCustomer($owner);
        $checkout = $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $elite, 'method' => 'sham_cash'])
            ->assertCreated()->assertJsonPath('data.payment.purpose', 'subscription_upgrade');
        $remainingDays = $checkout->json('data.payment.subject.remaining_days');
        $this->assertIsInt($remainingDays);
        $this->assertGreaterThan(0, $remainingDays);
        $line = 'ترقية إلى نخبة ('.PaymentCheckout::daysAr($remainingDays).')';
        $checkout->assertJsonPath('data.payment.description.ar', $line)
            ->assertJsonPath('data.payment.description.en', 'Upgrade to Elite ('.PaymentCheckout::daysEn($remainingDays).')');

        $upgrade = Payment::query()->findOrFail($checkout->json('data.payment.id'));
        $this->gatewayCallback($upgrade, 'succeeded')->assertOk();
        $receipt = PaymentReceipt::query()->where('payment_id', $upgrade->id)->sole();
        $this->assertSame($line, $receipt->item_ar);

        // «تم الدفع · باقة نخبة فعّالة» / «الإيصال RCP-… · 60.00 USD».
        $notification = $this->notificationFor($owner, $upgrade);
        $this->assertSame('تم الدفع · باقة نخبة فعّالة', $notification->title_ar);
        $this->assertSame('Payment received · Elite package active', $notification->title_en);
        $this->assertSame('الإيصال '.$receipt->number.' · '.bcadd((string) $upgrade->amount_usd, '0.005', 2).' USD', $notification->body_ar);
        $this->assertSame(bcadd((string) $upgrade->amount_usd, '0.005', 2), $notification->data['amount_usd']);
        $this->assertSame('باقة نخبة فعّالة', $notification->data['headline_ar']);
    }

    public function test_the_payment_line_writes_the_days_as_the_design_does(): void
    {
        $upgrade = VerifiedPayment::PURPOSE_SUBSCRIPTION_UPGRADE;
        $this->assertSame(['ترقية إلى نخبة (7 أيام)', 'Upgrade to Elite (7 days)'], PaymentCheckout::subscriptionLine($upgrade, 'نخبة', 'Elite', 30, 7));
        $this->assertSame('ترقية إلى نخبة (14 يوماً)', PaymentCheckout::subscriptionLine($upgrade, 'نخبة', 'Elite', 30, 14)[0]);
        $this->assertSame('ترقية إلى نخبة (يوم واحد)', PaymentCheckout::subscriptionLine($upgrade, 'نخبة', 'Elite', 30, 1)[0]);
        $this->assertSame(['اشتراك «احترافية» لمدة 45 يوماً', '45-day "Pro" subscription'],
            PaymentCheckout::subscriptionLine(VerifiedPayment::PURPOSE_SUBSCRIPTION_NEW, 'احترافية', 'Pro', 45, null));
    }

    public function test_a_failed_payment_is_announced_with_the_design_wording(): void
    {
        $this->usdRate();
        $this->signInAdmin();
        $versionId = $this->publishedVersion();
        [$owner] = $this->verifiedOffice();
        $this->actingAsCustomer($owner);
        $payment = Payment::query()->findOrFail($this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])->json('data.payment.id'));

        $this->gatewayCallback($payment, 'failed')->assertOk();
        $notification = InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'payment.failed')->sole();
        $this->assertSame('فشل الدفع', $notification->title_ar);
        $this->assertSame($payment->reference.' · ما انخصم شي، فيك تعيد المحاولة', $notification->body_ar);
    }

    public function test_stored_promotion_totals_become_daily_rates(): void
    {
        DB::table('payment_settings')->insert([
            'key' => 'promotion_options',
            'value' => json_encode([
                ['placement' => 'home', 'target_type' => 'listing', 'days' => 14, 'price_usd' => '84.00'],
                ['placement' => 'search', 'target_type' => 'organization', 'days' => 7, 'price_usd' => '25.00'],
            ]),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration = require module_path('Payments', 'database/migrations/2026_12_28_175332_convert_promotion_prices_to_daily_rates.php');
        $migration->up();
        $migration->up();

        $stored = json_decode((string) DB::table('payment_settings')->where('key', 'promotion_options')->value('value'), true);
        $this->assertSame([
            ['placement' => 'home', 'target_type' => 'listing', 'days' => 14, 'price_per_day_usd' => '6.00'],
            ['placement' => 'search', 'target_type' => 'organization', 'days' => 7, 'price_per_day_usd' => '3.57'],
        ], $stored);
        $this->assertSame([
            ['placement' => 'home', 'target_type' => 'listing', 'days' => 14, 'price_per_day_usd' => '6.00', 'price_usd' => '84.00'],
            ['placement' => 'search', 'target_type' => 'organization', 'days' => 7, 'price_per_day_usd' => '3.57', 'price_usd' => '24.99'],
        ], app(PaymentSettings::class)->promotionOptions());

        $migration->down();
        $this->assertSame('84.00', json_decode((string) DB::table('payment_settings')->where('key', 'promotion_options')->value('value'), true)[0]['price_usd']);
    }

    public function test_the_admin_sets_one_daily_rate_per_placement_and_target(): void
    {
        $this->signInAdmin();
        $this->putJson('/api/v1/admin/payments/settings', [
            'featuring_options' => [],
            'promotion_options' => [['placement' => 'home', 'target_type' => 'listing', 'days' => 14, 'price_usd' => '84']],
        ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['promotion_options.0.price_per_day_usd', 'promotion_options.0.price_usd']]]);
        $this->putJson('/api/v1/admin/payments/settings', [
            'featuring_options' => [],
            'promotion_options' => [
                ['placement' => 'home', 'target_type' => 'listing', 'days' => 7, 'price_per_day_usd' => '6'],
                ['placement' => 'home', 'target_type' => 'listing', 'days' => 14, 'price_per_day_usd' => '5.5'],
            ],
        ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['promotion_options']]]);

        $this->putJson('/api/v1/admin/payments/settings', [
            'featuring_options' => [],
            'promotion_options' => [
                ['placement' => 'home', 'target_type' => 'listing', 'days' => 30, 'price_per_day_usd' => '6'],
                ['placement' => 'home', 'target_type' => 'listing', 'days' => 14, 'price_per_day_usd' => '6.00'],
                ['placement' => 'search', 'target_type' => 'listing', 'days' => 14, 'price_per_day_usd' => '4'],
            ],
        ])->assertOk()
            ->assertJsonPath('data.promotion_options.0', ['placement' => 'home', 'target_type' => 'listing', 'days' => 14, 'price_per_day_usd' => '6.00', 'price_usd' => '84.00'])
            ->assertJsonPath('data.promotion_options.1.price_usd', '180.00')
            ->assertJsonPath('data.promotion_options.2.price_usd', '56.00');
        $this->getJson('/api/v1/admin/payments/settings')->assertOk()->assertJsonPath('data.promotion_options.0.price_per_day_usd', '6.00');
    }

    public function test_the_account_deletion_step_clears_what_the_payer_uploaded_and_keeps_the_amounts(): void
    {
        Storage::fake(Payment::PROOF_DISK);
        $payer = User::factory()->create();
        $other = User::factory()->create();
        $first = $this->storedPayment($payer, Payment::STATUS_SUCCEEDED, '9.3300', 'USD', '2026-12-01 10:00:00', 'حوّلت من رقم 0933');
        $second = $this->storedPayment($payer, Payment::STATUS_FAILED, '59.0000', 'USD', null, 'رقم التحويل 1234');
        $untouched = $this->storedPayment($other, Payment::STATUS_UNDER_REVIEW, '29.0000', 'USD', null, 'ملاحظة');

        $requestId = (string) Str::uuid();
        DB::table('account_deletion_requests')->insert([
            'id' => $requestId, 'user_id' => $payer->id, 'status' => 'awaiting_integrations',
            'pending_integrations' => json_encode(['financial_records.anonymize']),
            'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        Artisan::call('identity:process-deletions');
        Artisan::call('identity:process-deletions');

        $request = DB::table('account_deletion_requests')->where('id', $requestId)->first();
        $this->assertSame('integrations_completed', $request->status);
        $this->assertSame([], json_decode((string) $request->pending_integrations, true));
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'customer.deletion_step_completed', 'target_id' => $requestId]);

        foreach ([$first, $second] as $payment) {
            $fresh = $payment->fresh();
            $this->assertNotNull($fresh);
            $this->assertNull($fresh->proof_note);
            $this->assertNull($fresh->proof_path);
            $this->assertSame($payer->id, $fresh->payer_user_id);
            $this->assertSame((string) $payment->amount_usd, (string) $fresh->amount_usd);
            $this->assertSame($payment->proof_hash, $fresh->proof_hash);
            Storage::disk(Payment::PROOF_DISK)->assertMissing((string) $payment->proof_path);
        }
        $this->assertSame('ملاحظة', $untouched->fresh()?->proof_note);
        Storage::disk(Payment::PROOF_DISK)->assertExists((string) $untouched->proof_path);
    }

    private function notificationFor(User $payer, Payment $payment): InboxNotification
    {
        return InboxNotification::query()->where('recipient_id', $payer->id)->where('type', 'payment.succeeded')->get()
            ->sole(fn (InboxNotification $notification): bool => ($notification->data['payment_id'] ?? null) === $payment->id);
    }

    private function storedPayment(User $payer, string $status, string $amount, string $currency, ?string $paidAt = null, ?string $proofNote = null): Payment
    {
        $proofPath = null;
        if ($proofNote !== null) {
            $proofPath = UploadedFile::fake()->image('receipt.png')->store(Payment::PROOF_DIRECTORY.'/2026/12', Payment::PROOF_DISK);
        }
        $payment = new Payment;
        $payment->forceFill([
            'reference' => 'PAY-'.Str::upper(Str::random(10)),
            'payer_user_id' => $payer->id,
            'purpose' => VerifiedPayment::PURPOSE_SUBSCRIPTION_NEW,
            'subject' => ['package_version_id' => (string) Str::uuid()],
            'description_ar' => 'اشتراك «احترافية» شهري',
            'description_en' => 'Monthly "Pro" subscription',
            'price_usd' => $amount,
            'discount_usd' => '0',
            'amount_usd' => $amount,
            'price_currency' => $currency,
            'exchange_rate' => '13000',
            'amount_gateway' => '1000.00',
            'gateway_currency' => 'SYP',
            'method' => 'sham_cash',
            'collection' => Payment::COLLECTION_MANUAL_TRANSFER,
            'status' => $status,
            'expires_at' => now()->addDay(),
            'paid_at' => $paidAt === null ? null : CarbonImmutable::parse($paidAt, 'UTC'),
            'proof_path' => $proofPath,
            'proof_note' => $proofNote,
            'proof_hash' => $proofNote === null ? null : hash('sha256', (string) $proofPath),
            'proof_submitted_at' => $proofNote === null ? null : now(),
        ])->save();

        return $payment;
    }
}
