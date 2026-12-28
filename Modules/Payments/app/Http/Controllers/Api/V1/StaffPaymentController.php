<?php

namespace Modules\Payments\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Payments\Application\Services\ManualPaymentAccounts;
use Modules\Payments\Application\Services\PaymentProofs;
use Modules\Payments\Application\Services\PaymentSettings;
use Modules\Payments\Application\Services\PaymentSettlement;
use Modules\Payments\Domain\Contracts\ManualPaymentGateway;
use Modules\Payments\Domain\Exceptions\PaymentException;
use Modules\Payments\Http\Resources\AccountTransactionResource;
use Modules\Payments\Http\Resources\PaymentResource;
use Modules\Payments\Http\Resources\StaffPaymentResource;
use Modules\Payments\Infrastructure\Gateways\PaymentGateways;
use Modules\Payments\Infrastructure\Persistence\Models\AccountTransaction;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Payments\Infrastructure\Persistence\Models\PaymentGatewayEvent;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-ADM-13 / UC-49: payments, receipts and account transactions in the
 * dashboard, searched by office, date, status and method, exported as a
 * table, and reconciled with the gateway. Featuring prices are set here.
 *
 * Manual transfer (Sham Cash by QR code): the administration uploads the QR
 * code the payers scan, and staff approve or reject each uploaded transfer
 * receipt after checking the money arrived.
 */
final class StaffPaymentController extends Controller
{
    private const EXPORT_LIMIT = 10000;

    private const EXPORT_COLUMNS = [
        'reference', 'status', 'purpose', 'method', 'payer_user_id', 'organization_id', 'description_en',
        'price_usd', 'discount_usd', 'amount_usd', 'exchange_rate', 'amount_gateway', 'gateway_currency',
        'gateway_reference', 'receipt_number', 'reconciliation_status', 'created_at', 'paid_at',
    ];

    /** Largest QR code image accepted, in kilobytes. */
    private const QR_MAX_KILOBYTES = 2048;

    public function __construct(
        private PaymentSettlement $settlement,
        private PaymentSettings $settings,
        private PaymentGateways $gateways,
        private AuditRecorder $audit,
        private ManualPaymentAccounts $accounts,
        private PaymentProofs $proofs,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->filtered($request)->with('receipt')->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            'items' => StaffPaymentResource::collection($page->items())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** UC-49 step 4: the filtered payments as a CSV table (at most 10 000 rows). */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request);
        $total = (clone $query)->count();
        $payments = $query->with('receipt')->limit(self::EXPORT_LIMIT)->get();
        $truncated = $total > self::EXPORT_LIMIT;
        $this->audit->record('payment.exported', $this->staff($request), 'payment', null, [
            'row_count' => $payments->count(), 'truncated' => $truncated, 'filters' => $request->query(),
        ]);

