<?php

namespace Modules\Subscriptions\Http\Resources;

use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * The office name next to each row of the admin subscription, discount and
 * promotion lists, read in one query per page instead of one per row.
 */
final class OrganizationSummaries
{
    /**
     * @param  iterable<mixed>  $organizationIds
     * @return array<string, array{id: string, commercial_name: string}>
     */
    public static function of(iterable $organizationIds): array
    {
        $ids = collect($organizationIds)->filter(fn (mixed $id): bool => is_string($id) && $id !== '')->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return Organization::query()->whereIn('id', $ids)->get(['id', 'commercial_name'])
            ->mapWithKeys(fn (Organization $organization): array => [(string) $organization->id => [
                'id' => (string) $organization->id,
                'commercial_name' => (string) $organization->commercial_name,
            ]])->all();
    }
}
