<?php

namespace Modules\Payments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Payments\Application\Services\ManualPaymentAccounts;
use Modules\Payments\Application\Services\PaymentCheckout;
use Modules\Payments\Application\Services\PaymentProofs;
use Modules\Payments\Application\Services\PaymentSettlement;
use Modules\Payments\Domain\Contracts\ManualPaymentGateway;
use Modules\Payments\Http\Resources\PaymentResource;
use Modules\Payments\Http\Resources\ReceiptResource;
use Modules\Payments\Infrastructure\Gateways\PaymentGateways;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * D2 payment for the office and the owner (UC-26, UC-20): the methods on
 * offer, the featuring durations and prices, opening a checkout, following
 * its status after returning from the gateway, and the receipt (FR-PAY-04
 * AC-2). Commission and add-on services are never paid here (FR-PAY-03 AC-1).
 *
 * The office's promoted placement (FR-OFC-09 / UC-28, D3) is bought here too,
 * behind its own gate.
 *
 * Sham Cash is paid by manual transfer: the payer scans the administration's
 * QR code, pays in the Sham Cash app and uploads the receipt with a note, then
 * staff confirm the payment.
 */
final class CustomerPaymentController extends Controller
{
    /** Largest transfer receipt image accepted, in kilobytes. */
    private const PROOF_MAX_KILOBYTES = 5120;

    /** The calendar the yearly paid total follows. */
    private const SUMMARY_TIMEZONE = 'Asia/Damascus';

    public function __construct(
        private PaymentCheckout $checkout,
        private PaymentSettlement $settlement,
        private PaymentGateways $gateways,
        private PaymentProofs $proofs,
        private ManualPaymentAccounts $accounts,
    ) {}

    /**
     * Every configured method, so the payment screen can grey out one that
     * is not switched on («Paymera · غير مفعّلة حالياً»): `enabled` is the
     * administration's switch and `available` is true only when the method
     * is enabled and can take a payment now. Checkout still refuses a method
     * that is not enabled (PAYMENT_METHOD_NOT_ENABLED). A manual transfer
     * method (Sham Cash) is available once the administration uploaded its
     * QR code, and links that image.
     */
    public function methods(Request $request): JsonResponse
    {
        $methods = collect($this->gateways->methods())
            ->map(function (string $method): array {
                $gateway = $this->gateways->for($method);
                $manual = $gateway instanceof ManualPaymentGateway;
                $enabled = $this->gateways->isEnabled($method);
                $available = $enabled && $gateway->isAvailable();

                return [
                    'method' => $method,
                    'name_ar' => (string) config('payments.methods.'.$method.'.name_ar', $method),
                    'name_en' => (string) config('payments.methods.'.$method.'.name_en', $method),
                    'enabled' => $enabled,
                    'available' => $available,
                    'collection' => $manual ? Payment::COLLECTION_MANUAL_TRANSFER : Payment::COLLECTION_GATEWAY,
                    'qr_image_url' => $manual && $available ? PaymentResource::qrImageUrl($method, $this->accounts->for($method)) : null,
                    'proof_window_minutes' => $manual && $enabled ? $gateway->proofWindowMinutes() : null,
                ];
            })->sortByDesc('enabled')->values()->all();

        return ApiResponse::success($request, ['items' => $methods]);
    }

    /** The administration's QR code for a manual transfer method, scanned in the provider's app. */
    public function methodQr(string $method): StreamedResponse
    {
        abort_unless(in_array($method, $this->gateways->methods(), true) && $this->gateways->isEnabled($method), 404);
        abort_unless($this->gateways->for($method) instanceof ManualPaymentGateway, 404);
        $path = $this->accounts->for($method)['qr_path'];
        abort_unless($path !== null && Storage::disk(ManualPaymentAccounts::DISK)->exists($path), 404);

        return Storage::disk(ManualPaymentAccounts::DISK)->response($path, headers: [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * After paying by the QR code, the payer uploads the transfer receipt
     * with an optional note; the payment waits for staff review. While under
     * review the receipt may be replaced.
     */
    public function submitProof(Request $request, string $payment): JsonResponse
    {
        $data = $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::PROOF_MAX_KILOBYTES],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $image = $request->file('image');
        abort_unless($image instanceof UploadedFile, 422);
        $updated = $this->proofs->submit($this->owned($request, $payment), $this->customer($request), $image, $data['note'] ?? null);

        return ApiResponse::success($request, ['payment' => (new PaymentResource($updated))->resolve($request)]);
    }

    /** UC-20 step 2: featuring durations with their USD price and the gateway-currency equivalent. */
    public function featuringOptions(Request $request): JsonResponse
    {
        return ApiResponse::success($request, ['items' => $this->checkout->featuringOptions()]);
    }

    public function subscriptionCheckout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'package_version_id' => ['required', 'uuid'],
            'method' => ['required', 'string', Rule::in($this->gateways->methods())],
        ]);
        $payment = $this->checkout->forSubscription($this->customer($request), $data['package_version_id'], $data['method']);

