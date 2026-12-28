<?php

namespace Modules\Investments\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Infrastructure\Persistence\Models\SensitiveAccessLog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Domain\Exceptions\InvestmentException;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-INV-05 / UC-34 interest registration and FR-ADM-14 / UC-51 follow-up.
 *
 * A signed-in seeker registers once per opportunity after acknowledging the
 * disclaimer version in force; registering again shows the existing record and
 * may change the expected amount (UC-34 ر1). Registrations reach INSIDE only
 * (FR-INV-04 AC-3, INS-ROL-105). Every phone reveal and every export writes
 * the sensitive access log and the action log (FR-ADM-14 AC-2, BR-34).
 */
final class InterestRegistry
{
    /** Upper bound on one export. */
    public const EXPORT_LIMIT = 10000;

    public const EXPORT_COLUMNS = [
        'interest_id', 'opportunity_id', 'opportunity_title', 'seeker_name', 'seeker_phone',
        'expected_amount', 'currency', 'disclaimer_version', 'registered_at',
    ];

    public function __construct(
        private InvestmentDisclaimer $disclaimer,
        private AuditRecorder $audit,
        private AnalyticsRecorder $analytics,
        private NotificationDispatcher $notifications,
    ) {}

    /** @return array{interest: Interest, created: bool} */
    public function register(Opportunity $opportunity, User $seeker, ?string $expectedAmount, bool $hasExpectedAmount, string $disclaimerVersionId): array
    {
        if ($opportunity->status !== Opportunity::STATUS_PUBLISHED) {
            abort(404);
        }
        $current = $this->disclaimer->requireCurrent();
        if (! hash_equals($current->id, $disclaimerVersionId)) {
            throw InvestmentException::disclaimerVersionMismatch($current->id);
        }

        $existing = Interest::query()->where('opportunity_id', $opportunity->id)->where('user_id', $seeker->id)->first();
        if ($existing instanceof Interest) {
            return ['interest' => $this->refresh($existing, $seeker, $expectedAmount, $hasExpectedAmount, $current->id), 'created' => false];
        }
        if (! $opportunity->isOpen()) {
            throw InvestmentException::opportunityClosed();
        }

        try {
            $interest = DB::transaction(function () use ($opportunity, $seeker, $expectedAmount, $current): Interest {
                $interest = Interest::query()->create(Interest::nextReference() + [
                    'opportunity_id' => $opportunity->id,
                    'user_id' => $seeker->id,
                    'expected_amount' => $expectedAmount,
                    'currency' => $opportunity->currency,
                    'disclaimer_version_id' => $current->id,
                    'acknowledged_at' => CarbonImmutable::now(),
                ]);
                $this->audit->record('investment.interest_registered', $seeker, 'investment_interest', $interest->id, [
                    'opportunity_id' => $opportunity->id, 'disclaimer_version' => $current->version_number, 'reference' => $interest->reference,
                ]);

                return $interest;
            });
        } catch (UniqueConstraintViolationException) {
            $interest = Interest::query()->where('opportunity_id', $opportunity->id)->where('user_id', $seeker->id)->firstOrFail();

            return ['interest' => $this->refresh($interest, $seeker, $expectedAmount, $hasExpectedAmount, $current->id), 'created' => false];
        }

        $this->analytics->record('investment.interest_registered', 'investment.interest_registered:'.$interest->id, [
            'kind' => $opportunity->kind, 'publisher_type' => $opportunity->publisher_type, 'has_expected_amount' => $expectedAmount !== null,
        ], $opportunity->id, $interest->created_at);
        $this->notifyInsideTeam($opportunity, $interest);

        return ['interest' => $interest, 'created' => true];
    }

    /** FR-ADM-14 AC-2: a single logged reveal of one interested seeker's number. */
    public function revealPhone(StaffUser $staff, Interest $interest, string $purpose): string
    {
        $seeker = User::query()->findOrFail($interest->user_id);

        return DB::transaction(function () use ($staff, $interest, $seeker, $purpose): string {
            $this->logAccess($staff, $interest->id, $purpose, ['opportunity_id' => $interest->opportunity_id]);
            $this->audit->record('investment.interest_phone_revealed', $staff, 'investment_interest', $interest->id, [
                'opportunity_id' => $interest->opportunity_id, 'purpose' => $purpose,
            ]);

            return $seeker->phone;
        });
    }

