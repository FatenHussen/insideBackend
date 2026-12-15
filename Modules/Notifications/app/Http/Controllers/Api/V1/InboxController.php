<?php

namespace Modules\Notifications\Http\Controllers\Api\V1;

use App\Shared\Contracts\StaffWorkloadCounter;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Notifications\Http\Resources\InboxNotificationResource;
use Modules\Notifications\Infrastructure\Persistence\Models\DeviceToken;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;

/**
 * FR-NTF-06 in-app notification centre and preferences for customers, and the
 * FR-NTF-05 in-dashboard inbox and counters for staff. Each caller only ever
 * reads its own inbox: the recipient scope is fixed by the authenticated guard.
 */
final class InboxController extends Controller
{
    public function customerIndex(Request $request): JsonResponse
    {
        return $this->index($request, InboxNotification::RECIPIENT_CUSTOMER, $this->customer($request)->id);
    }

    public function customerUnreadCount(Request $request): JsonResponse
    {
        $unread = InboxNotification::query()->where('recipient_type', InboxNotification::RECIPIENT_CUSTOMER)
            ->where('recipient_id', $this->customer($request)->id)->whereNull('read_at')->count();

        return ApiResponse::success($request, ['unread_count' => $unread]);
    }

    public function customerRead(Request $request, string $notification): JsonResponse
    {
        return $this->markRead($request, InboxNotification::RECIPIENT_CUSTOMER, $this->customer($request)->id, $notification);
    }

    public function customerReadAll(Request $request): JsonResponse
    {
        return $this->markAllRead($request, InboxNotification::RECIPIENT_CUSTOMER, $this->customer($request)->id);
    }

    public function staffIndex(Request $request): JsonResponse
    {
        return $this->index($request, InboxNotification::RECIPIENT_STAFF, $this->staff($request)->id);
    }

    public function staffRead(Request $request, string $notification): JsonResponse
    {
        return $this->markRead($request, InboxNotification::RECIPIENT_STAFF, $this->staff($request)->id, $notification);
    }

    public function staffReadAll(Request $request): JsonResponse
    {
        return $this->markAllRead($request, InboxNotification::RECIPIENT_STAFF, $this->staff($request)->id);
    }

    /**
     * FR-NTF-05 AC-1: sidebar counters. Each module contributes the counts of
     * its own queues, already scoped to this staff member's permissions.
     */
    public function staffCounters(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $counters = [
            'unread_notifications' => InboxNotification::query()
                ->where('recipient_type', InboxNotification::RECIPIENT_STAFF)
                ->where('recipient_id', $staff->id)->whereNull('read_at')->count(),
        ];

        foreach (app()->tagged('inside.staff_workload_counters') as $counter) {
            if ($counter instanceof StaffWorkloadCounter) {
                $counters += $counter->countsFor($staff);
            }
        }

        return ApiResponse::success($request, ['counters' => (object) $counters]);
    }

    /** FR-NTF-06: operational notifications are always on; marketing can be switched off. */
    public function preferences(Request $request): JsonResponse
    {
        $user = $this->customer($request);

        return ApiResponse::success($request, ['preferences' => $this->preferencePayload($user)]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $data = $request->validate([
            'marketing_enabled' => ['required', 'boolean'],
            'operational_enabled' => ['prohibited'],
        ]);

        $user->forceFill(['marketing_opt_in' => (bool) $data['marketing_enabled']])->save();

        return ApiResponse::success($request, ['preferences' => $this->preferencePayload($user)]);
    }

    /**
     * Registers this installation for push. A token seen before moves to the
     * current account, so a shared device never pushes to a previous user.
     */
    public function registerDevice(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:4096'],
            'platform' => ['required', Rule::in(DeviceToken::PLATFORMS)],
        ]);
        $hash = hash('sha256', $data['token']);

        $device = DeviceToken::query()->where('token_hash', $hash)->first() ?? new DeviceToken;
        $device->forceFill([
            'user_id' => $user->id,
            'platform' => $data['platform'],
            'token_hash' => $hash,
            'token' => $data['token'],
            'last_registered_at' => now(),
            'revoked_at' => null,
        ])->save();

        return ApiResponse::success($request, ['device' => ['id' => $device->id, 'platform' => $device->platform]], 201);
    }

    public function unregisterDevice(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $data = $request->validate(['token' => ['required', 'string', 'max:4096']]);

        DeviceToken::query()->where('user_id', $user->id)->where('token_hash', hash('sha256', $data['token']))
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        return ApiResponse::success($request, ['unregistered' => true]);
    }

    private function index(Request $request, string $recipientType, string $recipientId): JsonResponse
    {
        $filters = $request->validate([
            'unread_only' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $scope = InboxNotification::query()->where('recipient_type', $recipientType)->where('recipient_id', $recipientId);
        $page = (clone $scope)
            ->when($request->boolean('unread_only'), fn ($query) => $query->whereNull('read_at'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20));

        return ApiResponse::success($request, [
            'items' => InboxNotificationResource::collection($page->getCollection())->resolve($request),
            'unread_count' => (clone $scope)->whereNull('read_at')->count(),
            'pagination' => [
                'current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage(),
            ],
        ]);
    }

    private function markRead(Request $request, string $recipientType, string $recipientId, string $notificationId): JsonResponse
    {
        $notification = InboxNotification::query()->where('recipient_type', $recipientType)
            ->where('recipient_id', $recipientId)->whereKey($notificationId)->first();
        // Another recipient's notification is indistinguishable from a missing one.
        abort_if($notification === null, 404);

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return ApiResponse::success($request, ['notification' => (new InboxNotificationResource($notification))->resolve($request)]);
    }

    private function markAllRead(Request $request, string $recipientType, string $recipientId): JsonResponse
    {
        $updated = InboxNotification::query()->where('recipient_type', $recipientType)
            ->where('recipient_id', $recipientId)->whereNull('read_at')->update(['read_at' => now()]);

        return ApiResponse::success($request, ['marked_read' => $updated]);
    }

    /** @return array{marketing_enabled: bool, operational_enabled: true, sms: string} */
    private function preferencePayload(User $user): array
    {
        return ['marketing_enabled' => (bool) $user->marketing_opt_in, 'operational_enabled' => true, 'sms' => 'otp_only'];
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);

        return $user;
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
