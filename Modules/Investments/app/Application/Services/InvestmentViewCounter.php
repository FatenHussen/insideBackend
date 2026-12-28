<?php

namespace Modules\Investments\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Infrastructure\Persistence\Models\InvestmentView;

/**
 * The «860 مشاهدة» and «320 مشاهدة» figures: each public project or
 * opportunity detail counts one view per viewer per day. A signed-in customer
 * is one viewer on every device; an anonymous caller is identified by a hash
 * of their IP address and user agent. Only the hash is stored.
 */
final class InvestmentViewCounter
{
    public function record(string $subjectType, string $subjectId, Request $request): void
    {
        $now = CarbonImmutable::now();
        InvestmentView::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'viewer_key' => self::viewerKey($request),
            'viewed_on' => $now->toDateString(),
            'created_at' => $now,
        ]);
    }

    public function countFor(string $subjectType, string $subjectId): int
    {
        return InvestmentView::query()->where('subject_type', $subjectType)->where('subject_id', $subjectId)->count();
    }

    /** @param  list<string>  $subjectIds */
    public function totalFor(string $subjectType, array $subjectIds): int
    {
        if ($subjectIds === []) {
            return 0;
        }

        return InvestmentView::query()->where('subject_type', $subjectType)->whereIn('subject_id', $subjectIds)->count();
    }

    /** The application key salts the hash, so a stored key cannot be matched to an address offline. */
    private static function viewerKey(Request $request): string
    {
        $viewer = $request->user('sanctum');
        $identity = $viewer instanceof User && $viewer->status === 'active'
            ? 'customer:'.$viewer->id
            : 'anonymous:'.$request->ip().'|'.(string) $request->userAgent();

        return hash_hmac('sha256', $identity, (string) config('app.key'));
    }
}