        return ApiResponse::success($request, ['payment' => (new PaymentResource($payment))->resolve($request)], 201);
    }

    public function featuringCheckout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => ['required', 'uuid'],
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'method' => ['required', 'string', Rule::in($this->gateways->methods())],
        ]);
        $payment = $this->checkout->forFeaturing($this->customer($request), $data['listing_id'], (int) $data['days'], $data['method']);

        return ApiResponse::success($request, ['payment' => (new PaymentResource($payment))->resolve($request)], 201);
    }

    /** UC-28 step 1: the promoted placements on offer with their USD price and gateway equivalent. */
    public function promotionOptions(Request $request): JsonResponse
    {
        return ApiResponse::success($request, ['items' => $this->checkout->promotionOptions()]);
    }

    /** UC-28 step 2: the price and dates for one choice, with the nearest free start when full (ر1). */
    public function promotionQuote(Request $request): JsonResponse
    {
        $data = $this->promotionChoice($request);
        $quote = $this->checkout->promotionQuote($this->customer($request), $data['placement'], $data['target_type'], $data['target_id'] ?? null,
            (int) $data['days'], isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at']) : null);

        return ApiResponse::success($request, ['quote' => $quote]);
    }

    /** UC-28 step 3: open the checkout; the promotion starts only after the gateway confirms. */
    public function promotionCheckout(Request $request): JsonResponse
    {
        $data = $this->promotionChoice($request, true);
        $payment = $this->checkout->forPromotion($this->customer($request), $data['placement'], $data['target_type'], $data['target_id'] ?? null,
            (int) $data['days'], isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at']) : null, $data['method']);

        return ApiResponse::success($request, ['payment' => (new PaymentResource($payment))->resolve($request)], 201);
    }

    /**
     * The payer's payments, newest first. `status` takes one status or a
     * comma-separated list (`failed,expired`) for the history filter chips.
     * `summary` is what the payer paid this calendar year (Asia/Damascus),
     * whatever the filter or page.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'max:120', function (string $attribute, mixed $value, Closure $fail): void {
                $statuses = is_string($value) ? self::statusList($value) : [];
                if ($statuses === [] || array_diff($statuses, Payment::STATUSES) !== []) {
                    $fail('The '.$attribute.' must be one or more of: '.implode(', ', Payment::STATUSES).'.');
                }
            }],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $payer = $this->customer($request);
        $statuses = isset($filters['status']) ? self::statusList($filters['status']) : [];
        $page = Payment::query()->with('receipt')->where('payer_user_id', $payer->id)
            ->when($statuses !== [], fn ($query) => $query->whereIn('status', $statuses))
            ->latest('created_at')->orderByDesc('id')->paginate(PageSize::from($request, 20));

        return ApiResponse::success($request, [
            'items' => PaymentResource::collection($page->items())->resolve($request),
            'summary' => $this->yearSummary($payer),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /**
     * «مجموع المدفوع هذه السنة»: the payer's succeeded payments paid in the
     * current Asia/Damascus calendar year, summed per price currency.
     *
     * @return array{year: int, paid: list<array{amount: string, currency: string}>}
     */
    private function yearSummary(User $payer): array
    {
        $local = CarbonImmutable::now(self::SUMMARY_TIMEZONE);
        $from = $local->startOfYear();
        $amounts = Payment::query()->where('payer_user_id', $payer->id)->where('status', Payment::STATUS_SUCCEEDED)
            ->where('paid_at', '>=', $from->utc())->where('paid_at', '<', $from->addYear()->utc())
            ->get(['amount_usd', 'price_currency']);

        $totals = [];
        foreach ($amounts as $payment) {
            $currency = $payment->price_currency;
            $totals[$currency] = bcadd($totals[$currency] ?? '0', (string) $payment->amount_usd, 4);
        }
        ksort($totals);

        return [
            'year' => $local->year,
            'paid' => array_map(fn (string $currency, string $total): array => ['amount' => bcadd($total, '0.005', 2), 'currency' => $currency], array_keys($totals), array_values($totals)),
        ];
    }

    /** @return list<string> */
    private static function statusList(string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $value)), fn (string $status): bool => $status !== '')));
    }

    /** Polled after returning from the gateway: pending until the gateway confirms (UC-20 ر2). */
    public function show(Request $request, string $payment): JsonResponse
    {
        return ApiResponse::success($request, ['payment' => (new PaymentResource($this->owned($request, $payment)))->resolve($request)]);
    }

    public function receipt(Request $request, string $payment): JsonResponse
    {
        $receipt = $this->owned($request, $payment)->receipt()->first();
        abort_if($receipt === null, 404);

        return ApiResponse::success($request, ['receipt' => (new ReceiptResource($receipt))->resolve($request)]);
    }

    /** The payer backs out before paying (UC-20 ر1); a later gateway success is still honoured. */
    public function cancel(Request $request, string $payment): JsonResponse
    {
        $cancelled = $this->settlement->cancelByPayer($this->owned($request, $payment));

        return ApiResponse::success($request, ['payment' => (new PaymentResource($cancelled))->resolve($request)]);
    }

    /** @return array{placement: string, target_type: string, target_id?: string, days: int|string, starts_at?: string, method: string} */
    private function promotionChoice(Request $request, bool $withMethod = false): array
    {
        /** @var array{placement: string, target_type: string, target_id?: string, days: int|string, starts_at?: string, method: string} $data */
        $data = $request->validate([
            'placement' => ['required', Rule::in(SubscriptionPromotion::PLACEMENTS)],
            'target_type' => ['required', Rule::in(SubscriptionPromotion::TARGETS)],
            'target_id' => [Rule::requiredIf($request->input('target_type') === SubscriptionPromotion::TARGET_LISTING), 'uuid'],
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'starts_at' => ['sometimes', 'date', 'after_or_equal:now', 'before:'.now()->addDays(365)->toIso8601String()],
            'method' => [$withMethod ? 'required' : 'prohibited', 'string', Rule::in($this->gateways->methods())],
        ]);

        return $data;
    }

    private function owned(Request $request, string $paymentId): Payment
    {
        $payment = Payment::query()->whereKey($paymentId)->where('payer_user_id', $this->customer($request)->id)->first();
        abort_if($payment === null, 404);

        return $payment;
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);

        return $user;
    }
}
