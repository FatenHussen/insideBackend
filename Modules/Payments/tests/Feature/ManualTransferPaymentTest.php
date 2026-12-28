<?php

namespace Modules\Payments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Tests\Feature\SubscriptionTestHelpers;
use Tests\TestCase;

/**
 * Sham Cash by manual transfer (D2): the administration uploads its Sham Cash
 * QR code from the dashboard; the payer sees it at checkout, pays in the Sham
 * Cash app and uploads the transfer receipt with a note; staff approve it
 * (receipt issued, purchase applied) or reject it with a reason. Nothing is
 * activated before staff approve, and one receipt image backs one payment.
 */
class ManualTransferPaymentTest extends TestCase
{
    use PaymentTestHelpers;
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    private StaffUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        Storage::fake('local');
        $this->openPayments(withFakeGateway: false);
        $this->usdRate('13000');
        $this->admin = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $this->admin->assignRole('admin');
    }

    public function test_the_admin_uploads_the_sham_cash_qr_code_and_the_method_becomes_available(): void
    {
        $this->signIn($this->admin);
        $versionId = $this->publishedVersion(['price_amount' => '49.9900']);
        [$owner] = $this->verifiedOffice();

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/payments/methods')->assertOk()
            ->assertJsonPath('data.items.0.method', 'sham_cash')
            ->assertJsonPath('data.items.0.collection', 'manual_transfer')
            ->assertJsonPath('data.items.0.available', false)
            ->assertJsonPath('data.items.0.qr_image_url', null);
        $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertStatus(503)->assertJsonPath('error.code', 'PAYMENT_GATEWAY_UNAVAILABLE');
        $this->getJson('/api/v1/mobile/payments/methods/sham_cash/qr')->assertNotFound();

        $this->signIn($this->admin);
        $this->getJson('/api/v1/admin/payments/settings')->assertOk()
            ->assertJsonPath('data.methods.0.collection', 'manual_transfer')
            ->assertJsonPath('data.methods.0.available', false)
            ->assertJsonPath('data.manual_proof_window_minutes', 1440);
        $uploaded = $this->postJson('/api/v1/admin/payments/methods/sham_cash/qr', ['image' => UploadedFile::fake()->image('qr.png', 300, 300)])
            ->assertOk()->assertJsonPath('data.method.available', true)->assertJsonPath('data.method.driver', 'manual_transfer');
        $this->assertStringContainsString('/api/v1/admin/payments/methods/sham_cash/qr?v=', (string) $uploaded->json('data.method.qr_image_url'));
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'payment.method_qr_replaced']);
        $this->get('/api/v1/admin/payments/methods/sham_cash/qr')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $firstQr = Storage::disk('local')->files('payments/qr');
        $this->assertCount(1, $firstQr);

        // Only manual transfer methods take a QR code.
        $this->postJson('/api/v1/admin/payments/methods/paymera/qr', ['image' => UploadedFile::fake()->image('qr.png')])
            ->assertConflict()->assertJsonPath('error.code', 'PAYMENT_METHOD_NOT_MANUAL');
        $this->postJson('/api/v1/admin/payments/methods/unknown/qr', ['image' => UploadedFile::fake()->image('qr.png')])->assertNotFound();
        $this->postJson('/api/v1/admin/payments/methods/sham_cash/qr', ['image' => UploadedFile::fake()->create('qr.pdf', 10, 'application/pdf')])
            ->assertUnprocessable();

        $this->actingAsCustomer($owner);
        $qrUrl = (string) $this->getJson('/api/v1/mobile/payments/methods')->assertOk()
            ->assertJsonPath('data.items.0.available', true)
            ->assertJsonPath('data.items.0.proof_window_minutes', 1440)->json('data.items.0.qr_image_url');
        $this->assertStringContainsString('/api/v1/mobile/payments/methods/sham_cash/qr?v=', $qrUrl);
        $this->get('/api/v1/mobile/payments/methods/sham_cash/qr')->assertOk();

        // Replacing the QR code drops the old image; removing it stops the method.
        $this->signIn($this->admin);
        $this->postJson('/api/v1/admin/payments/methods/sham_cash/qr', ['image' => UploadedFile::fake()->image('qr2.png')])->assertOk();
        Storage::disk('local')->assertMissing($firstQr[0]);
        $this->deleteJson('/api/v1/admin/payments/methods/sham_cash/qr')->assertOk()
            ->assertJsonPath('data.method.available', false)->assertJsonPath('data.method.qr_image_url', null);
        $this->assertSame([], Storage::disk('local')->files('payments/qr'));
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'payment.method_qr_removed']);

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/payments/methods/sham_cash/qr')->assertNotFound();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_a_package_paid_by_qr_transfer_is_activated_when_staff_approve_the_receipt(): void
    {
        $this->uploadQr();
        $this->signIn($this->admin);
        $versionId = $this->publishedVersion(['price_amount' => '49.9900', 'duration_days' => 30]);
        [$owner, $organization] = $this->verifiedOffice();

        $this->actingAsCustomer($owner);
        $checkout = $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertCreated()
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.payment.collection', 'manual_transfer')
            ->assertJsonPath('data.payment.checkout_url', null)
            ->assertJsonPath('data.payment.transfer.amount', ['amount' => '649870.00', 'currency' => 'SYP'])
            ->assertJsonPath('data.payment.proof', null)
            ->assertJsonPath('data.payment.review', null);
        $payment = Payment::query()->findOrFail($checkout->json('data.payment.id'));
        $this->assertSame($payment->reference, $checkout->json('data.payment.transfer.reference'));
        $this->assertStringContainsString('/api/v1/mobile/payments/methods/sham_cash/qr?v=', (string) $checkout->json('data.payment.transfer.qr_image_url'));
        $this->assertSame(1440, (int) round($payment->created_at->diffInMinutes($payment->expires_at)));
        $this->assertSame(0, Subscription::query()->where('organization_id', $organization->id)->count());

        $this->postJson('/api/v1/mobile/payments/'.$payment->id.'/proof', ['note' => 'missing image'])->assertUnprocessable();
        $this->postJson('/api/v1/mobile/payments/'.$payment->id.'/proof', ['image' => $this->receiptImage(1), 'note' => 'حوّلت من رقم 0933'])
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'under_review')
            ->assertJsonPath('data.payment.proof.note', 'حوّلت من رقم 0933')
            ->assertJsonPath('data.payment.transfer.upload_before', null);
        $this->assertSame(1, InboxNotification::query()->where('recipient_id', $this->admin->id)->where('type', 'payment.transfer_receipt_submitted')->count());
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'payment.transfer_receipt_submitted', 'target_id' => $payment->id]);

        // Under review: no second checkout for the same purchase, and the payer can no longer back out.
        $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertConflict()->assertJsonPath('error.code', 'PAYMENT_ALREADY_PENDING');
        $this->postJson('/api/v1/mobile/payments/'.$payment->id.'/cancel')->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_PENDING');
        // Another customer cannot upload to it.
        $this->actingAsCustomer(User::factory()->create());
        $this->postJson('/api/v1/mobile/payments/'.$payment->id.'/proof', ['image' => $this->receiptImage(2)])->assertNotFound();

        $this->signIn($this->admin);
        $this->getJson('/api/v1/admin/notifications/counters')->assertOk()->assertJsonPath('data.counters.payments_under_review', 1);
        $this->getJson('/api/v1/admin/payments?status=under_review')->assertOk()->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/payments?needs_attention=1&collection=manual_transfer')->assertOk()->assertJsonCount(1, 'data.items');
        $shown = $this->getJson('/api/v1/admin/payments/'.$payment->id)->assertOk()
            ->assertJsonPath('data.payment.proof.note', 'حوّلت من رقم 0933')
            ->assertJsonPath('data.payment.proof.mime_type', 'image/png')
            ->assertJsonPath('data.proof_matches', []);
        $this->assertStringEndsWith('/api/v1/admin/payments/'.$payment->id.'/proof', (string) $shown->json('data.payment.proof.image_url'));
        $this->get('/api/v1/admin/payments/'.$payment->id.'/proof')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson('/api/v1/admin/payments/'.$payment->id.'/reconcile')->assertConflict()->assertJsonPath('error.code', 'PAYMENT_REVIEWED_MANUALLY');

        $this->postJson('/api/v1/admin/payments/'.$payment->id.'/approve', ['transaction_reference' => 'SC-778899', 'note' => 'وصل المبلغ'])
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'succeeded')
            ->assertJsonPath('data.payment.reconciliation_status', 'matched')
            ->assertJsonPath('data.payment.gateway_reference', 'SC-778899')
            ->assertJsonPath('data.payment.review.decision', 'approved')
            ->assertJsonPath('data.payment.review.note', 'وصل المبلغ')
            ->assertJsonPath('data.payment.review.reviewed_by', $this->admin->id)
            ->assertJsonPath('data.payment.receipt.gateway_reference', 'SC-778899')
            ->assertJsonPath('data.payment.fulfilled', true);
        $subscription = Subscription::query()->where('organization_id', $organization->id)->sole();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('paid', $subscription->origin);
        $this->assertDatabaseHas('payment_gateway_events', ['payment_id' => $payment->id, 'source' => 'manual_review', 'outcome' => 'succeeded']);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'payment.transfer_approved', 'target_id' => $payment->id]);
        $this->postJson('/api/v1/admin/payments/'.$payment->id.'/approve')->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_REVIEWABLE');
        $this->postJson('/api/v1/admin/payments/'.$payment->id.'/reject', ['reason' => 'late'])->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_REVIEWABLE');

        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/payments/'.$payment->id)->assertOk()
            ->assertJsonPath('data.payment.status', 'succeeded')
            ->assertJsonPath('data.payment.transfer', null)
            ->assertJsonPath('data.payment.review.decision', 'approved')
            ->assertJsonPath('data.payment.review.note', null)
            ->assertJsonPath('data.payment.receipt.number', 'RCP-'.now()->format('Y').'-000001');
        $this->assertSame(1, InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'payment.succeeded')->count());
        $this->postJson('/api/v1/mobile/payments/'.$payment->id.'/proof', ['image' => $this->receiptImage(3)])
            ->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_AWAITING_PROOF');
    }

    public function test_staff_reject_a_receipt_and_one_receipt_image_backs_one_payment(): void
    {
        $this->uploadQr();
        $this->signIn($this->admin);
        $versionId = $this->publishedVersion(['price_amount' => '10.0000']);
        [$first] = $this->verifiedOffice('CR 1');
        [$second, $secondOffice] = $this->verifiedOffice('CR 2');

        $this->actingAsCustomer($first);
        $firstPayment = (string) $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertCreated()->json('data.payment.id');
        $this->postJson('/api/v1/mobile/payments/'.$firstPayment.'/proof', ['image' => $this->receiptImage(7)])->assertOk();
        // Replacing the receipt while it waits for review keeps a single file.
        $this->postJson('/api/v1/mobile/payments/'.$firstPayment.'/proof', ['image' => $this->receiptImage(8)])->assertOk();
        $this->assertCount(1, Storage::disk('local')->allFiles('payments/proofs'));

        $this->actingAsCustomer($second);
        $secondPayment = (string) $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertCreated()->json('data.payment.id');
        $this->postJson('/api/v1/mobile/payments/'.$secondPayment.'/proof', ['image' => $this->receiptImage(8)])
            ->assertConflict()->assertJsonPath('error.code', 'PAYMENT_PROOF_ALREADY_USED');

        $this->signIn($this->admin);
        $this->postJson('/api/v1/admin/payments/'.$firstPayment.'/reject', [])->assertUnprocessable();
        $this->postJson('/api/v1/admin/payments/'.$firstPayment.'/reject', ['reason' => 'لم يصل أي تحويل بهذا المبلغ'])
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'failed')
            ->assertJsonPath('data.payment.failure_reason', 'transfer_not_confirmed')
            ->assertJsonPath('data.payment.review.decision', 'rejected')
            ->assertJsonPath('data.payment.receipt', null);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'payment.transfer_rejected', 'target_id' => $firstPayment]);
        $this->postJson('/api/v1/admin/payments/'.$firstPayment.'/reject', ['reason' => 'again'])->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_REVIEWABLE');

        $this->actingAsCustomer($first);
        $this->getJson('/api/v1/mobile/payments/'.$firstPayment)->assertOk()
            ->assertJsonPath('data.payment.review.decision', 'rejected')
            ->assertJsonPath('data.payment.review.note', 'لم يصل أي تحويل بهذا المبلغ');
        $this->assertSame(1, InboxNotification::query()->where('recipient_id', $first->id)->where('type', 'payment.transfer_rejected')->count());
        $this->postJson('/api/v1/mobile/payments/'.$firstPayment.'/proof', ['image' => $this->receiptImage(9)])
            ->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_AWAITING_PROOF');

        // A rejected receipt no longer blocks the image, but the reviewer sees the earlier use.
        $this->actingAsCustomer($second);
        $this->postJson('/api/v1/mobile/payments/'.$secondPayment.'/proof', ['image' => $this->receiptImage(8)])->assertOk();
        $this->signIn($this->admin);
        $this->getJson('/api/v1/admin/payments/'.$secondPayment)->assertOk()
            ->assertJsonPath('data.proof_matches.0.id', $firstPayment)
            ->assertJsonPath('data.proof_matches.0.status', 'failed');

        // A different amount than asked is accepted and flagged for reconciliation.
        $this->postJson('/api/v1/admin/payments/'.$secondPayment.'/approve', ['amount_received' => '120000'])->assertOk()
            ->assertJsonPath('data.payment.status', 'succeeded')
            ->assertJsonPath('data.payment.gateway_amount_received', '120000.00')
            ->assertJsonPath('data.payment.reconciliation_status', 'mismatch');
        $this->assertSame('active', Subscription::query()->where('organization_id', $secondOffice->id)->sole()->status);
    }

    public function test_a_receipt_must_arrive_within_the_upload_window(): void
    {
        $this->uploadQr();
        $this->signIn($this->admin);
        $versionId = $this->publishedVersion(['price_amount' => '10.0000']);
        [$owner] = $this->verifiedOffice();

        $this->actingAsCustomer($owner);
        $late = (string) $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertCreated()->json('data.payment.id');
        $this->travel(1441)->minutes();
        Artisan::call('payments:expire-pending');
        $this->assertSame('expired', Payment::query()->findOrFail($late)->status);
        $this->postJson('/api/v1/mobile/payments/'.$late.'/proof', ['image' => $this->receiptImage(4)])
            ->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_AWAITING_PROOF');

        // A receipt under review never expires.
        $reviewed = (string) $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertCreated()->json('data.payment.id');
        $this->postJson('/api/v1/mobile/payments/'.$reviewed.'/proof', ['image' => $this->receiptImage(5)])->assertOk();
        $this->travel(3)->days();
        Artisan::call('payments:expire-pending');
        $this->assertSame('under_review', Payment::query()->findOrFail($reviewed)->status);
    }

    public function test_a_payment_confirmed_by_its_gateway_takes_no_receipt_and_no_staff_review(): void
    {
        $this->openPayments();
        $this->signIn($this->admin);
        $versionId = $this->publishedVersion(['price_amount' => '15.0000']);
        [$gatewayPayer] = $this->verifiedOffice();

        $this->actingAsCustomer($gatewayPayer);
        $gatewayPayment = (string) $this->postJson('/api/v1/mobile/payments/subscription-checkout', ['package_version_id' => $versionId, 'method' => 'sham_cash'])
            ->assertCreated()->assertJsonPath('data.payment.collection', 'gateway')->assertJsonPath('data.payment.transfer', null)->json('data.payment.id');
        $this->postJson('/api/v1/mobile/payments/'.$gatewayPayment.'/proof', ['image' => $this->receiptImage(6)])
            ->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_MANUAL_TRANSFER');
        $this->signIn($this->admin);
        $this->postJson('/api/v1/admin/payments/'.$gatewayPayment.'/approve')->assertConflict()->assertJsonPath('error.code', 'PAYMENT_NOT_MANUAL_TRANSFER');
    }

    private function uploadQr(): void
    {
        $this->signIn($this->admin);
        $this->postJson('/api/v1/admin/payments/methods/sham_cash/qr', ['image' => UploadedFile::fake()->image('qr.png', 300, 300)])->assertOk();
    }

    /** A small PNG whose bytes depend only on the seed, so the same seed is the same receipt image. */
    private function receiptImage(int $seed): UploadedFile
    {
        $image = imagecreatetruecolor(8, 8);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $seed * 20 % 256, 40, 90));
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();

        return UploadedFile::fake()->createWithContent('receipt-'.$seed.'.png', $bytes);
    }
}
