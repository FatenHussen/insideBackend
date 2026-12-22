<?php

namespace Modules\Brokerage\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Brokerage\Application\Services\InquiryAccess;
use Modules\Brokerage\Application\Services\InquiryFollowUp;
use Modules\Brokerage\Application\Services\InquirySensitiveReveal;
use Modules\Brokerage\Domain\Exceptions\InquiryException;
use Modules\Brokerage\Http\Requests\CollectionReverseRequest;
use Modules\Brokerage\Http\Requests\CommissionAdjustRequest;
use Modules\Brokerage\Http\Requests\CommissionCollectRequest;
use Modules\Brokerage\Http\Requests\CommissionRecordRequest;
use Modules\Brokerage\Http\Requests\DealRecordRequest;
use Modules\Brokerage\Http\Requests\InquiryAssignRequest;
use Modules\Brokerage\Http\Requests\InquiryIndexRequest;
use Modules\Brokerage\Http\Requests\InquiryNoteRequest;
use Modules\Brokerage\Http\Requests\InquiryStageRequest;
use Modules\Brokerage\Http\Requests\SensitiveRevealRequest;
use Modules\Brokerage\Http\Resources\CommissionResource;
use Modules\Brokerage\Http\Resources\DealResource;
use Modules\Brokerage\Http\Resources\InquiryActivityResource;
use Modules\Brokerage\Http\Resources\StaffInquiryResource;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * UC-39 / FR-ADM-03: the INSIDE team's inquiry queue, follow-up stages, deal,
 * commission and the logged number reveal. Route middleware checks the
 * permission; {@see InquiryAccess} applies the record scope (404 outside it).
 */
final class InquiryAdministrationController extends Controller
{
    public function __construct(
        private InquiryAccess $access,
        private InquiryFollowUp $followUp,
        private InquirySensitiveReveal $reveal,
    ) {}

    public function index(InquiryIndexRequest $request): JsonResponse
    {
        $staff = $this->staff($request);
        $query = $this->access->visibleQuery($staff)->with(['seeker', 'assignedStaff']);

        if ($request->filled('stage')) {
            $query->where('stage', $request->string('stage')->toString());
        }
        if ($request->filled('listing_id')) {
            $query->where('listing_id', $request->string('listing_id')->toString());
        }
        if ($request->input('assignment') === 'mine') {
            $query->where('assigned_staff_id', $staff->id);
        } elseif ($request->input('assignment') === 'unassigned') {
            $query->whereNull('assigned_staff_id');
        }
        if ($request->has('open')) {
            $request->boolean('open')
                ? $query->whereNotIn('stage', BrokerageInquiry::TERMINAL_STAGES)
                : $query->whereIn('stage', BrokerageInquiry::TERMINAL_STAGES);
        }

        $inquiries = $query->orderByDesc('last_contacted_at')->orderByDesc('id')->paginate(PageSize::from($request, 25));
        $inquiries->setCollection($inquiries->getCollection()->map(
            fn (BrokerageInquiry $inquiry): array => (new StaffInquiryResource($inquiry))->resolve($request)
        ));

        return ApiResponse::success($request, ['items' => $inquiries]);
    }

    public function show(Request $request, string $inquiry): JsonResponse
    {
        $record = $this->access->findVisible($this->staff($request), $inquiry);

        return ApiResponse::success($request, ['inquiry' => $this->detail($request, $record)]);
    }

    public function assign(InquiryAssignRequest $request, string $inquiry): JsonResponse
    {
        $staff = $this->staff($request);
        $record = $this->access->findVisible($staff, $inquiry);
        $assignee = StaffUser::query()->find($request->string('staff_id')->toString());
        if (! $assignee instanceof StaffUser) {
            throw InquiryException::assigneeIneligible();
        }

        $note = $request->validated('note');
        $updated = $this->followUp->assign($staff, $record, $assignee, is_string($note) ? $note : null);

        return ApiResponse::success($request, ['inquiry' => $this->detail($request, $updated)]);
    }

    public function changeStage(InquiryStageRequest $request, string $inquiry): JsonResponse
    {
        $staff = $this->staff($request);
        $record = $this->access->findActionable($staff, $inquiry);
        $note = $request->validated('note');
        $reason = $request->validated('reason');

        $updated = $this->followUp->changeStage($staff, $record, $request->string('stage')->toString(),
            is_string($note) ? $note : null, is_string($reason) ? $reason : null);

        return ApiResponse::success($request, ['inquiry' => $this->detail($request, $updated)]);
    }