    /**
     * FR-ADM-14 AC-1: the opportunity's registrations as a spreadsheet. The
     * export carries phone numbers, so each exported registration is written
     * to the access log and the export to the action log before any row
     * leaves the server. An export cut at the row limit says so in its
     * headers and its action-log entry, as the audit export does.
     */
    public function export(StaffUser $staff, Opportunity $opportunity, string $purpose): StreamedResponse
    {
        $query = Interest::query()->where('opportunity_id', $opportunity->id);
        $total = (clone $query)->count();
        $truncated = $total > self::EXPORT_LIMIT;
        $interests = $query->orderBy('created_at')->orderBy('id')->limit(self::EXPORT_LIMIT)->get();
        $seekers = User::query()->whereIn('id', $interests->pluck('user_id'))->get()->keyBy('id');
        $versions = DB::table('investment_disclaimer_versions')->whereIn('id', $interests->pluck('disclaimer_version_id'))->pluck('version_number', 'id');

        DB::transaction(function () use ($staff, $opportunity, $interests, $purpose, $truncated): void {
            foreach ($interests as $interest) {
                $this->logAccess($staff, $interest->id, $purpose, ['opportunity_id' => $opportunity->id, 'via' => 'export']);
            }
            $this->audit->record('investment.interests_exported', $staff, 'investment_opportunity', $opportunity->id, [
                'row_count' => $interests->count(), 'truncated' => $truncated, 'purpose' => $purpose,
            ]);
        });

        $filename = 'investment-interests-'.$opportunity->id.'-'.now()->format('Ymd-His').'.csv';

        return new StreamedResponse(function () use ($opportunity, $interests, $seekers, $versions): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }
            /** A byte order mark lets spreadsheet tools read Arabic text as UTF-8. */
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, self::EXPORT_COLUMNS, escape: '');
            foreach ($interests as $interest) {
                $seeker = $seekers->get($interest->user_id);
                fputcsv($handle, array_map(fn (mixed $value): string => self::cell($value), [
                    $interest->id, $opportunity->id, $opportunity->title, $seeker?->display_name, $seeker?->phone,
                    $interest->expected_amount, $interest->currency, $versions->get($interest->disclaimer_version_id),
                    $interest->created_at?->toISOString(),
                ]), escape: '');
            }
            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Export-Row-Count' => (string) $interests->count(),
            'X-Export-Truncated' => $truncated ? 'true' : 'false',
        ]);
    }

    /** Neutralises spreadsheet formula injection from user-entered text. */
    public static function cell(mixed $value): string
    {
        $text = $value === null ? '' : (is_scalar($value) ? (string) $value : (string) json_encode($value));

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($text) ? "'".$text : $text;
    }

    public static function maskPhone(string $phone): string
    {
        return substr($phone, 0, 4).str_repeat('*', max(0, strlen($phone) - 6)).substr($phone, -2);
    }

    private function refresh(Interest $interest, User $seeker, ?string $expectedAmount, bool $hasExpectedAmount, string $disclaimerVersionId): Interest
    {
        return DB::transaction(function () use ($interest, $seeker, $expectedAmount, $hasExpectedAmount, $disclaimerVersionId): Interest {
            $locked = Interest::query()->whereKey($interest->id)->lockForUpdate()->firstOrFail();
            $changes = ['disclaimer_version_id' => $disclaimerVersionId, 'acknowledged_at' => CarbonImmutable::now()];
            if ($hasExpectedAmount) {
                $changes['expected_amount'] = $expectedAmount;
            }
            $before = ['expected_amount' => $locked->expected_amount];
            $locked->forceFill($changes)->save();
            if ($hasExpectedAmount && $before['expected_amount'] !== $locked->expected_amount) {
                $this->audit->record('investment.interest_updated', $seeker, 'investment_interest', $locked->id, [], $before, ['expected_amount' => $locked->expected_amount]);
            }

            return $locked;
        });
    }

    /** UC-34 step 6: INSIDE staff who follow up registrations are told, without personal data. */
    private function notifyInsideTeam(Opportunity $opportunity, Interest $interest): void
    {
        $recipients = StaffUser::query()->permission('investment_interests.export')->where('status', 'active')->pluck('id');
        foreach ($recipients as $staffId) {
            $this->notifications->toStaff((string) $staffId, 'investment.interest_registered', [
                'target_id' => $opportunity->id, 'title' => $opportunity->title,
            ], 'investment.interest_registered:'.$interest->id);
        }
    }

    /** @param array<string, scalar|null> $metadata */
    private function logAccess(StaffUser $staff, string $interestId, string $purpose, array $metadata): void
    {
        $record = new SensitiveAccessLog;
        $record->forceFill([
            'actor_type' => $staff->getMorphClass(),
            'actor_id' => $staff->id,
            'target_type' => 'investment_interest',
            'target_id' => $interestId,
            'field' => 'phone',
            'purpose' => mb_substr($purpose, 0, 500),
            'request_id' => ApiResponse::requestId(request()),
            'metadata' => $metadata,
            'occurred_at' => now(),
        ])->save();
    }
}
