<?php

namespace Modules\Brokerage\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Brokerage\Domain\Exceptions\BrokerageTermsException;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageConsent;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageTermsVersion;

/**
 * FR-ADM-11 terms versioning and UC-17 owner consent.
 *
 * Two source rules drive the design: a new version never alters existing
 * consent, and a version that has been accepted can never be deleted. Both are
 * enforced here and by restrictive foreign keys.
 */
final class BrokerageTermsService
{
    /**
     * Draft a new version. The number is allocated under a lock so two
     * concurrent drafts cannot share one version number.
     *
     * @param  array{title_ar: string, title_en: string, body_ar: string, body_en: string, effective_on?: string|null}  $attributes
     */
    public function draft(array $attributes, string $staffId): BrokerageTermsVersion
    {
        try {
            return DB::transaction(function () use ($attributes, $staffId): BrokerageTermsVersion {
                $nextNumber = (int) BrokerageTermsVersion::query()->lockForUpdate()->max('version_number') + 1;

                $version = new BrokerageTermsVersion;
                $version->forceFill($attributes + [
                    'version_number' => $nextNumber,
                    'status' => BrokerageTermsVersion::STATUS_DRAFT,
                    'body_hash' => $this->bodyHash($attributes['body_ar'], $attributes['body_en']),
                    'created_by' => $staffId,
                ]);
                $version->save();

                return $version;
            });
        } catch (UniqueConstraintViolationException) {
            throw BrokerageTermsException::versionNumberTaken();
        }
    }

    /**
     * Edit a draft. A published version is immutable, because consent evidence
     * must stay reconstructible from the stored body hash.
     *
     * @param  array<string, string|null>  $attributes
     */
    public function updateDraft(BrokerageTermsVersion $version, array $attributes): BrokerageTermsVersion
    {
        if ($version->status !== BrokerageTermsVersion::STATUS_DRAFT) {
            throw BrokerageTermsException::onlyDraftIsEditable();
        }

        return DB::transaction(function () use ($version, $attributes): BrokerageTermsVersion {
            $locked = BrokerageTermsVersion::query()->whereKey($version->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== BrokerageTermsVersion::STATUS_DRAFT) {
                throw BrokerageTermsException::onlyDraftIsEditable();
            }
            $locked->forceFill($attributes);
            $locked->forceFill(['body_hash' => $this->bodyHash($locked->body_ar, $locked->body_en)]);
            $locked->save();

            return $locked;
        });
    }

    /**
     * Publish a draft and retire the previously published version. Retiring
     * does not touch consent already recorded against it: the owner is asked to
     * accept the new version at their next publication (FR-ADM-11 AC-1).
     */
    public function publish(BrokerageTermsVersion $version, string $staffId, ?CarbonImmutable $now = null): BrokerageTermsVersion
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($version, $staffId, $now): BrokerageTermsVersion {
            $locked = BrokerageTermsVersion::query()->whereKey($version->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== BrokerageTermsVersion::STATUS_DRAFT) {
                throw BrokerageTermsException::onlyDraftIsPublishable();
            }

            BrokerageTermsVersion::query()
                ->where('status', BrokerageTermsVersion::STATUS_PUBLISHED)
                ->update(['status' => BrokerageTermsVersion::STATUS_RETIRED, 'retired_at' => $now]);

            $locked->forceFill([
                'status' => BrokerageTermsVersion::STATUS_PUBLISHED,
                'published_at' => $now,
                'published_by' => $staffId,
                'effective_on' => $locked->effective_on ?? $now->startOfDay(),
            ])->save();

            return $locked;
        });
    }

    /**
     * FR-ADM-11 AC-2: a version with recorded consent is never deleted. Only an
     * unpublished draft can be removed at all.
     */
    public function deleteDraft(BrokerageTermsVersion $version): void
    {
        DB::transaction(function () use ($version): void {
            $locked = BrokerageTermsVersion::query()->whereKey($version->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->consents()->exists()) {
                throw BrokerageTermsException::versionHasConsent();
            }
            if ($locked->status !== BrokerageTermsVersion::STATUS_DRAFT) {
                throw BrokerageTermsException::onlyDraftIsDeletable();
            }
            $locked->delete();
        });
    }

    public function currentPublished(): ?BrokerageTermsVersion
    {
        return BrokerageTermsVersion::query()
            ->where('status', BrokerageTermsVersion::STATUS_PUBLISHED)
            ->latest('published_at')
            ->first();
    }

    /**
     * Record an owner acceptance of the currently published version. Accepting
     * twice is idempotent: UC-17 permits reusing an existing acceptance of the
     * same version rather than creating a second consent record.
     */
    public function recordConsent(BrokerageTermsVersion $version, string $userId, ?string $ip, ?string $userAgent, ?CarbonImmutable $now = null): BrokerageConsent
    {
        $now ??= CarbonImmutable::now();

        if (! $version->isPublished()) {
            throw BrokerageTermsException::onlyPublishedIsAcceptable();
        }

        $existing = $this->consentFor($version, $userId);
        if ($existing instanceof BrokerageConsent) {
            return $existing;
        }

        try {
            return BrokerageConsent::query()->create([
                'terms_version_id' => $version->id,
                'user_id' => $userId,
                'version_number' => $version->version_number,
                'accepted_body_hash' => $version->body_hash,
                'accepted_at' => $now,
                'accepted_ip' => $ip,
                'accepted_user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
            ]);
        } catch (UniqueConstraintViolationException) {
            $existing = $this->consentFor($version, $userId);
            if ($existing instanceof BrokerageConsent) {
                return $existing;
            }
            throw BrokerageTermsException::consentNotRecorded();
        }
    }

    public function consentFor(BrokerageTermsVersion $version, string $userId): ?BrokerageConsent
    {
        return BrokerageConsent::query()
            ->where('terms_version_id', $version->id)
            ->where('user_id', $userId)
            ->first();
    }

    /**
     * Whether the owner has accepted the currently published version. A listing
     * publication uses this to decide if fresh consent is required.
     */
    public function hasAcceptedCurrentVersion(string $userId): bool
    {
        $current = $this->currentPublished();

        return $current instanceof BrokerageTermsVersion
            && $this->consentFor($current, $userId) instanceof BrokerageConsent;
    }

    private function bodyHash(string $bodyAr, string $bodyEn): string
    {
        return hash('sha256', $bodyAr."\x00".$bodyEn);
    }
}