    public function addNote(InquiryNoteRequest $request, string $inquiry): JsonResponse
    {
        $staff = $this->staff($request);
        $record = $this->access->findActionable($staff, $inquiry);
        $activity = $this->followUp->addNote($staff, $record, $request->string('note')->toString());

        return ApiResponse::success($request, ['activity' => (new InquiryActivityResource($activity))->resolve($request)], 201);
    }

    public function recordDeal(DealRecordRequest $request, string $inquiry): JsonResponse
    {
        $staff = $this->staff($request);
        $record = $this->access->findActionable($staff, $inquiry);
        /** @var array{deal_value: string, currency: string, deal_date: string, note?: string|null} $data */
        $data = $request->validated();

        $deal = $this->followUp->recordDeal($staff, $record, $data);

        return ApiResponse::success($request, [
            'deal' => (new DealResource($deal))->resolve($request),
            'inquiry' => $this->detail($request, $record),
        ], 201);
    }

    public function recordCommission(CommissionRecordRequest $request, string $inquiry): JsonResponse
    {
        $staff = $this->staff($request);
        $record = $this->access->findActionable($staff, $inquiry);

        $commission = $this->followUp->recordCommission($staff, $record,
            $request->string('amount')->toString(), $request->string('currency')->toString());

        return ApiResponse::success($request, ['commission' => (new CommissionResource($commission))->resolve($request)], 201);
    }

    public function collectCommission(CommissionCollectRequest $request, string $inquiry): JsonResponse
    {
        $staff = $this->staff($request);
        $record = $this->access->findActionable($staff, $inquiry);

        $amount = $request->validated('amount');
        $commission = $this->followUp->collectCommission($staff, $record,
            $request->string('collected_at')->toString(), $request->string('method_note')->toString(), null, is_string($amount) ? $amount : null);

        return ApiResponse::success($request, ['commission' => (new CommissionResource($commission))->resolve($request)]);
    }

    /** Correct the commission amount with a reason (commissions.adjust). */
    public function adjustCommission(CommissionAdjustRequest $request, string $inquiry): JsonResponse
    {
        $staff = $this->staff($request);
        $record = $this->access->findActionable($staff, $inquiry);
        $commission = $this->followUp->adjustCommission($staff, $record, $request->string('amount')->toString(), $request->string('reason')->toString());

        return ApiResponse::success($request, ['commission' => (new CommissionResource($commission))->resolve($request)]);
    }

    /** Reverse one recorded collection with a reason (commissions.adjust). */
    public function reverseCollection(CollectionReverseRequest $request, string $inquiry, string $collection): JsonResponse
    {
        $staff = $this->staff($request);
        $record = $this->access->findActionable($staff, $inquiry);
        $commission = $this->followUp->reverseCollection($staff, $record, $collection, $request->string('reason')->toString());

        return ApiResponse::success($request, ['commission' => (new CommissionResource($commission))->resolve($request)]);
    }

    public function revealSeeker(SensitiveRevealRequest $request, string $inquiry): JsonResponse
    {
        $staff = $this->staff($request);
        $record = $this->access->findActionable($staff, $inquiry);
        $phone = $this->reveal->revealSeekerPhone($staff, $record, $request->string('purpose')->toString());

        return $this->revealed($request, $phone);
    }

    public function revealOwner(SensitiveRevealRequest $request, string $inquiry): JsonResponse
    {
        $staff = $this->staff($request);
        $record = $this->access->findActionable($staff, $inquiry);
        $phone = $this->reveal->revealOwnerPhone($staff, $record, $request->string('purpose')->toString());

        return $this->revealed($request, $phone);
    }

    private function revealed(Request $request, string $phone): JsonResponse
    {
        $response = ApiResponse::success($request, ['phone' => $phone]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /** @return array<string, mixed> */
    private function detail(Request $request, BrokerageInquiry $inquiry): array
    {
        $inquiry = $inquiry->fresh(['seeker', 'assignedStaff', 'deal', 'commission', 'activities']) ?? $inquiry;
        $listing = Listing::query()->find($inquiry->listing_id);
        $owner = $listing instanceof Listing ? User::query()->find($listing->owner_user_id) : null;

        return (new StaffInquiryResource($inquiry))->withOwner($owner)->resolve($request);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
