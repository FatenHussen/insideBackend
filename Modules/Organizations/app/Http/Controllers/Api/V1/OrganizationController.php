<?php

namespace Modules\Organizations\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use App\Shared\Http\ApiResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Application\Services\PhoneNormalizer;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Domain\Exceptions\OrganizationException;
use Modules\Organizations\Http\Resources\OrganizationResource;
use Modules\Organizations\Http\Resources\VerificationRequestResource;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationDocument;
use Modules\Organizations\Infrastructure\Persistence\Models\VerificationRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class OrganizationController extends Controller
{
    /** @var array<string, array{0: string, 1: string}> upload field => [path column, storage directory] */
    private const IMAGES = ['logo' => ['logo_path', 'organization-logos'], 'cover' => ['cover_path', 'organization-covers']];

    public function __construct(
        private AuditRecorder $audit,
        private PhoneNormalizer $phoneNormalizer,
        private NotificationDispatcher $notifications,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $data = $this->profileData($request, true);
        /** Onboarding may leave the contact numbers out; the owner's verified phone is used until they are set. */
        $data['contact_numbers'] ??= [$user->phone];
        $this->assertRegistrationAvailable($data['commercial_registration_hash'] ?? null);
        try {
            $organization = DB::transaction(function () use ($user, $data): Organization {
                if (Organization::where('owner_user_id', $user->id)->exists()) {
                    throw OrganizationException::alreadyRegistered();
                }
                unset($data['logo'], $data['cover']);
                $organization = (new Organization)->forceFill($data + [
                    'owner_user_id' => $user->id, 'slug' => Str::slug($data['commercial_name']).'-'.Str::lower(Str::random(8)),
                    'verification_status' => 'draft', 'account_status' => 'active',
                ]);
                $organization->save();
                DB::table('organization_capabilities')->insert(['id' => (string) Str::uuid(), 'organization_id' => $organization->id, 'type' => 'real_estate_office', 'status' => 'inactive', 'created_at' => now(), 'updated_at' => now()]);
                $this->audit->record('organization.registered', $user, 'organization', (string) $organization->id);

                return $organization;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['commercial_registration_number' => 'The organization or commercial registration is already in use.']);
        }
        $this->storeImages($request, $organization);

        return ApiResponse::success($request, ['organization' => (new OrganizationResource($organization->refresh()))->forOwner()->resolve($request)], 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $organization = Organization::where('owner_user_id', $this->customer($request)->id)->firstOrFail();

        return ApiResponse::success($request, ['organization' => (new OrganizationResource($organization))->forOwner()->resolve($request)]);
    }

    public function update(Request $request, Organization $organization): JsonResponse
    {
        $user = $this->customer($request);
        abort_unless($organization->owner_user_id === $user->id, 404);
        if ($organization->account_status !== 'active') {
            throw OrganizationException::suspended();
        }
        if (! in_array($organization->verification_status, ['draft', 'rejected', 'changes_requested'], true)) {
            throw OrganizationException::notEditable($organization->verification_status);
        }
        $data = $this->profileData($request, false);
        $this->assertRegistrationAvailable($data['commercial_registration_hash'] ?? null, $organization->id);
        try {
            DB::transaction(function () use ($user, $organization, $data): void {
                $locked = Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
                abort_unless($locked->owner_user_id === $user->id, 404);
                unset($data['logo'], $data['cover']);
                $locked->fill($data);
                $locked->profile_version++;
                $locked->save();
                $this->audit->record('organization.profile_updated', $user, 'organization', (string) $locked->id);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['commercial_registration_number' => 'This commercial registration is already in use.']);
        }
        $this->storeImages($request, $organization);

        return $this->mine($request);
    }

    public function uploadDocument(Request $request, Organization $organization): JsonResponse
    {
        $user = $this->customer($request);
        abort_unless($organization->owner_user_id === $user->id, 404);
        if ($organization->account_status !== 'active') {
            throw OrganizationException::suspended();
        }
        if (! in_array($organization->verification_status, ['draft', 'rejected', 'changes_requested'], true)) {
            throw OrganizationException::notEditable($organization->verification_status);
        }
        $data = $request->validate(['document_type' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_-]+$/'], 'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:8192']]);
        $file = $request->file('document');
        $path = $file->store('organization-documents/'.$organization->id, 'local');
        try {
            $document = DB::transaction(function () use ($user, $organization, $data, $file, $path): OrganizationDocument {
                $current = OrganizationDocument::where('organization_id', $organization->id)->where('document_type', $data['document_type'])->whereNull('replaced_at')->lockForUpdate()->first();
                $version = $current === null ? 1 : $current->version + 1;
                $document = OrganizationDocument::create(['organization_id' => $organization->id, 'document_type' => $data['document_type'], 'disk' => 'local', 'path' => $path, 'original_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType() ?? 'application/octet-stream', 'size_bytes' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()), 'version' => $version, 'replaces_document_id' => $current === null ? null : $current->id]);
                $current?->forceFill(['replaced_at' => now()])->save();
                $this->audit->record($current ? 'organization.document_replaced' : 'organization.document_uploaded', $user, 'organization_document', (string) $document->id, ['document_type' => $data['document_type'], 'version' => $version]);

                return $document;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return ApiResponse::success($request, ['document' => $document], 201);
    }

    public function submit(Request $request, Organization $organization): JsonResponse
    {
        $user = $this->customer($request);
        abort_unless($organization->owner_user_id === $user->id, 404);
        $verification = DB::transaction(function () use ($user, $organization): VerificationRequest {
            $locked = Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            if ($locked->account_status !== 'active') {
                throw OrganizationException::suspended();
            }
            if (! in_array($locked->verification_status, ['draft', 'rejected', 'changes_requested'], true)) {
                throw OrganizationException::notEditable($locked->verification_status);
            }
            if ($locked->commercial_registration_hash === null) {
                throw OrganizationException::registrationNumberRequired();
            }
            $documents = OrganizationDocument::where('organization_id', $locked->id)->whereNull('replaced_at')->get();
            if ($documents->where('document_type', 'commercial_registration')->isEmpty()) {
                throw ValidationException::withMessages(['documents' => 'A current commercial registration or license document is required.']);
            }
            $version = ((int) VerificationRequest::where('organization_id', $locked->id)->max('submission_version')) + 1;
            $documentVersions = [];
            foreach ($documents as $document) {
                $documentVersions[$document->id] = $document->version;
            }
            $verification = VerificationRequest::create(['organization_id' => $locked->id, 'submission_version' => $version, 'profile_version' => $locked->profile_version, 'document_versions' => $documentVersions, 'status' => 'pending', 'submitted_at' => now()]);
            $locked->forceFill(['verification_status' => 'pending'])->save();
            $this->audit->record('organization.verification_submitted', $user, 'organization_verification_request', (string) $verification->id, ['submission_version' => $version]);

            return $verification;
        });

        return ApiResponse::success($request, ['verification' => $this->ownerVerification($request, $verification)], 202);
    }

    public function verification(Request $request, Organization $organization): JsonResponse
    {
        abort_unless($organization->owner_user_id === $this->customer($request)->id, 404);

        $latest = VerificationRequest::where('organization_id', $organization->id)->latest('submission_version')->first();

        return ApiResponse::success($request, ['verification' => $latest === null ? null : $this->ownerVerification($request, $latest)]);
    }

    public function publicShow(Request $request, Organization $organization): JsonResponse
    {
        abort_unless($organization->account_status === 'active' && $organization->verification_status === 'verified', 404);

        return ApiResponse::success($request, ['organization' => (new OrganizationResource($organization))->resolve($request)]);
    }

    public function logo(Organization $organization): StreamedResponse
    {
        return $this->publicImage($organization, $organization->logo_path);
    }

    public function cover(Organization $organization): StreamedResponse
    {
        return $this->publicImage($organization, $organization->cover_path);
    }

    /** The owner sees the uploaded logo during onboarding, before the office is verified. */
    public function ownerLogo(Request $request, Organization $organization): StreamedResponse
    {
        return $this->ownerImage($request, $organization, $organization->logo_path);
    }

    public function ownerCover(Request $request, Organization $organization): StreamedResponse
    {
        return $this->ownerImage($request, $organization, $organization->cover_path);
    }

    public function document(Request $request, OrganizationDocument $document): StreamedResponse
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);
        DB::table('sensitive_access_logs')->insert(['id' => (string) Str::uuid(), 'actor_type' => $staff->getMorphClass(), 'actor_id' => $staff->id, 'target_type' => 'organization_document', 'target_id' => $document->id, 'field' => 'file', 'purpose' => 'organization verification review', 'request_id' => ApiResponse::requestId($request), 'metadata' => '{}', 'occurred_at' => now()]);
        $this->audit->record('organization.document_accessed', $staff, 'organization_document', $document->id);

        return Storage::disk($document->disk)->response($document->path, $document->original_name, ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function decide(Request $request, VerificationRequest $verification): JsonResponse
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected', 'changes_requested'])], 'reason' => [Rule::requiredIf($request->input('decision') !== 'approved'), 'nullable', 'string', 'min:3', 'max:2000']]);
        $permission = $data['decision'] === 'approved' ? 'organizations.approve' : 'organizations.reject';
        abort_unless($staff->can($permission), 403);
        $result = DB::transaction(function () use ($staff, $verification, $data): VerificationRequest {
            $locked = VerificationRequest::whereKey($verification->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== VerificationRequest::STATUS_PENDING) {
                throw OrganizationException::verificationAlreadyDecided();
            }
            // FR-ADM-01 AC-4: a request another reviewer has open is theirs to decide.
            if ($locked->hasLiveClaim() && $locked->locked_by !== $staff->id) {
                throw OrganizationException::verificationLocked();
            }
            $organization = Organization::whereKey($locked->organization_id)->lockForUpdate()->firstOrFail();
            if ($organization->profile_version !== $locked->profile_version) {
                throw OrganizationException::verificationProfileChanged();
            }
            $locked->forceFill(['status' => $data['decision'], 'locked_by' => $staff->id, 'locked_at' => now(), 'decided_at' => now()])->save();
            DB::table('organization_verification_decisions')->insert(['id' => (string) Str::uuid(), 'verification_request_id' => $locked->id, 'reviewer_id' => $staff->id, 'decision' => $data['decision'], 'reason' => $data['reason'] ?? null, 'submission_version' => $locked->submission_version, 'created_at' => now(), 'updated_at' => now()]);
            $status = $data['decision'] === 'approved' ? 'verified' : $data['decision'];
            $organizationStatusBefore = $organization->verification_status;
            $organization->forceFill(['verification_status' => $status, 'verified_at' => $status === 'verified' ? now() : null])->save();
            DB::table('organization_capabilities')->where('organization_id', $organization->id)->where('type', 'real_estate_office')->update(['status' => $status === 'verified' ? 'active' : 'inactive', 'updated_at' => now()]);
            $this->audit->record('organization.verification_decided', $staff, 'organization_verification_request', $locked->id,
                ['decision' => $data['decision'], 'reason' => $data['reason'] ?? null, 'submission_version' => $locked->submission_version, 'organization_id' => $organization->id],
                ['status' => 'pending', 'organization_verification_status' => $organizationStatusBefore],
                ['status' => $locked->status, 'organization_verification_status' => $status]);

            return $locked;
        }, 3);

        $this->notifyOwnerOfDecision($result, $data['decision'], $data['reason'] ?? null);

        $decision = DB::table('organization_verification_decisions')->where('verification_request_id', $result->id)->first();

        // The same shape as the staff verification view (DASHBOARD_API §11).
        return ApiResponse::success($request, ['verification' => [
            ...(new VerificationRequestResource($result))->resolve($request),
            ...VerificationRequestResource::reviewState($result, $staff),
            'decision' => VerificationRequestResource::decision($decision),
        ]]);
    }

    /**
     * The owner's view of a verification request: the reviewer's identity and
     * lock state stay internal, while the reason for a rejection or a change
     * request is returned so the office knows what to correct.
     *
     * @return array<string, mixed>
     */
    private function ownerVerification(Request $request, VerificationRequest $verification): array
    {
        $reason = DB::table('organization_verification_decisions')
            ->where('verification_request_id', $verification->id)
            ->latest('created_at')
            ->value('reason');

        return (new VerificationRequestResource($verification))->resolve($request) + ['decision_reason' => $reason];
    }

    /** FR-NTF-03: the office learns the verification outcome without polling. */
    private function notifyOwnerOfDecision(VerificationRequest $verification, string $decision, ?string $reason): void
    {
        $organization = Organization::query()->findOrFail($verification->organization_id);

        $this->notifications->toCustomer($organization->owner_user_id, 'organization.verification_'.$decision, [
            'target_id' => $organization->id,
            'commercial_name' => $organization->commercial_name,
            'reason' => $reason,
        ], 'organization.verification:'.$verification->id);
    }

    /**
     * The commercial registration number may wait until verification, so it is
     * optional here; when given, its hash is stored for the uniqueness check
     * and a null number keeps a null hash.
     *
     * @return array<string, mixed>
     */
    private function profileData(Request $request, bool $creating): array
    {
        $image = ['sometimes', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
        $data = $request->validate([
            'commercial_name' => [$creating ? 'required' : 'sometimes', 'string', 'min:2', 'max:200'],
            'commercial_registration_number' => ['sometimes', 'nullable', 'string', 'min:2', 'max:200'],
            'address' => [$creating ? 'required' : 'sometimes', 'string', 'max:1000'],
            'contact_numbers' => ['sometimes', 'array', 'min:1', 'max:5'], 'contact_numbers.*' => ['string', 'max:40'],
            'region_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('catalog_regions', 'id')->where('is_active', true)],
            'whatsapp_number' => ['sometimes', 'nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:5000'], 'logo' => $image, 'cover' => $image,
            'verification_status' => ['prohibited'], 'account_status' => ['prohibited'], 'owner_user_id' => ['prohibited'],
        ]);
        if (isset($data['contact_numbers'])) {
            $data['contact_numbers'] = array_map(fn (string $phone): string => $this->phoneNormalizer->normalize($phone), $data['contact_numbers']);
        }
        if (isset($data['whatsapp_number'])) {
            $data['whatsapp_number'] = $this->normalizeWhatsApp($data['whatsapp_number']);
        }
        if (array_key_exists('commercial_registration_number', $data)) {
            $data['commercial_registration_hash'] = $data['commercial_registration_number'] === null
                ? null
                : hash('sha256', $this->normalizeRegistration($data['commercial_registration_number']));
        }

        return $data;
    }

    private function normalizeWhatsApp(string $value): string
    {
        try {
            return $this->phoneNormalizer->normalize($value);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['whatsapp_number' => 'A valid international phone number is required.']);
        }
    }

    private function normalizeRegistration(string $value): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', ' ', trim($value)));
    }

    /** Offices without a registration number yet never collide with each other. */
    private function assertRegistrationAvailable(?string $registrationHash, ?string $ignoredOrganizationId = null): void
    {
        if ($registrationHash === null) {
            return;
        }
        $taken = Organization::where('commercial_registration_hash', $registrationHash)
            ->when($ignoredOrganizationId !== null, fn ($query) => $query->whereKeyNot($ignoredOrganizationId))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['commercial_registration_number' => 'This commercial registration is already in use.']);
        }
    }

    /** Logo and cover follow the same upload rules and are kept on the public disk. */
    private function storeImages(Request $request, Organization $organization): void
    {
        foreach (self::IMAGES as $input => [$column, $directory]) {
            if ($request->hasFile($input)) {
                $organization->forceFill([$column => $request->file($input)->store($directory.'/'.$organization->id, 'public')]);
            }
        }
        if ($organization->isDirty()) {
            $organization->save();
        }
    }

    /** Public images follow the public office page: active and verified offices only. */
    private function publicImage(Organization $organization, ?string $path): StreamedResponse
    {
        abort_unless($organization->account_status === 'active' && $organization->verification_status === 'verified', 404);

        return $this->image($path, ['X-Content-Type-Options' => 'nosniff']);
    }

    private function ownerImage(Request $request, Organization $organization, ?string $path): StreamedResponse
    {
        abort_unless($organization->owner_user_id === $this->customer($request)->id, 404);

        return $this->image($path, ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @param array<string, string> $headers */
    private function image(?string $path, array $headers): StreamedResponse
    {
        abort_unless(is_string($path) && $path !== '' && Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, headers: $headers);
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);

        return $user;
    }
}
