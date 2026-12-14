<?php

namespace Modules\Investments\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Investments\Domain\Exceptions\InvestmentException;
use Modules\Investments\Infrastructure\Persistence\Models\DisclaimerVersion;

/**
 * FR-INV-06 / BR-27: the mandatory disclaimer. Staff with
 * investment_disclaimer.manage publish a new immutable version in Arabic and
 * English; the latest version is attached to every public project and
 * opportunity. Publishers have no way to remove or alter it.
 */
final class InvestmentDisclaimer
{
    public function __construct(private AuditRecorder $audit) {}

    public function current(): ?DisclaimerVersion
    {
        return DisclaimerVersion::query()->orderByDesc('version_number')->first();
    }

    public function requireCurrent(): DisclaimerVersion
    {
        return $this->current() ?? throw InvestmentException::disclaimerNotPublished();
    }

    public function publish(StaffUser $staff, string $bodyAr, string $bodyEn): DisclaimerVersion
    {
        return DB::transaction(function () use ($staff, $bodyAr, $bodyEn): DisclaimerVersion {
            $latest = DisclaimerVersion::query()->orderByDesc('version_number')->lockForUpdate()->first();
            $version = DisclaimerVersion::query()->create([
                'version_number' => ($latest?->version_number ?? 0) + 1,
                'body_ar' => $bodyAr,
                'body_en' => $bodyEn,
                'published_by' => $staff->id,
                'published_at' => CarbonImmutable::now(),
            ]);
            $this->audit->record('investment.disclaimer_published', $staff, 'investment_disclaimer_version', $version->id,
                ['version_number' => $version->version_number], $latest === null ? [] : ['version_number' => $latest->version_number], ['version_number' => $version->version_number]);

            return $version;
        });
    }

    /** @return array{id: string, version_number: int, body: array{ar: string, en: string}, published_at: string}|null */
    public static function payload(?DisclaimerVersion $version): ?array
    {
        if ($version === null) {
            return null;
        }

        return [
            'id' => $version->id,
            'version_number' => $version->version_number,
            'body' => ['ar' => $version->body_ar, 'en' => $version->body_en],
            'published_at' => $version->published_at->toISOString(),
        ];
    }
}
