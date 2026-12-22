<?php

namespace Modules\Payments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Payments\Application\Services\PaymentCheckout;
use Modules\Payments\Application\Services\PaymentSettlement;
use Modules\Payments\Http\Resources\PaymentResource;
use Modules\Payments\Http\Resources\ReceiptResource;
use Modules\Payments\Infrastructure\Gateways\PaymentGateways;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;

/**
 * D2 payment for the office and the owner (UC-26, UC-20): the methods on
 * offer, the featuring durations and prices, opening a checkout, following
 * its status after returning from the gateway, and the receipt (FR-PAY-04
 * AC-2). Commission and add-on services are never paid here (FR-PAY-03 AC-1).
 *
 * The office's promoted placement (FR-OFC-09 / UC-28, D3) is bought here too,
 * behind its own gate.
 */
final class CustomerPaymentController extends Controller
{
    public function __construct(private PaymentCheckout $checkout, private PaymentSettlement $settlement, private PaymentGateways $gateways) {}

    public function methods(Request $request): JsonResponse
    {
        $methods = collect($this->gateways->methods())->filter(fn (string $method): bool => $this->gateways->isEnabled($method))
            ->map(fn (string $method): array => [
                'method' => $method,
                'name_ar' => (string) config('payments.methods.'.$method.'.name_ar', $method),
                'name_en' => (string) config('payments.methods.'.$method.'.name_en', $method),
                'available' => $this->gateways->for($method)->isAvailable(),
            ])->values()->all();

        return ApiResponse::success($request, ['items' => $methods]);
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

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['status' => ['sometimes', Rule::in(Payment::STATUSES)], 'page' => ['sometimes', 'integer', 'min:1']]);
        $page = Payment::query()->with('receipt')->where('payer_user_id', $this->customer($request)->id)
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->latest('created_at')->orderByDesc('id')->paginate(PageSize::from($request, 20));

        return ApiResponse::success($request, [
            'items' => PaymentResource::collection($page->items())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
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
