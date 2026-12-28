<?php

namespace Modules\Search\Application\Services;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * FR-SRCH-01/02/03: the public listing query.
 *
 * Every query starts from the publicly visible scope, so a hidden, archived,
 * expired or unapproved listing can never leak through a filter combination.
 * Filtering narrows that scope; it never widens it.
 *
 * Price is compared within a single currency because cross-currency conversion
 * depends on the unresolved FX and rounding policy in GAP-011.
 *
 * @phpstan-type SearchFilters array{
 *     purpose_id?: string, property_type_id?: string, property_type_ids?: list<string>,
 *     governorate_id?: string, region_id?: string, neighborhood_id?: string,
 *     rooms_min?: int, rooms_max?: int, floor_min?: int, floor_max?: int,
 *     furnishing?: list<string>, area_min?: int, area_max?: int,
 *     price_min?: numeric-string, price_max?: numeric-string, price_currency?: string,
 *     query?: string, featured_only?: bool|int|string, attributes?: array<string, mixed>,
 *     sort?: string, per_page?: int
 * }
 */
final class ListingSearch
{
    /** Ordering options the search screen offers. */
    public const SORTS = ['relevance', 'newest', 'price_asc', 'price_desc', 'area_asc', 'area_desc'];

    /** Catalog purpose codes the home screen splits its sections by. */
    public const PURPOSE_SALE = 'sale';

    public const PURPOSE_RENT = 'rent';

    /**
     * What a public listing card reads, eager-loaded so a page costs a fixed
     * number of queries however many listings it holds.
     *
     * @var list<string>
     */
    public const CARD_RELATIONS = ['images', 'organization', 'propertyType', 'purpose', 'region.parent', 'neighborhood'];

