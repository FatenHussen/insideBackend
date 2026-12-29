<?php

namespace Modules\Settings\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Settings\Http\Resources\ExchangeRateResource;
use Modules\Settings\Infrastructure\Persistence\Models\ExchangeRate;

final class ExchangeRateController extends Controller
{
    public function __construct(private AuditRecorder $audit) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['base_currency' => ['sometimes', 'string', 'size:3'], 'quote_currency' => ['sometimes', 'string', 'size:3']]);
        $query = ExchangeRate::query()->latest('effective_at');
        foreach ($filters as $column => $value) {
            $query->where($column, mb_strtoupper($value));
        }

        // Same paginator envelope as before; each rate in its documented shape.
        $page = $query->paginate(PageSize::from($request, 50));
        $page->through(fn (ExchangeRate $rate): array => (new ExchangeRateResource($rate))->resolve($request));

        return ApiResponse::success($request, ['items' => $page]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);
        $data = $request->validate([
            'base_currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'quote_currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            // A whole number (13000) is a valid rate; the column keeps up to 10 decimals.
            'rate' => ['required', 'decimal:0,10', 'gt:0'],
            'effective_at' => ['required', 'date'], 'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);
        $data['base_currency'] = mb_strtoupper($data['base_currency']);
        $data['quote_currency'] = mb_strtoupper($data['quote_currency']);
        if ($data['base_currency'] === $data['quote_currency']) {
            throw ValidationException::withMessages(['quote_currency' => 'Currency pair members must be different.']);
        }
        try {
            $rate = DB::transaction(function () use ($staff, $data): ExchangeRate {
                $rate = ExchangeRate::create($data + ['created_by' => $staff->id]);
                $this->audit->record('exchange_rate.created', $staff, 'exchange_rate', (string) $rate->id, ['base_currency' => $rate->base_currency, 'quote_currency' => $rate->quote_currency, 'effective_at' => $rate->effective_at->toISOString()]);

                return $rate;
            });
        } catch (UniqueConstraintViolationException) {
            // A rate is immutable once recorded; a correction takes a new effective time.
            throw ValidationException::withMessages(['effective_at' => 'A rate for this currency pair is already recorded at this effective time.']);
        }

        return ApiResponse::success($request, ['exchange_rate' => (new ExchangeRateResource($rate->refresh()))->resolve($request)], 201);
    }
}
