<?php

namespace Modules\Brokerage\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Brokerage\Application\Services\InquiryIntake;
use Modules\Brokerage\Http\Requests\InquiryContactRequest;
use Modules\Brokerage\Http\Resources\SeekerInquiryResource;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/**
 * FR-SRCH-06 / UC-09 for the signed-in seeker: contact the INSIDE team about
 * an owner listing, and read back their own inquiries.
 */
final class SeekerInquiryController extends Controller
{
    public function __construct(private InquiryIntake $intake) {}

    /**
     * Records the inquiry (or a recontact on the open one) and returns the
     * INSIDE team contact. The owner's identity never appears in the response.
     */
    public function store(InquiryContactRequest $request): JsonResponse
    {
        $user = $this->customer($request);
        /** @var array{listing_id: string, channel: string} $data */
        $data = $request->validated();

        $result = $this->intake->contact($user, $data['listing_id'], $data['channel']);
        $inquiry = $result['inquiry']->load('assignedStaff');

        return ApiResponse::success($request, [
            'inquiry' => (new SeekerInquiryResource($inquiry))->resolve($request),
            'recontact' => $result['recontact'],
            'contact' => $this->insideContact($inquiry, $data['channel'], $user->preferred_language),
        ], $result['recontact'] ? 200 : 201);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->customer($request);

        $inquiries = BrokerageInquiry::query()
            ->where('seeker_user_id', $user->id)
            ->with('assignedStaff')
            ->orderByDesc('last_contacted_at')
            ->paginate(25);

        // The same items + pagination shape as every other mobile list.
        return ApiResponse::success($request, [
            'items' => $inquiries->getCollection()
                ->map(fn (BrokerageInquiry $inquiry): array => (new SeekerInquiryResource($inquiry))->resolve($request))
                ->values()->all(),
            'pagination' => [
                'current_page' => $inquiries->currentPage(),
                'per_page' => $inquiries->perPage(),
                'total' => $inquiries->total(),
                'last_page' => $inquiries->lastPage(),
            ],
        ]);
    }

    /**
     * The INSIDE team contact for owner listings. Unset numbers stay null so
     * the app hides the button; no number is ever invented. The prefilled
     * WhatsApp message carries the listing reference (UC-09 step 6).
     *
     * @return array{channel: string, phone: string|null, whatsapp: string|null, whatsapp_message: string, whatsapp_url: string|null}
     */
    private function insideContact(BrokerageInquiry $inquiry, string $channel, string $language): array
    {
        $phone = config('inside.contact.phone');
        $whatsapp = config('inside.contact.whatsapp');
        $phone = is_string($phone) && trim($phone) !== '' ? trim($phone) : null;
        $whatsapp = is_string($whatsapp) && trim($whatsapp) !== '' ? trim($whatsapp) : null;

        $message = $language === 'en'
            ? 'Hello, I would like to ask about listing '.$inquiry->listing_reference.' on INSIDE.'
            : 'مرحبًا، أود الاستفسار عن العقار رقم '.$inquiry->listing_reference.' على تطبيق Inside.';
        $digits = $whatsapp === null ? '' : (string) preg_replace('/\D+/', '', $whatsapp);

        return [
            'channel' => $channel,
            'phone' => $phone,
            'whatsapp' => $whatsapp,
            'whatsapp_message' => $message,
            'whatsapp_url' => $digits === '' ? null : 'https://wa.me/'.$digits.'?text='.rawurlencode($message),
        ];
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
