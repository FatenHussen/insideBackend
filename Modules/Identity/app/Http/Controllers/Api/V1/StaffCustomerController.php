<?php

namespace Modules\Identity\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Application\Services\CustomerAdministration;
use Modules\Identity\Application\Services\PhoneNormalizer;
use Modules\Identity\Http\Requests\StaffCustomerActionRequest;
use Modules\Identity\Http\Requests\StaffCustomerIndexRequest;
use Modules\Identity\Http\Resources\StaffCustomerResource;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/**
 * Staff customer administration (FR-ADM-15 AC-2, UC-52): search, suspend and
 * reactivate customers, plus the separately logged phone reveal (BR-34).
 */
final class StaffCustomerController extends Controller
{
    public function __construct(private CustomerAdministration $administration, private PhoneNormalizer $phones) {}

    /**
     * A search term that parses as a phone number matches that exact number
     * only, so the search cannot be used to enumerate numbers by prefix.
     */
    public function index(StaffCustomerIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = $this->withDeviceCount(User::query())->latest('created_at')->orderByDesc('id');

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['search'])) {
            $term = $filters['search'];
            $phone = $this->asPhone($term);
            $query->where(function (Builder $where) use ($term, $phone): void {
                $escaped = addcslashes($term, '%_\\');
                $where->where('display_name', 'like', '%'.$escaped.'%')->orWhere('email', 'like', '%'.$escaped.'%');

                if ($phone !== null) {
                    $where->orWhere('phone', $phone);
                }
            });
        }

        $page = $query->paginate((int) ($filters['per_page'] ?? 20));

        return $this->respond($request, [
            'items' => StaffCustomerResource::collection($page->items())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, string $customer): JsonResponse
    {
        $record = $this->withDeviceCount(User::query())->findOrFail($customer);

        return $this->respond($request, ['customer' => (new StaffCustomerResource($record))->resolve($request)]);
    }

    public function suspend(StaffCustomerActionRequest $request, User $customer): JsonResponse
    {
        $publicReason = $request->validated('public_reason');
        $record = $this->administration->suspend(
            $this->actor($request),
            $customer,
            $request->string('reason')->toString(),
            is_string($publicReason) && trim($publicReason) !== '' ? trim($publicReason) : null,
        );

        return $this->respond($request, ['customer' => (new StaffCustomerResource($record))->resolve($request)]);
    }

    public function reactivate(StaffCustomerActionRequest $request, User $customer): JsonResponse
    {
        $record = $this->administration->reactivate($this->actor($request), $customer, $request->string('reason')->toString());

        return $this->respond($request, ['customer' => (new StaffCustomerResource($record))->resolve($request)]);
    }

    public function revealPhone(StaffCustomerActionRequest $request, User $customer): JsonResponse
    {
        $phone = $this->administration->revealPhone($this->actor($request), $customer, $request->string('purpose')->toString());

        return $this->respond($request, ['customer_id' => $customer->id, 'phone' => $phone]);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function withDeviceCount(Builder $query): Builder
    {
        return $query->select('identity_users.*')->addSelect(['active_devices_count' => DB::table('user_devices')
            ->selectRaw('count(*)')->whereColumn('user_devices.user_id', 'identity_users.id')->whereNull('revoked_at')]);
    }

    private function asPhone(string $term): ?string
    {
        if (preg_match('/^\+?[0-9\s\-]{6,20}$/', $term) !== 1) {
            return null;
        }

        try {
            return $this->phones->normalize($term);
        } catch (ValidationException) {
            return null;
        }
    }

    /** @param array<string, mixed> $data */
    private function respond(Request $request, array $data): JsonResponse
    {
        return ApiResponse::success($request, $data)->header('Cache-Control', 'no-store');
    }

    private function actor(Request $request): StaffUser
    {
        $actor = $request->user('staff');
        abort_unless($actor instanceof StaffUser, 401);

        return $actor;
    }
}
