<?php

namespace Modules\Notifications\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Notifications\Application\Services\CampaignService;
use Modules\Notifications\Domain\Exceptions\NotificationException;
use Modules\Notifications\Http\Requests\CampaignRequest;
use Modules\Notifications\Http\Resources\CampaignResource;
use Modules\Notifications\Infrastructure\Persistence\Models\NotificationCampaign;

/** FR-ADM-09 targeted notifications: draft, preview, send now or schedule, statistics. */
final class CampaignController extends Controller
{
    public function __construct(private CampaignService $campaigns, private AuditRecorder $audit) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['status' => ['sometimes', Rule::in(['draft', 'scheduled', 'sending', 'sent', 'cancelled'])]]);
        $page = NotificationCampaign::query()
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->latest('created_at')->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            'items' => CampaignResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, NotificationCampaign $campaign): JsonResponse
    {
        return ApiResponse::success($request, ['campaign' => (new CampaignResource($campaign))->resolve($request)]);
    }

    public function store(CampaignRequest $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validated();

        $campaign = NotificationCampaign::query()->create([
            'category' => $data['category'],
            'title_ar' => $data['title_ar'], 'title_en' => $data['title_en'],
            'body_ar' => $data['body_ar'], 'body_en' => $data['body_en'],
            'audience' => $data['audience'] ?? [],
            'deep_link' => $data['deep_link'] ?? null,
            'status' => NotificationCampaign::STATUS_DRAFT,
            'created_by' => $staff->id,
        ]);
        $this->audit->record('campaign.created', $staff, 'notification_campaign', $campaign->id, ['category' => $campaign->category]);

        return ApiResponse::success($request, ['campaign' => (new CampaignResource($campaign->refresh()))->resolve($request)], 201);
    }

    public function update(CampaignRequest $request, NotificationCampaign $campaign): JsonResponse
    {
        $staff = $this->staff($request);
        if ($campaign->status !== NotificationCampaign::STATUS_DRAFT) {
            throw NotificationException::campaignNotDraft();
        }

        $campaign->forceFill($request->validated())->save();
        $this->audit->record('campaign.updated', $staff, 'notification_campaign', $campaign->id);

        return ApiResponse::success($request, ['campaign' => (new CampaignResource($campaign))->resolve($request)]);
    }

    /** FR-ADM-09 AC-1: the number of customers this segment would reach now. */
    public function preview(Request $request): JsonResponse
    {
        $this->staff($request);
        $data = $request->validate(['category' => ['required', Rule::in(['marketing', 'operational'])], ...CampaignRequest::audienceRules()]);

        return ApiResponse::success($request, ['recipients_count' => $this->campaigns->previewCount($data['audience'] ?? [], $data['category'])]);
    }

    /** Send now, or schedule for later when `scheduled_at` is given. */
    public function send(Request $request, NotificationCampaign $campaign): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate(['scheduled_at' => ['sometimes', 'nullable', 'date', 'after:now']]);
        $at = isset($data['scheduled_at']) ? CarbonImmutable::parse($data['scheduled_at']) : null;

        $scheduled = $this->campaigns->schedule($campaign, $staff, $at);
        $this->audit->record('campaign.scheduled', $staff, 'notification_campaign', $scheduled->id, [
            'scheduled_at' => $scheduled->scheduled_at?->toISOString(),
            'immediate' => $at === null,
        ]);

        if ($at === null) {
            $this->campaigns->dispatch($scheduled);
        }

        return ApiResponse::success($request, ['campaign' => (new CampaignResource($scheduled->refresh()))->resolve($request)]);
    }

    public function cancel(Request $request, NotificationCampaign $campaign): JsonResponse
    {
        $staff = $this->staff($request);
        $cancelled = $this->campaigns->cancel($campaign);
        $this->audit->record('campaign.cancelled', $staff, 'notification_campaign', $cancelled->id);

        return ApiResponse::success($request, ['campaign' => (new CampaignResource($cancelled))->resolve($request)]);
    }

    /**
     * Removes a draft, or a campaign cancelled before it started sending, so
     * abandoned drafts leave the list. A campaign that reached anyone stays,
     * with its statistics. The audit log keeps what was deleted.
     */
    public function destroy(Request $request, NotificationCampaign $campaign): JsonResponse
    {
        $staff = $this->staff($request);
        DB::transaction(function () use ($staff, $campaign): void {
            $locked = NotificationCampaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            $neverSent = $locked->dispatch_started_at === null && $locked->sent_at === null;
            if (! $neverSent || ! in_array($locked->status, [NotificationCampaign::STATUS_DRAFT, NotificationCampaign::STATUS_CANCELLED], true)) {
                throw NotificationException::campaignNotDeletable();
            }
            $this->audit->record('campaign.deleted', $staff, 'notification_campaign', $locked->id, ['status' => $locked->status],
                ['category' => $locked->category, 'title_ar' => $locked->title_ar, 'title_en' => $locked->title_en, 'audience' => $locked->audience]);
            $locked->delete();
        });

        return ApiResponse::success($request, ['deleted' => true]);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
