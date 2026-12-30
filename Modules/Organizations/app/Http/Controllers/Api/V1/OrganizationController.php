<?php

namespace Modules\Organizations\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use App\Shared\Contracts\OrganizationEntitlementParticipant;
use App\Shared\Http\ApiResponse;
use Illuminate\Database\Eloquent\Collection;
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
use Modules\Organizations\Http\Resources\OrganizationDocumentResource;
use Modules\Organizations\Http\Resources\OrganizationResource;
use Modules\Organizations\Http\Resources\StaffOrganizationResource;
use Modules\Organizations\Http\Resources\VerificationRequestResource;
use Modules\Organizations\Infrastructure\Persistence\Models\DocumentRequirement;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationDocument;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationProfileChange;
use Modules\Organizations\Infrastructure\Persistence\Models\VerificationRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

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
        $type = $data['type'] ?? OrganizationCapability::TYPE_OFFICE;
        unset($data['type']);
        if (isset($data['past_projects_count']) && $type !== OrganizationCapability::TYPE_DEVELOPER) {
            throw ValidationException::withMessages(['past_projects_count' => 'Only a property developer records past projects.']);
        }
        /** Onboarding may leave the contact numbers out; the owner's verified phone is used until they are set. */
        $data['contact_numbers'] ??= [$user->phone];
        $this->assertRegistrationAvailable($data['commercial_registration_hash'] ?? null);
        try {
            $organization = DB::transaction(function () use ($user, $data, $type): Organization {
                if (Organization::where('owner_user_id', $user->id)->exists()) {
                    throw OrganizationException::alreadyRegistered();
                }
                unset($data['logo'], $data['cover']);
                $organization = (new Organization)->forceFill($data + [
                    'owner_user_id' => $user->id, 'slug' => Str::slug($data['commercial_name']).'-'.Str::lower(Str::random(8)),
                    'verification_status' => 'draft', 'account_status' => 'active',
                ]);
                $organization->save();
                DB::table('organization_capabilities')->insert(['id' => (string) Str::uuid(), 'organization_id' => $organization->id, 'type' => $type, 'status' => OrganizationCapability::STATUS_INACTIVE, 'created_at' => now(), 'updated_at' => now()]);
                $this->recordAccountType($user, $type);
                $this->audit->record('organization.registered', $user, 'organization', (string) $organization->id, ['type' => $type]);

                return $organization;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['commercial_registration_number' => 'The organization or commercial registration is already in use.']);
        }
        $this->storeImages($request, $organization);

        return ApiResponse::success($request, ['organization' => (new OrganizationResource($organization->refresh()))->forOwner()->resolve($request)], 201);
    }

    /**
     * Dashboard «إضافة مكتب عقاري»: the team registers a real estate office
     * for an existing customer account and verifies it in the same step. The
     * owner keeps the account they signed up with, so they accepted the
     * privacy policy and terms themselves. The verification is recorded as an
     * approved request decided by the staff member, with `note` (what the
     * team checked) as its reason, so the office history reads like any
     * other. A package is activated afterwards from the subscriptions screen.
     */
    public function staffStore(Request $request): JsonResponse
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);
        $staffData = $request->validate([
            'owner_user_id' => ['required', 'uuid', Rule::exists('identity_users', 'id')->where('status', 'active')],
            'note' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $data = $this->profileData($request, true, true);
        unset($data['owner_user_id']);
        $owner = User::query()->findOrFail($staffData['owner_user_id']);
        $data['contact_numbers'] ??= [$owner->phone];
        $this->assertRegistrationAvailable($data['commercial_registration_hash'] ?? null);
        try {
            [$organization, $verification] = DB::transaction(function () use ($staff, $owner, $data, $staffData): array {
                if (Organization::where('owner_user_id', $owner->id)->exists()) {
                    throw OrganizationException::alreadyRegistered();
                }
                unset($data['logo'], $data['cover']);
                $organization = (new Organization)->forceFill($data + [
                    'owner_user_id' => $owner->id, 'slug' => Str::slug($data['commercial_name']).'-'.Str::lower(Str::random(8)),
                    'verification_status' => 'verified', 'verified_at' => now(), 'account_status' => 'active',
                ]);
                $organization->save();
                $organization->refresh();
                DB::table('organization_capabilities')->insert(['id' => (string) Str::uuid(), 'organization_id' => $organization->id, 'type' => OrganizationCapability::TYPE_OFFICE, 'status' => OrganizationCapability::STATUS_ACTIVE, 'created_at' => now(), 'updated_at' => now()]);
                $this->recordAccountType($owner, OrganizationCapability::TYPE_OFFICE);
                $verification = VerificationRequest::create([
                    'organization_id' => $organization->id, 'submission_version' => 1, 'profile_version' => $organization->profile_version,
                    'document_versions' => [], 'status' => 'approved', 'locked_by' => $staff->id, 'locked_at' => now(),
                    'submitted_at' => now(), 'decided_at' => now(),
                ]);
                DB::table('organization_verification_decisions')->insert(['id' => (string) Str::uuid(), 'verification_request_id' => $verification->id, 'reviewer_id' => $staff->id, 'decision' => 'approved', 'reason' => $staffData['note'], 'submission_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
                $this->audit->record('organization.created_by_staff', $staff, 'organization', (string) $organization->id, [
                    'owner_user_id' => $owner->id, 'type' => OrganizationCapability::TYPE_OFFICE, 'note' => $staffData['note'],
                    'commercial_registration_recorded' => isset($data['commercial_registration_hash']),
                ]);

                return [$organization, $verification];
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['commercial_registration_number' => 'The organization or commercial registration is already in use.']);
        }
        $this->storeImages($request, $organization);
        $this->notifyOwnerOfDecision($verification, 'approved', null);

        return ApiResponse::success($request, ['organization' => (new StaffOrganizationResource($organization->refresh()))->resolve($request)], 201);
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
        if ($request->has('past_projects_count') && ! in_array(OrganizationCapability::TYPE_DEVELOPER, $this->capabilityTypes($organization), true)) {
            throw ValidationException::withMessages(['past_projects_count' => 'Only a property developer records past projects.']);
        }
        if ($organization->verification_status === 'verified') {
            return $this->updateVerified($request, $user, $organization);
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

    /**
     * «تعديل صفحة المكتب» (Figma 1:16180) for a verified office: the page
     * changes at once, while a new name or registration number waits for a
     * reviewer («تغيير الاسم بيمر بمراجعة فريق Inside») and the old one stays
     * public until then. A newer request replaces an open one.
     */
    private function updateVerified(Request $request, User $user, Organization $organization): JsonResponse
    {
        $data = $this->profileData($request, false);
        $requested = [];
        foreach (OrganizationProfileChange::REVIEWED_FIELDS as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== $organization->{$field}) {
                $requested[$field] = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
            }
        }
        if (isset($requested['commercial_registration_number'])) {
            $this->assertRegistrationAvailable(Organization::registrationHash($requested['commercial_registration_number']), $organization->id);
        }
        $immediate = array_diff_key($data, array_flip([...OrganizationProfileChange::REVIEWED_FIELDS, 'commercial_registration_hash', 'logo', 'cover']));

        DB::transaction(function () use ($user, $organization, $immediate, $requested): void {
            $locked = Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            if ($immediate !== []) {
                $locked->fill($immediate);
                $locked->profile_version++;
                $locked->save();
                $this->audit->record('organization.profile_updated', $user, 'organization', (string) $locked->id, ['changed_fields' => array_keys($immediate)]);
            }
            if ($requested !== []) {
                OrganizationProfileChange::query()->where('organization_id', $locked->id)->where('status', OrganizationProfileChange::STATUS_PENDING)
                    ->update(['status' => OrganizationProfileChange::STATUS_SUPERSEDED, 'updated_at' => now()]);
                $change = OrganizationProfileChange::query()->create([
                    'organization_id' => $locked->id, 'requested_by' => $user->id, 'changes' => $requested,
                    'status' => OrganizationProfileChange::STATUS_PENDING,
                ]);
                $this->audit->record('organization.profile_change_requested', $user, 'organization_profile_change', $change->id, ['fields' => array_keys($requested)]);
            }
        });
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
        $this->assertOfficeReview($organization);
        if (! in_array($organization->verification_status, ['draft', 'rejected', 'changes_requested'], true)) {
            throw OrganizationException::notEditable($organization->verification_status);
        }
        $data = $request->validate(['document_type' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_-]+$/'], 'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:8192']]);
        $requirement = $this->officeRequirements()->firstWhere('code', $data['document_type']) ?? throw OrganizationException::documentTypeUnknown();
        $file = $request->file('document');
        $path = $file->store('organization-documents/'.$organization->id, 'local');
        try {
            $document = DB::transaction(function () use ($user, $organization, $data, $requirement, $file, $path): OrganizationDocument {
                $current = OrganizationDocument::where('organization_id', $organization->id)->where('document_type', $data['document_type'])->whereNull('replaced_at')->lockForUpdate()->first();
                $version = $current === null ? 1 : $current->version + 1;
                $document = OrganizationDocument::create(['organization_id' => $organization->id, 'requirement_id' => $requirement->id, 'document_type' => $data['document_type'], 'disk' => 'local', 'path' => $path, 'original_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType() ?? 'application/octet-stream', 'size_bytes' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()), 'version' => $version, 'replaces_document_id' => $current === null ? null : $current->id]);
                $current?->forceFill(['replaced_at' => now()])->save();
                $this->audit->record($current ? 'organization.document_replaced' : 'organization.document_uploaded', $user, 'organization_document', (string) $document->id, ['document_type' => $data['document_type'], 'version' => $version]);

                return $document;
            });
        } catch (Throwable $exception) {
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
            $this->assertOfficeReview($locked);
            if (! in_array($locked->verification_status, ['draft', 'rejected', 'changes_requested'], true)) {
                throw OrganizationException::notEditable($locked->verification_status);
            }
            $documents = OrganizationDocument::where('organization_id', $locked->id)->whereNull('replaced_at')->get();
            $missing = $this->officeRequirements()->where('is_required', true)
                ->reject(fn (DocumentRequirement $requirement): bool => $documents->contains('document_type', $requirement->code))
                ->pluck('code')->values()->all();
            if ($missing !== []) {
                throw OrganizationException::documentsMissing($missing);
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

    /**
     * The owner's documents screen: what the office must upload, and the
     * current file for each, in any verification or account state.
     */
    public function documents(Request $request, Organization $organization): JsonResponse
    {
        abort_unless($organization->owner_user_id === $this->customer($request)->id, 404);

        $documents = OrganizationDocument::query()->where('organization_id', $organization->id)->whereNull('replaced_at')
            ->orderBy('document_type')->get();
        $requirements = $this->isOffice($this->capabilityTypes($organization)) ? $this->officeRequirements() : collect();

        return ApiResponse::success($request, [
            'requirements' => $requirements->map(fn (DocumentRequirement $requirement): array => [
                'code' => $requirement->code,
                'name' => ['ar' => $requirement->name_ar, 'en' => $requirement->name_en],
                'is_required' => $requirement->is_required,
                'document_id' => $documents->firstWhere('document_type', $requirement->code)?->id,
            ])->values()->all(),
            'documents' => OrganizationDocumentResource::collection($documents)->resolve($request),
        ]);
    }

    public function publicShow(Request $request, Organization $organization): JsonResponse
    {
        abort_unless($this->isPublic($organization), 404);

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
        $subject = Organization::query()->findOrFail($verification->organization_id);
        $approving = $request->input('decision') === 'approved';
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'changes_requested'])],
            'reason' => [Rule::requiredIf(! $approving), 'nullable', 'string', 'min:3', 'max:2000'],
            /**
             * The office does not type it. The reviewer may record it from the
             * evidence when approving; an office working under a licence or a
             * contract has none, so it stays optional.
             */
            'commercial_registration_number' => ['sometimes', 'nullable', 'string', 'min:2', 'max:200'],
        ]);
        $permission = $data['decision'] === 'approved' ? 'organizations.approve' : 'organizations.reject';
        abort_unless($staff->can($permission), 403);
        $registration = null;
        if ($data['decision'] === 'approved' && isset($data['commercial_registration_number'])) {
            $registration = ['commercial_registration_number' => trim($data['commercial_registration_number']), 'commercial_registration_hash' => Organization::registrationHash($data['commercial_registration_number'])];
            $this->assertRegistrationAvailable($registration['commercial_registration_hash'], $subject->id);
        }
        try {
            $result = $this->decideVerification($staff, $verification, $data['decision'], $data['reason'] ?? null, $registration);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['commercial_registration_number' => 'This commercial registration is already in use.']);
        }

        $this->notifyOwnerOfDecision($result, $data['decision'], $data['reason'] ?? null);
        // e.g. Listings brings back the listings a package already covers.
        // The decision stands; a failing participant is left to the scheduled run.
        foreach (app()->tagged('inside.organization_entitlement_participants') as $participant) {
            if ($participant instanceof OrganizationEntitlementParticipant) {
                try {
                    $participant->organizationEntitlementChanged($result->organization_id);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }

        $decision = DB::table('organization_verification_decisions')->where('verification_request_id', $result->id)->first();

        // The same shape as the staff verification view (DASHBOARD_API §11).
        return ApiResponse::success($request, ['verification' => [
            ...(new VerificationRequestResource($result))->resolve($request),
            ...VerificationRequestResource::reviewState($result, $staff),
            'decision' => VerificationRequestResource::decision($decision),
        ]]);
    }

    /**
     * @param  array{commercial_registration_number: string, commercial_registration_hash: string}|null  $registration
     */
    private function decideVerification(StaffUser $staff, VerificationRequest $verification, string $decision, ?string $reason, ?array $registration): VerificationRequest
    {
        return DB::transaction(function () use ($staff, $verification, $decision, $reason, $registration): VerificationRequest {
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
            $locked->forceFill(['status' => $decision, 'locked_by' => $staff->id, 'locked_at' => now(), 'decided_at' => now()])->save();
            DB::table('organization_verification_decisions')->insert(['id' => (string) Str::uuid(), 'verification_request_id' => $locked->id, 'reviewer_id' => $staff->id, 'decision' => $decision, 'reason' => $reason, 'submission_version' => $locked->submission_version, 'created_at' => now(), 'updated_at' => now()]);
            $status = $decision === 'approved' ? 'verified' : $decision;
            $organizationStatusBefore = $organization->verification_status;
            $organization->forceFill(['verification_status' => $status, 'verified_at' => $status === 'verified' ? now() : null] + ($registration ?? []))->save();
            DB::table('organization_capabilities')->where('organization_id', $organization->id)->where('type', 'real_estate_office')->update(['status' => $status === 'verified' ? 'active' : 'inactive', 'updated_at' => now()]);
            $this->audit->record('organization.verification_decided', $staff, 'organization_verification_request', $locked->id,
                ['decision' => $decision, 'reason' => $reason, 'submission_version' => $locked->submission_version, 'organization_id' => $organization->id, 'commercial_registration_recorded' => $registration !== null],
                ['status' => 'pending', 'organization_verification_status' => $organizationStatusBefore],
                ['status' => $locked->status, 'organization_verification_status' => $status]);

            return $locked;
        }, 3);
    }

    /**
     * Office verification applies to organizations registered as offices.
     * A developer or investment company goes through capability review.
     */
    private function assertOfficeReview(Organization $organization): void
    {
        $types = $this->capabilityTypes($organization);
        if (! $this->isOffice($types)) {
            throw OrganizationException::notAnOffice($types, (bool) config('inside.features.investments', false));
        }
    }

    /**
     * An organization recorded before registration types existed has no
     * capability row at all; it was registered as an office.
     *
     * @param  list<string>  $types
     */
    private function isOffice(array $types): bool
    {
        return $types === [] || in_array(OrganizationCapability::TYPE_OFFICE, $types, true);
    }

    /** @return list<string> */
    private function capabilityTypes(Organization $organization): array
    {
        return array_values(OrganizationCapability::query()->where('organization_id', $organization->id)->orderBy('type')->pluck('type')->all());
    }

    /**
     * The office document list, in screen order.
     *
     * @return Collection<int, DocumentRequirement>
     */
    private function officeRequirements(): Collection
    {
        return DocumentRequirement::query()->where('organization_type', OrganizationCapability::TYPE_OFFICE)->where('is_active', true)
            ->orderBy('display_order')->orderBy('created_at')->orderBy('code')->get();
    }

    /**
     * The customer profile keeps the account types the person chose; the
     * organization they register adds its own to the list.
     */
    private function recordAccountType(User $user, string $capabilityType): void
    {
        $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $types = array_values(array_unique([...$locked->requested_account_types, OrganizationCapability::ACCOUNT_TYPES[$capabilityType]]));
        $locked->forceFill(['requested_account_types' => $types])->save();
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
    private function profileData(Request $request, bool $creating, bool $byStaff = false): array
    {
        $image = ['sometimes', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
        $data = $request->validate([
            'commercial_name' => [$creating ? 'required' : 'sometimes', 'string', 'min:2', 'max:200'],
            'commercial_registration_number' => ['sometimes', 'nullable', 'string', 'min:2', 'max:200'],
            'address' => [$creating ? 'required' : 'sometimes', 'string', 'max:1000'],
            'contact_numbers' => ['sometimes', 'array', 'min:1', 'max:5'], 'contact_numbers.*' => ['string', 'max:40'],
            /** Screens 07–09 mark «اختر المنطقة *» as required. */
            'region_id' => [$creating ? 'required' : 'sometimes', 'uuid', Rule::exists('catalog_regions', 'id')->where('is_active', true)],
            'whatsapp_number' => ['sometimes', 'nullable', 'string', 'max:40'],
            /** The profile screen counts «92 / 300 حرف». */
            'description' => ['nullable', 'string', 'max:300'], 'logo' => $image, 'cover' => $image,
            /** «أوقات الدوام», free text such as «السبت – الخميس · 9:00 – 18:00». */
            'working_hours' => ['sometimes', 'nullable', 'string', 'max:120'],
            /** «6 منفّذ سابقاً» (Figma 1:17748): a developer's projects delivered before INSIDE. */
            'past_projects_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:999'],
            'verification_status' => ['prohibited'], 'account_status' => ['prohibited'],
            /** The team names the owner account; a customer always registers their own. */
            'owner_user_id' => $byStaff ? ['required'] : ['prohibited'],
            /** Chosen once, at registration (office, developer or investment company). The team registers offices only. */
            'type' => $creating && ! $byStaff ? ['sometimes', 'string', Rule::in(OrganizationCapability::TYPES)] : ['prohibited'],
        ]);
        if (isset($data['contact_numbers'])) {
            $data['contact_numbers'] = array_map($this->normalizeContactNumber(...), array_keys($data['contact_numbers']), $data['contact_numbers']);
        }
        if (array_key_exists('working_hours', $data)) {
            $data['working_hours'] = is_string($data['working_hours']) && trim($data['working_hours']) !== '' ? trim($data['working_hours']) : null;
        }
        if (isset($data['whatsapp_number'])) {
            $data['whatsapp_number'] = $this->normalizeWhatsApp($data['whatsapp_number']);
        }
        if (array_key_exists('commercial_registration_number', $data)) {
            $data['commercial_registration_hash'] = $data['commercial_registration_number'] === null
                ? null
                : Organization::registrationHash($data['commercial_registration_number']);
        }

        return $data;
    }

    /** A wrong number is reported on its own row of the form (contact_numbers.0, .1, …). */
    private function normalizeContactNumber(int $index, string $value): string
    {
        try {
            return $this->phoneNormalizer->normalize($value);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['contact_numbers.'.$index => 'A valid phone number is required.']);
        }
    }

    private function normalizeWhatsApp(string $value): string
    {
        try {
            return $this->phoneNormalizer->normalize($value);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['whatsapp_number' => 'A valid international phone number is required.']);
        }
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
        abort_unless($this->isPublic($organization), 404);

        return $this->image($path, ['X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * An active organization is public once it is a verified office, or — while
     * investments are on — once a developer or investment-company capability
     * is approved: those are verified by capability review and never touch
     * the office verification status (FR-INV-01, GAP-004).
     */
    private function isPublic(Organization $organization): bool
    {
        if ($organization->account_status !== 'active') {
            return false;
        }
        if ($organization->verification_status === 'verified') {
            return true;
        }

        return (bool) config('inside.features.investments', false)
            && OrganizationCapability::query()->where('organization_id', $organization->id)
                ->whereIn('type', OrganizationCapability::VERIFIABLE_TYPES)
                ->where('status', OrganizationCapability::STATUS_ACTIVE)
                ->exists();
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
