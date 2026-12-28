<?php

namespace Modules\Organizations\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Domain\Exceptions\CapabilityException;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityDocument;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityRequest;
use Modules\Organizations\Infrastructure\Persistence\Models\DocumentRequirement;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Throwable;

/**
 * FR-INV-01 / UC-30 / BR-36: developer and investment-company capabilities.
 *
 * One organization, owned by one personal identity, may hold both
 * capabilities (GAP-004). Each is requested, evidenced against the requirement
 * list managed for its type (AC-2), submitted and decided on its own; it is
 * active only after approval. Nothing here reads or writes the office's
 * verification status or its `real_estate_office` capability.
 */
final class CapabilityVerification
{
    public const DOCUMENT_DISK = 'local';

    public function __construct(
        private AuditRecorder $audit,
        private NotificationDispatcher $notifications,
        private AnalyticsRecorder $analytics,
    ) {}

    /** Requests a capability; asking again for one already requested is a no-op. */
    public function request(User $owner, Organization $organization, string $type): OrganizationCapability
    {
        $this->assertActive($organization);

        $existing = $this->capability($organization->id, $type);
        if ($existing instanceof OrganizationCapability) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($owner, $organization, $type): OrganizationCapability {
                $capability = OrganizationCapability::query()->create([
                    'organization_id' => $organization->id,
                    'type' => $type,
                    'status' => OrganizationCapability::STATUS_INACTIVE,
                ]);
                $this->recordAccountType($owner, $type);
                $this->audit->record('organization.capability_requested', $owner, 'organization', $organization->id, ['capability_type' => $type]);

                return $capability;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->capability($organization->id, $type) ?? throw CapabilityException::notRequested();
        }
    }

    /** The owner's profile lists the account type the capability stands for. */
    private function recordAccountType(User $owner, string $type): void
    {
        $locked = User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
        $types = array_values(array_unique([...$locked->requested_account_types, OrganizationCapability::ACCOUNT_TYPES[$type]]));
        $locked->forceFill(['requested_account_types' => $types])->save();
    }

    /** Stores a new version of one required document for the capability. */
    public function uploadDocument(User $owner, Organization $organization, string $type, string $documentType, UploadedFile $file): CapabilityDocument
    {
        $this->assertActive($organization);
        $capability = $this->capability($organization->id, $type) ?? throw CapabilityException::notRequested();
        if (! in_array($capability->status, OrganizationCapability::EDITABLE_STATUSES, true)) {
            throw CapabilityException::notEditable();
        }
        $requirement = DocumentRequirement::query()->where('organization_type', $type)->where('code', $documentType)
            ->where('is_active', true)->first() ?? throw CapabilityException::unknownDocumentType();

        $path = $file->store('organization-capability-documents/'.$organization->id.'/'.$type, self::DOCUMENT_DISK);
        if (! is_string($path)) {
            throw CapabilityException::unknownDocumentType();
        }

        try {
            return DB::transaction(function () use ($owner, $organization, $type, $requirement, $file, $path): CapabilityDocument {
                $locked = OrganizationCapability::query()->where('organization_id', $organization->id)->where('type', $type)->lockForUpdate()->firstOrFail();
                if (! in_array($locked->status, OrganizationCapability::EDITABLE_STATUSES, true)) {
                    throw CapabilityException::notEditable();
                }
                $current = CapabilityDocument::query()->where('organization_id', $organization->id)->where('capability_type', $type)
                    ->where('document_type', $requirement->code)->whereNull('replaced_at')->lockForUpdate()->first();
                $version = $current === null ? 1 : $current->version + 1;

                $document = CapabilityDocument::query()->create([
                    'organization_id' => $organization->id,
                    'capability_type' => $type,
                    'requirement_id' => $requirement->id,
                    'document_type' => $requirement->code,
                    'disk' => self::DOCUMENT_DISK,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'size_bytes' => (int) $file->getSize(),
                    'sha256' => (string) hash_file('sha256', (string) $file->getRealPath()),
                    'version' => $version,
                    'replaces_document_id' => $current?->id,
                ]);
                $current?->forceFill(['replaced_at' => CarbonImmutable::now()])->save();
                $this->audit->record($current ? 'organization.capability_document_replaced' : 'organization.capability_document_uploaded', $owner,
                    'organization_capability_document', $document->id, ['capability_type' => $type, 'document_type' => $requirement->code, 'version' => $version]);

                return $document;
            });
        } catch (Throwable $exception) {
            Storage::disk(self::DOCUMENT_DISK)->delete($path);
            throw $exception;
        }
    }