    /**
     * The detail page also renders the type-specific attribute values with
     * their definitions and option labels.
     *
     * @var list<string>
     */
    public const DETAIL_RELATIONS = [...self::CARD_RELATIONS, 'attributeValues.definition.options'];

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Listing>
     */
    public function paginate(array $filters, ?CarbonImmutable $at = null): LengthAwarePaginator
    {
        $at ??= CarbonImmutable::now();
        $query = $this->build($filters, $at);

        return $query->paginate(min(50, max(1, (int) ($filters['per_page'] ?? 20))))->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Listing>
     */
    public function build(array $filters, ?CarbonImmutable $at = null): Builder
    {
        $at ??= CarbonImmutable::now();

        $query = Listing::query()->publiclyVisible($at)->with(self::CARD_RELATIONS);

        $this->applyCatalogFilters($query, $filters);
        $this->applyLocationFilters($query, $filters);
        $this->applyRangeFilters($query, $filters);
        $this->applyFurnishing($query, $filters);
        $this->applyPrice($query, $filters);
        $this->applyTextQuery($query, $filters);
        $this->applyAttributes($query, $filters);
        if (filter_var($filters['featured_only'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereNotNull('featured_until')->where('featured_until', '>', $at)
                ->where(fn (Builder $window) => $window->whereNull('featured_from')->orWhere('featured_from', '<=', $at));
        }
        $this->applySort($query, (string) ($filters['sort'] ?? 'relevance'), $at);

        return $query;
    }

    /**
     * @param  Builder<Listing>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyCatalogFilters(Builder $query, array $filters): void
    {
        if (isset($filters['purpose_id'])) {
            $query->where('purpose_id', $filters['purpose_id']);
        }

        // The screen lets several type chips be active at once.
        $typeIds = $filters['property_type_ids'] ?? null;
        if (is_array($typeIds) && $typeIds !== []) {
            $query->whereIn('property_type_id', $typeIds);
        } elseif (isset($filters['property_type_id'])) {
            $query->where('property_type_id', $filters['property_type_id']);
        }
    }

    /**
     * A governorate selection includes every region beneath it, so choosing
     * "دمشق" matches listings filed under its districts too.
     *
     * @param  Builder<Listing>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyLocationFilters(Builder $query, array $filters): void
    {
        if (isset($filters['neighborhood_id'])) {
            $query->where('neighborhood_id', $filters['neighborhood_id']);
        }

        if (isset($filters['region_id'])) {
            $query->where('region_id', $filters['region_id']);

            return;
        }

        if (isset($filters['governorate_id'])) {
            $governorateId = (string) $filters['governorate_id'];
            $descendantIds = Region::query()->where('parent_id', $governorateId)->pluck('id')->all();
            $query->whereIn('region_id', [$governorateId, ...$descendantIds]);
        }
    }

    /**
     * @param  Builder<Listing>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyRangeFilters(Builder $query, array $filters): void
    {
        /** @var array<string, string> $ranges column => filter prefix */
        $ranges = ['rooms' => 'rooms', 'floor' => 'floor', 'area_sqm' => 'area'];

        foreach ($ranges as $column => $prefix) {
            if (isset($filters[$prefix.'_min'])) {
                $query->where($column, '>=', $filters[$prefix.'_min']);
            }
            if (isset($filters[$prefix.'_max'])) {
                $query->where($column, '<=', $filters[$prefix.'_max']);
            }
        }
    }

    /**
     * @param  Builder<Listing>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFurnishing(Builder $query, array $filters): void
    {
        $states = $filters['furnishing'] ?? null;

        if (is_array($states) && $states !== []) {
            $query->whereIn('furnishing', $states);
        }
    }

    /**
     * A price bound is meaningful only against a stated currency, so a bound
     * without one is rejected upstream by the request rules rather than
     * silently compared across currencies.
     *
     * @param  Builder<Listing>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyPrice(Builder $query, array $filters): void
    {
        if (isset($filters['price_currency'])) {
            $query->where('price_currency', mb_strtoupper((string) $filters['price_currency']));
        }
        if (isset($filters['price_min'])) {
            $query->where('price_amount', '>=', $filters['price_min']);
        }
        if (isset($filters['price_max'])) {
            $query->where('price_amount', '<=', $filters['price_max']);
        }
    }

    /**
     * Free-text matching over the listing's own titles and address only. The
     * term is escaped so LIKE wildcards are literal characters and cannot be
     * used to widen the result set.
     *
     * @param  Builder<Listing>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyTextQuery(Builder $query, array $filters): void
    {
        $term = isset($filters['query']) ? trim((string) $filters['query']) : '';

        if ($term === '') {
            return;
        }

        $escaped = addcslashes($term, '%_\\');
        $query->where(function (Builder $where) use ($escaped): void {
            $where->where('title_ar', 'like', '%'.$escaped.'%')
                ->orWhere('title_en', 'like', '%'.$escaped.'%')
                ->orWhere('address_line', 'like', '%'.$escaped.'%');
        });
    }

    /**
     * FR-SRCH-02: the type-specific attribute filters. The request has already
     * rejected an attribute that is not filterable, so anything left unresolved
     * here is simply ignored.
     *
     * @param  Builder<Listing>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyAttributes(Builder $query, array $filters): void
    {
        $input = $filters['attributes'] ?? null;
        if (! is_array($input) || $input === []) {
            return;
        }

        $filter = app(AttributeFilters::class);
        $filter->apply($query, $filter->resolve($input, self::chosenTypeIds($filters))['criteria']);
    }

    /**
     * The property types a search is narrowed to, whichever parameter chose them.
     *
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    public static function chosenTypeIds(array $filters): array
    {
        $typeIds = $filters['property_type_ids'] ?? null;
        if (is_array($typeIds) && $typeIds !== []) {
            return array_values(array_map('strval', $typeIds));
        }

        return isset($filters['property_type_id']) ? [(string) $filters['property_type_id']] : [];
    }

    /**
     * Listings holding a running promotion (FR-OFC-09 / FR-ADM-07) in a
     * placement, as a subquery of listing ids.
     *
     * @return Closure(QueryBuilder): void
     */
    public static function promotedIn(string $placement, CarbonImmutable $at): Closure
    {
        return function (QueryBuilder $promotions) use ($placement, $at): void {
            $promotions->select('target_id')->from('subscription_promotions')
                ->where('target_type', 'listing')->where('placement', $placement)
                ->whereNull('cancelled_at')->where('starts_at', '<=', $at)->where('ends_at', '>', $at);
        };
    }

    /**
     * FR-SRCH-03 ordering: a listing promoted to the top of search (FR-OFC-09)
     * leads, then featured listings, then the requested order,
     * with recency as the default and a stable id tiebreaker so pagination
     * cannot repeat or skip a row.
     *
     * @param  Builder<Listing>  $query
     */
    private function applySort(Builder $query, string $sort, CarbonImmutable $at): void
    {
        // A paid or manual top-of-search promotion leads every ordering.
        $query->orderByRaw(
            'case when id in (select target_id from subscription_promotions where target_type = ? and placement = ? and cancelled_at is null and starts_at <= ? and ends_at > ?) then 0 else 1 end',
            ['listing', 'search', $at, $at],
        );

        // Featured placement is part of the package entitlement, so it leads
        // every ordering rather than being an opt-in sort.
        $query->orderByRaw('case when featured_until is not null and featured_until > ? and (featured_from is null or featured_from <= ?) then 0 else 1 end', [$at, $at]);

        // Then office listings whose active package includes search priority.
        $query->orderByRaw(
            'case when organization_id in (select organization_id from subscriptions where status = ? and includes_search_priority = ? and (starts_at is null or starts_at <= ?) and (ends_at is null or ends_at > ?)) then 0 else 1 end',
            ['active', true, $at, $at],
        );

        match ($sort) {
            'price_asc' => $query->orderBy('price_amount'),
            'price_desc' => $query->orderByDesc('price_amount'),
            // A listing without an area goes last in both directions.
            'area_asc' => $query->orderByRaw('case when area_sqm is null then 1 else 0 end')->orderBy('area_sqm'),
            'area_desc' => $query->orderByRaw('case when area_sqm is null then 1 else 0 end')->orderByDesc('area_sqm'),
            default => $query->orderByDesc('published_at'),
        };

        $query->orderBy('id');
    }
}