        return new StreamedResponse(function () use ($payments): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, self::EXPORT_COLUMNS, escape: '');
            foreach ($payments as $payment) {
                fputcsv($handle, array_map(fn (mixed $value): string => self::cell($value), [
                    $payment->reference, $payment->status, $payment->purpose, $payment->method, $payment->payer_user_id,
                    $payment->organization_id, $payment->description_en, $payment->price_usd, $payment->discount_usd,
                    $payment->amount_usd, $payment->exchange_rate, $payment->amount_gateway, $payment->gateway_currency,
                    $payment->gateway_reference, $payment->getRelation('receipt')?->number, $payment->reconciliation_status,
                    $payment->created_at?->toISOString(), $payment->paid_at?->toISOString(),
                ]), escape: '');
            }
            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="inside-payments-'.now()->format('Ymd-His').'.csv"',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Export-Row-Count' => (string) $payments->count(),
            'X-Export-Truncated' => $truncated ? 'true' : 'false',
        ]);
    }

    /** UC-49 step 3: the payment, its receipt, the gateway's notifications and the account transaction. */
    public function show(Request $request, Payment $payment): JsonResponse
    {
        $payment->load('receipt');

        return ApiResponse::success($request, [
            'payment' => (new StaffPaymentResource($payment))->resolve($request),
            'gateway_events' => PaymentGatewayEvent::query()->where('payment_id', $payment->id)->orderByDesc('received_at')->orderByDesc('id')->get()
                ->map(fn (PaymentGatewayEvent $event): array => [
                    'id' => $event->id,
                    'source' => $event->source,
                    'reported_status' => $event->reported_status,
                    'reported_amount' => $event->reported_amount === null ? null : (string) $event->reported_amount,
                    'reported_currency' => $event->reported_currency,
                    'duplicate' => $event->duplicate,
                    'outcome' => $event->outcome,
                    'received_at' => $event->received_at->toISOString(),
                ])->values()->all(),
            'account_transactions' => AccountTransactionResource::collection(AccountTransaction::query()->where('payment_id', $payment->id)->get())->resolve($request),
            'proof_matches' => $this->proofs->matches($payment),
        ]);
    }

    /** The transfer receipt the payer uploaded (manual transfer). */
    public function proof(Payment $payment): StreamedResponse
    {
        abort_unless($payment->proof_path !== null && Storage::disk(Payment::PROOF_DISK)->exists($payment->proof_path), 404);

        return Storage::disk(Payment::PROOF_DISK)->response($payment->proof_path, headers: [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * The money is in the administration's account: confirm the transfer.
     * The receipt is issued and the purchase applied as for a gateway success.
     */
    public function approve(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate([
            'amount_received' => ['nullable', 'decimal:0,2', 'gt:0', 'max:9999999999999999'],
            'transaction_reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $approved = $this->settlement->approveTransfer($payment, $this->staff($request),
            isset($data['amount_received']) ? (string) $data['amount_received'] : null, $data['transaction_reference'] ?? null, $data['note'] ?? null);

        return ApiResponse::success($request, ['payment' => (new StaffPaymentResource($approved->load('receipt')))->resolve($request)]);
    }

    /** No matching transfer arrived: the payment fails and the payer reads the reason. */
    public function reject(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $rejected = $this->settlement->rejectTransfer($payment, $this->staff($request), $data['reason']);

        return ApiResponse::success($request, ['payment' => (new StaffPaymentResource($rejected->load('receipt')))->resolve($request)]);
    }

    /** Upload or replace the QR code payers scan for a manual transfer method. */
    public function replaceMethodQr(Request $request, string $method): JsonResponse
    {
        $this->manualMethod($method);
        $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::QR_MAX_KILOBYTES]]);
        $image = $request->file('image');
        abort_unless($image instanceof UploadedFile, 422);
        $staff = $this->staff($request);
        $change = $this->accounts->replaceQr($method, $image, $staff->id);
        $this->audit->record('payment.method_qr_replaced', $staff, 'payment_settings', null, ['method' => $method],
            ['qr_path' => $change['before']], ['qr_path' => $change['after']]);

        return ApiResponse::success($request, ['method' => $this->methodPayload($method)]);
    }

    /** Withdraw the QR code: the method is no longer offered until a new one is uploaded. */
    public function removeMethodQr(Request $request, string $method): JsonResponse
    {
        $this->manualMethod($method);
        $staff = $this->staff($request);
        $removed = $this->accounts->removeQr($method, $staff->id);
        $this->audit->record('payment.method_qr_removed', $staff, 'payment_settings', null, ['method' => $method], ['qr_path' => $removed], ['qr_path' => null]);

        return ApiResponse::success($request, ['method' => $this->methodPayload($method)]);
    }

    /** The QR code as payers see it, for the settings screen. */
    public function methodQr(string $method): StreamedResponse
    {
        $this->manualMethod($method);
        $path = $this->accounts->for($method)['qr_path'];
        abort_unless($path !== null && Storage::disk(ManualPaymentAccounts::DISK)->exists($path), 404);

        return Storage::disk(ManualPaymentAccounts::DISK)->response($path, headers: [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @throws PaymentException when the method is collected by a gateway */
    private function manualMethod(string $method): void
    {
        abort_unless(in_array($method, $this->gateways->methods(), true), 404);
        if (! $this->gateways->for($method) instanceof ManualPaymentGateway) {
            throw PaymentException::methodNotManual($method);
        }
    }

    /** @return array{method: string, enabled: bool, available: bool, driver: string, collection: string, qr_image_url: string|null, qr_updated_at: string|null} */
    private function methodPayload(string $method): array
    {
        $gateway = $this->gateways->for($method);
        $manual = $gateway instanceof ManualPaymentGateway;
        $account = $manual ? $this->accounts->for($method) : null;

        return [
            'method' => $method,
            'enabled' => $this->gateways->isEnabled($method),
            'available' => $gateway->isAvailable(),
            'driver' => (string) config('payments.methods.'.$method.'.driver'),
            'collection' => $manual ? Payment::COLLECTION_MANUAL_TRANSFER : Payment::COLLECTION_GATEWAY,
            'qr_image_url' => $account === null ? null : PaymentResource::qrImageUrl($method, $account, 'api.v1.admin.payments.methods.qr.show'),
            'qr_updated_at' => $account['updated_at'] ?? null,
        ];
    }

    /** UC-49 A1: ask the gateway for the status of a payment and apply it. */
    public function reconcile(Request $request, Payment $payment): JsonResponse
    {
        $staff = $this->staff($request);
        $updated = $this->settlement->reconcile($payment);
        $this->audit->record('payment.reconciled', $staff, 'payment', $payment->id, [
            'status' => $updated->status, 'reconciliation_status' => $updated->reconciliation_status,
        ]);

        return ApiResponse::success($request, ['payment' => (new StaffPaymentResource($updated->load('receipt')))->resolve($request)]);
    }

    /** Apply again the purchase of a succeeded payment whose fulfilment failed. */
    public function fulfil(Request $request, Payment $payment): JsonResponse
    {
        $updated = $this->settlement->retryFulfilment($payment, $this->staff($request));

        return ApiResponse::success($request, ['payment' => (new StaffPaymentResource($updated->load('receipt')))->resolve($request)]);
    }

    /** FR-ADM-13: account transactions, the statement of an office or a payer. */
    public function transactions(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'organization_id' => ['sometimes', 'uuid'],
            'payer_user_id' => ['sometimes', 'uuid'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $page = AccountTransaction::query()
            ->when(isset($filters['organization_id']), fn ($query) => $query->where('organization_id', $filters['organization_id']))
            ->when(isset($filters['payer_user_id']), fn ($query) => $query->where('payer_user_id', $filters['payer_user_id']))
            ->when(isset($filters['from']), fn ($query) => $query->where('occurred_at', '>=', CarbonImmutable::parse($filters['from'])->startOfDay()))
            ->when(isset($filters['to']), fn ($query) => $query->where('occurred_at', '<=', CarbonImmutable::parse($filters['to'])->endOfDay()))
            ->latest('occurred_at')->orderByDesc('id')->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            'items' => AccountTransactionResource::collection($page->items())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function settings(Request $request): JsonResponse
    {
        return ApiResponse::success($request, $this->settingsPayload());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'featuring_options' => ['present', 'array', 'max:10'],
            'featuring_options.*.days' => ['required', 'integer', 'min:1', 'max:365', 'distinct'],
            'featuring_options.*.price_usd' => ['required', 'decimal:0,2', 'gt:0', 'max:100000'],
            // FR-OFC-09 / UC-28 (D3): promoted placement daily rates and per-placement caps; both optional.
            'promotion_options' => ['sometimes', 'array', 'max:40'],
            'promotion_options.*.placement' => ['required', Rule::in(SubscriptionPromotion::PLACEMENTS)],
            'promotion_options.*.target_type' => ['required', Rule::in(SubscriptionPromotion::TARGETS)],
            'promotion_options.*.days' => ['required', 'integer', 'min:1', 'max:365'],
            'promotion_options.*.price_per_day_usd' => ['required', 'decimal:0,2', 'gt:0', 'max:10000'],
            'promotion_options.*.price_usd' => ['prohibited'],
            'promotion_capacity' => ['sometimes', 'array:home,search'],
            'promotion_capacity.home' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'promotion_capacity.search' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $this->assertDistinctPromotionOptions($data['promotion_options'] ?? []);

        $before = $this->settings->featuringOptions();
        $after = $this->settings->updateFeaturingOptions($data['featuring_options'], $staff->id);
        $this->audit->record('payment.settings_updated', $staff, 'payment_settings', null, ['key' => 'featuring_options'], ['featuring_options' => $before], ['featuring_options' => $after]);
        if (array_key_exists('promotion_options', $data)) {
            $before = $this->settings->promotionOptions();
            $after = $this->settings->updatePromotionOptions($data['promotion_options'], $staff->id);
            $this->audit->record('payment.settings_updated', $staff, 'payment_settings', null, ['key' => 'promotion_options'], ['promotion_options' => $before], ['promotion_options' => $after]);
        }
        if (array_key_exists('promotion_capacity', $data)) {
            $before = $this->settings->promotionCapacity();
            $after = $this->settings->updatePromotionCapacity($data['promotion_capacity'], $staff->id);
            $this->audit->record('payment.settings_updated', $staff, 'payment_settings', null, ['key' => 'promotion_capacity'], ['promotion_capacity' => $before], ['promotion_capacity' => $after]);
        }

        return ApiResponse::success($request, $this->settingsPayload());
    }

    /**
     * Each duration of a placement and target type is offered once, and a
     * placement and target type have one daily rate whatever the duration
     * («6 USD يومياً»); the total is the rate × days.
     *
     * @param  list<array{placement: string, target_type: string, days: int|string, price_per_day_usd: string|int|float}>  $options
     */
    private function assertDistinctPromotionOptions(array $options): void
    {
        $seen = [];
        $rates = [];
        foreach ($options as $option) {
            $key = $option['placement'].'|'.$option['target_type'].'|'.(int) $option['days'];
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['promotion_options' => ['Each placement, target type and duration may be offered once.']]);
            }
            $seen[$key] = true;

            $pair = $option['placement'].'|'.$option['target_type'];
            $rate = bcadd((string) $option['price_per_day_usd'], '0', 2);
            if (isset($rates[$pair]) && $rates[$pair] !== $rate) {
                throw ValidationException::withMessages(['promotion_options' => ['Each placement and target type takes one daily rate for all its durations.']]);
            }
            $rates[$pair] = $rate;
        }
    }

    /** @return array<string, mixed> */
    private function settingsPayload(): array
    {
        return [
            'featuring_options' => $this->settings->featuringOptions(),
            'promotion_options' => $this->settings->promotionOptions(),
            'promotion_capacity' => $this->settings->promotionCapacity(),
            'gateway_currency' => (string) config('payments.gateway_currency'),
            'checkout_expiry_minutes' => (int) config('payments.checkout_expiry_minutes'),
            'manual_proof_window_minutes' => max(10, (int) config('payments.manual_transfer.proof_window_minutes', 1440)),
            'methods' => collect($this->gateways->methods())->map(fn (string $method): array => $this->methodPayload($method))->values()->all(),
        ];
    }

    /** @return Builder<Payment> */
    private function filtered(Request $request): Builder
    {
        $filters = $request->validate([
            'organization_id' => ['sometimes', 'uuid'],
            'payer_user_id' => ['sometimes', 'uuid'],
            'status' => ['sometimes', Rule::in(Payment::STATUSES)],
            'method' => ['sometimes', 'string', 'max:30'],
            'collection' => ['sometimes', Rule::in([Payment::COLLECTION_GATEWAY, Payment::COLLECTION_MANUAL_TRANSFER])],
            'purpose' => ['sometimes', 'string', 'max:40'],
            'reconciliation_status' => ['sometimes', Rule::in(Payment::RECONCILIATION_STATUSES)],
            'needs_attention' => ['sometimes', 'boolean'],
            'search' => ['sometimes', 'string', 'min:2', 'max:120'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = Payment::query()->latest('created_at')->orderByDesc('id');
        foreach (['organization_id', 'payer_user_id', 'status', 'method', 'collection', 'purpose', 'reconciliation_status'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
        if (filter_var($filters['needs_attention'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where(fn (Builder $attention) => $attention->where('reconciliation_status', Payment::RECONCILIATION_MISMATCH)
                ->orWhere('status', Payment::STATUS_UNDER_REVIEW)
                ->orWhere(fn (Builder $unfulfilled) => $unfulfilled->where('status', Payment::STATUS_SUCCEEDED)->whereNull('fulfilled_at')));
        }
        if (isset($filters['search'])) {
            $term = '%'.addcslashes($filters['search'], '%_\\').'%';
            $query->where(fn (Builder $match) => $match->where('reference', 'like', $term)->orWhere('gateway_reference', 'like', $term));
        }
        if (isset($filters['from'])) {
            $query->where('created_at', '>=', CarbonImmutable::parse($filters['from'])->startOfDay());
        }
        if (isset($filters['to'])) {
            $query->where('created_at', '<=', CarbonImmutable::parse($filters['to'])->endOfDay());
        }

        return $query;
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }

    /** Neutralises spreadsheet formula injection. */
    private static function cell(mixed $value): string
    {
        $text = $value === null ? '' : (string) $value;

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($text) ? "'".$text : $text;
    }
}