    /** UC-30 step 4: submit the capability for review with its current evidence. */
    public function submit(User $owner, Organization $organization, string $type): CapabilityRequest
    {
        return DB::transaction(function () use ($owner, $organization, $type): CapabilityRequest {
            $lockedOrganization = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $this->assertActive($lockedOrganization);
            $capability = OrganizationCapability::query()->where('organization_id', $organization->id)->where('type', $type)->lockForUpdate()->first()
                ?? throw CapabilityException::notRequested();
            if (! in_array($capability->status, OrganizationCapability::EDITABLE_STATUSES, true)) {
                throw CapabilityException::notEditable();
            }

            $documents = CapabilityDocument::query()->where('organization_id', $organization->id)->where('capability_type', $type)
                ->whereNull('replaced_at')->get();
            $required = DocumentRequirement::query()->where('organization_type', $type)->where('is_active', true)->where('is_required', true)
                ->orderBy('code')->pluck('code')->all();
            $missing = array_values(array_diff($required, $documents->pluck('document_type')->all()));
            if ($required === [] || $missing !== []) {
                throw CapabilityException::documentsMissing($required === [] ? ['requirements_not_configured'] : $missing);
            }

            $versions = [];
            foreach ($documents as $document) {
                $versions[$document->id] = $document->version;
            }
            $submission = ((int) CapabilityRequest::query()->where('organization_id', $organization->id)->where('capability_type', $type)->max('submission_version')) + 1;
            $request = CapabilityRequest::query()->create([
                'organization_id' => $organization->id,
                'capability_type' => $type,
                'submission_version' => $submission,
                'document_versions' => $versions,
                'status' => CapabilityRequest::STATUS_PENDING,
                'submitted_at' => CarbonImmutable::now(),
            ]);
            $previous = $capability->status;
            $capability->forceFill(['status' => OrganizationCapability::STATUS_PENDING])->save();
            $this->audit->record('organization.capability_submitted', $owner, 'organization_capability_request', $request->id,
                ['capability_type' => $type, 'submission_version' => $submission],
                ['status' => $previous], ['status' => OrganizationCapability::STATUS_PENDING]);

            return $request;
        });
    }

    /**
     * Approve, reject with a reason, or request changes. The request row is
     * locked and must still be pending, so a second or stale decision fails.
     */
    public function decide(StaffUser $staff, CapabilityRequest $request, string $decision, ?string $reason): CapabilityRequest
    {
        $decided = DB::transaction(function () use ($staff, $request, $decision, $reason): CapabilityRequest {
            $locked = CapabilityRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== CapabilityRequest::STATUS_PENDING) {
                throw CapabilityException::alreadyDecided();
            }
            $capability = OrganizationCapability::query()->where('organization_id', $locked->organization_id)
                ->where('type', $locked->capability_type)->lockForUpdate()->firstOrFail();
            if ($capability->status !== OrganizationCapability::STATUS_PENDING) {
                throw CapabilityException::alreadyDecided();
            }

            $now = CarbonImmutable::now();
            $locked->forceFill([
                'status' => $decision,
                'decided_by' => $staff->id,
                'decided_at' => $now,
                'decision_reason' => $decision === CapabilityRequest::DECISION_APPROVED ? null : $reason,
            ])->save();
            $status = match ($decision) {
                CapabilityRequest::DECISION_APPROVED => OrganizationCapability::STATUS_ACTIVE,
                CapabilityRequest::DECISION_REJECTED => OrganizationCapability::STATUS_REJECTED,
                default => OrganizationCapability::STATUS_CHANGES_REQUESTED,
            };
            $capability->forceFill(['status' => $status])->save();
            $this->audit->record('organization.capability_decided', $staff, 'organization_capability_request', $locked->id,
                ['capability_type' => $locked->capability_type, 'decision' => $decision, 'submission_version' => $locked->submission_version, 'reason' => $reason],
                ['status' => OrganizationCapability::STATUS_PENDING], ['status' => $status]);

            return $locked;
        }, 3);

        if ($decision === CapabilityRequest::DECISION_APPROVED) {
            $this->analytics->record('organization.capability_activated', 'organization.capability_activated:'.$decided->id,
                ['capability_type' => $decided->capability_type], $decided->organization_id, $decided->decided_at);
        }

        $organization = Organization::query()->findOrFail($decided->organization_id);
        $this->notifications->toCustomer($organization->owner_user_id, 'organization.capability_'.$decision, [
            'target_id' => $organization->id,
            'capability_type' => $decided->capability_type,
            'commercial_name' => $organization->commercial_name,
            'reason' => $decided->decision_reason,
        ], 'organization.capability:'.$decided->id);

        return $decided;
    }

    /**
     * The organization through which this user acts with an active capability,
     * or null. Consumers such as Investments call this rather than reading the
     * Organizations tables.
     */
    public function activeOrganizationFor(string $userId, string $type): ?Organization
    {
        $organization = Organization::query()->where('owner_user_id', $userId)->where('account_status', 'active')->first();
        if (! $organization instanceof Organization) {
            return null;
        }

        return $this->capability($organization->id, $type)?->status === OrganizationCapability::STATUS_ACTIVE ? $organization : null;
    }

    public function capability(string $organizationId, string $type): ?OrganizationCapability
    {
        return OrganizationCapability::query()->where('organization_id', $organizationId)->where('type', $type)->first();
    }

    private function assertActive(Organization $organization): void
    {
        if ($organization->account_status !== 'active') {
            throw CapabilityException::organizationSuspended();
        }
    }
}
