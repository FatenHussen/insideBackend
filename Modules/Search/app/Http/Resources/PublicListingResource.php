<?php

namespace Modules\Search\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeOption;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyTypeAttribute;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingAttributeValue;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Search\Application\Services\ListingSearch;
use Modules\Search\Application\Services\PriceApproximation;

/**
 * A listing as the public search and detail screens read it.
 *
 * No owner identity or contact number is exposed. An owner listing is
 * presented as INSIDE's (FR-LST-02) and its contact goes to the INSIDE team
 * after sign-in (FR-SRCH-06). An office listing carries the office's public
 * profile and number (FR-LST-03 AC-3, FR-SRCH-05).
 *
 * Catalog names travel with their ids so a card renders without extra
 * catalog calls. `specifications` appears only when the detail relations
 * ({@see ListingSearch::DETAIL_RELATIONS}) were loaded.
 *
 * @phpstan-type Place array{id: string, name_ar: string, name_en: string}
 * @phpstan-type CatalogLabels array{
 *     property_type: array{id: string, code: string, name_ar: string, name_en: string, icon_key: string|null}|null,
 *     purpose: array{id: string, code: string, name_ar: string, name_en: string}|null,
 *     location: array{governorate: Place|null, region: Place|null, neighborhood: Place|null, address_line: string|null}
 * }
 * @phpstan-type Specification array{
 *     code: string, label_ar: string, label_en: string, value: int|float|string|bool,
 *     value_label_ar: string|null, value_label_en: string|null, unit: string|null,
 *     display_group: string, icon_key: string|null
 * }
 *
 * @mixin Listing
 */
final class PublicListingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Listing $listing */
        $listing = $this->resource;
        $cover = $listing->images->first();

        return [
            'id' => $listing->id,
            'reference' => $listing->reference,
            'title' => $listing->title_ar,
            'title_en' => $listing->title_en,
            'description' => $listing->description,
            'address_line' => $listing->address_line,
            'price' => [
                'amount' => $listing->price_amount,
                'currency' => $listing->price_currency,
                // A rent is asked per month; a sale price has no period.
                'period' => $listing->purpose?->code === ListingSearch::PURPOSE_RENT ? 'monthly' : null,
            ],
            'price_approximation' => $this->priceApproximation($request, $listing),
            'property_type_id' => $listing->property_type_id,
            'purpose_id' => $listing->purpose_id,
            'region_id' => $listing->region_id,
            'neighborhood_id' => $listing->neighborhood_id,
            ...self::catalogLabels($listing),
            'attributes' => [
                'rooms' => $listing->rooms,
                'bathrooms' => $listing->bathrooms,
                'floor' => $listing->floor,
                'furnishing' => $listing->furnishing,
                'area_sqm' => $listing->area_sqm,
            ],
            'specifications' => $this->whenLoaded('attributeValues', fn (): array => $this->specifications($listing)),
            'is_featured' => $listing->isFeatured(),
            // FR-OFC-09 AC-2: a listing in a running promotion carries the «مروّج» tag.
            'is_promoted' => self::promoted($listing->id),
            'published_at' => $listing->published_at?->toISOString(),
            'publisher' => $this->publisher($listing),
            // FR-SRCH-08: a stable public link that opens the app or the web.
            'share_url' => rtrim((string) config('inside.share_base_url'), '/').'/listings/'.$listing->reference,
            'cover_image_url' => $cover instanceof ListingImage ? $this->imageUrl($cover) : null,
            'images' => $this->whenLoaded('images', fn (): array => $listing->images
                ->map(fn (ListingImage $image): array => [
                    'id' => $image->id,
                    'url' => $this->imageUrl($image),
                    'display_order' => $image->display_order,
                ])->values()->all()),
            // Present only when the caller is an authenticated seeker.
            'is_favorited' => $this->when(
                $listing->getAttribute('is_favorited') !== null,
                fn (): bool => (bool) $listing->getAttribute('is_favorited')
            ),
        ];
    }

    /**
     * The catalog names a card shows. A saved listing that is no longer public
     * keeps these on its favourites card, so they are exposed on their own.
     *
     * @return CatalogLabels
     */
    public static function catalogLabels(Listing $listing): array
    {
        $type = $listing->propertyType;
        $purpose = $listing->purpose;

        return [
            'property_type' => $type instanceof PropertyType
                ? ['id' => $type->id, 'code' => $type->code, 'name_ar' => $type->name_ar, 'name_en' => $type->name_en, 'icon_key' => $type->icon_key]
                : null,
            'purpose' => $purpose instanceof PropertyPurpose
                ? ['id' => $purpose->id, 'code' => $purpose->code, 'name_ar' => $purpose->name_ar, 'name_en' => $purpose->name_en]
                : null,
            'location' => self::location($listing),
        ];
    }

    /**
     * Whether the listing holds a running promotion in any placement. The
     * promoted ids are read once per request.
     */
    public static function promoted(string $listingId): bool
    {
        $request = request();
        /** @var array<string, true>|null $promoted */
        $promoted = $request->attributes->get('inside.promoted_listings');
        if ($promoted === null) {
            $now = CarbonImmutable::now();
            $promoted = DB::table('subscription_promotions')->where('target_type', 'listing')
                ->whereNull('cancelled_at')->where('starts_at', '<=', $now)->where('ends_at', '>', $now)
                ->pluck('target_id')->mapWithKeys(fn (mixed $id): array => [(string) $id => true])->all();
            $request->attributes->set('inside.promoted_listings', $promoted);
        }

        return isset($promoted[$listingId]);
    }

    /**
     * The badge depends on the office's live package. It is resolved once per
     * office per request, so a page of one office's listings costs one lookup;
     * the office directory shares the same memo.
     */
    public static function verifiedBadge(string $organizationId): bool
    {
        $request = request();
        /** @var array<string, bool> $memo */
        $memo = $request->attributes->get('inside.verified_badges', []);
        if (! array_key_exists($organizationId, $memo)) {
            $memo[$organizationId] = app(OrganizationEntitlements::class)->includesVerifiedBadge($organizationId);
            $request->attributes->set('inside.verified_badges', $memo);
        }

        return $memo[$organizationId];
    }

    /**
     * The catalog's top level is the governorate, so a listing filed directly
     * under one has no separate region.
     *
     * @return array{governorate: Place|null, region: Place|null, neighborhood: Place|null, address_line: string|null}
     */
    private static function location(Listing $listing): array
    {
        $region = $listing->region;
        $parent = $region?->parent;

        return [
            'governorate' => self::place($parent ?? $region),
            'region' => $parent instanceof Region ? self::place($region) : null,
            'neighborhood' => self::place($listing->neighborhood),
            'address_line' => $listing->address_line,
        ];
    }

    /** @return Place|null */
    private static function place(Region|Neighborhood|null $place): ?array
    {
        return $place === null ? null : ['id' => $place->id, 'name_ar' => $place->name_ar, 'name_en' => $place->name_en];
    }

    /**
     * The listing's type-specific values with their labels, grouped as the
     * page shows them: specifications, then features, then facilities.
     * Within a group the property type's admin display order applies, then
     * the Arabic label. A feature or facility answered "no" is left out, since
     * the page lists only what the property has; a deactivated attribute
     * leaves the page together with the form.
     *
     * @return list<Specification>
     */
    private function specifications(Listing $listing): array
    {
        $groupOrder = array_flip(AttributeDefinition::DISPLAY_GROUPS);
        $typeOrder = $this->attributeOrder($listing);
        $rows = [];
        $positions = [];

        foreach ($listing->attributeValues as $value) {
            $definition = $value->definition;
            if (! $definition instanceof AttributeDefinition || ! $definition->is_active) {
                continue;
            }
            $row = $this->specification($value, $definition);
            if ($row === null || ($row['value'] === false && $row['display_group'] !== AttributeDefinition::GROUP_SPECIFICATION)) {
                continue;
            }
            $rows[] = $row;
            $positions[$definition->code] = $typeOrder[$definition->id] ?? PHP_INT_MAX;
        }

        usort($rows, fn (array $first, array $second): int => (($groupOrder[$first['display_group']] ?? PHP_INT_MAX) <=> ($groupOrder[$second['display_group']] ?? PHP_INT_MAX))
            ?: ($positions[$first['code']] <=> $positions[$second['code']])
            ?: strcmp($first['label_ar'], $second['label_ar']));

        return $rows;
    }

    /**
     * Attribute definition id → display order configured on the listing's
     * property type. One query, and only for the detail page.
     *
     * @return array<string, int>
     */
    private function attributeOrder(Listing $listing): array
    {
        return PropertyTypeAttribute::query()
            ->where('property_type_id', $listing->property_type_id)
            ->pluck('display_order', 'attribute_definition_id')
            ->map(fn (mixed $order): int => (int) $order)
            ->all();
    }

    /** @return Specification|null */
    private function specification(ListingAttributeValue $value, AttributeDefinition $definition): ?array
    {
        $option = $value->option_id !== null ? $definition->options->firstWhere('id', $value->option_id) : null;
        $typed = match ($definition->value_type) {
            'numeric' => $value->numeric_value !== null ? $this->number($value->numeric_value) : null,
            'boolean' => $value->boolean_value,
            'select' => $option instanceof AttributeOption ? $option->code : null,
            default => $value->text_value,
        };

        if ($typed === null) {
            return null;
        }

        return [
            'code' => $definition->code,
            'label_ar' => $definition->label_ar,
            'label_en' => $definition->label_en,
            'value' => $typed,
            'value_label_ar' => $option instanceof AttributeOption ? $option->label_ar : null,
            'value_label_en' => $option instanceof AttributeOption ? $option->label_en : null,
            'unit' => $definition->unit,
            'display_group' => $definition->display_group,
            'icon_key' => $definition->icon_key,
        ];
    }

    /** A stored decimal as the number it denotes: "4.0000" is 4 and "2.5000" is 2.5. */
    private function number(string $stored): int|float
    {
        $trimmed = str_contains($stored, '.') ? rtrim(rtrim($stored, '0'), '.') : $stored;

        return str_contains($trimmed, '.') ? (float) $trimmed : (int) $trimmed;
    }

    /**
     * The price in the other supported currency at the rate in force, or null
     * when the currency has no counterpart or no rate has taken effect. The
     * rate is read once per currency pair per request.
     *
     * @return array<string, mixed>|null
     */
    private function priceApproximation(Request $request, Listing $listing): ?array
    {
        $currency = mb_strtoupper((string) $listing->price_currency);
        $target = PriceApproximation::COUNTERPARTS[$currency] ?? null;
        if ($target === null || $listing->price_amount === null || ! is_numeric($listing->price_amount)) {
            return null;
        }

        $approximation = app(PriceApproximation::class);
        $pair = $currency.'>'.$target;
        /** @var array<string, array{base_currency: string, quote_currency: string, rate: string, effective_at: string}|null> $memo */
        $memo = $request->attributes->get('inside.exchange_rates', []);
        if (! array_key_exists($pair, $memo)) {
            $memo[$pair] = $approximation->rateBetween($currency, $target);
            $request->attributes->set('inside.exchange_rates', $memo);
        }

        return $memo[$pair] !== null ? $approximation->approximate($listing->price_amount, $currency, $target, $memo[$pair]) : null;
    }

    /** @return array<string, mixed> */
    private function publisher(Listing $listing): array
    {
        $organization = $listing->isOfficeListing()
            ? ($listing->relationLoaded('organization') ? $listing->organization : Organization::query()->find($listing->organization_id))
            : null;

        if (! $organization instanceof Organization) {
            return [
                'type' => 'inside',
                'name' => 'INSIDE',
                // FR-SRCH-06 AC-1: contact buttons need sign-in and create an inquiry.
                'contact' => ['requires_sign_in' => true, 'via' => 'inquiry'],
            ];
        }

        $numbers = is_array($organization->contact_numbers) ? array_values($organization->contact_numbers) : [];
        $whatsapp = $organization->getAttribute('whatsapp_number');

        return [
            'type' => 'office',
            'id' => $organization->id,
            'slug' => $organization->slug,
            'name' => $organization->commercial_name,
            'logo_url' => $organization->logo_path ? route('api.v1.public.organizations.logo', $organization->id) : null,
            'verified_badge' => self::verifiedBadge($organization->id),
            'contact' => [
                'requires_sign_in' => false, 'via' => 'direct', 'phone' => $numbers[0] ?? null,
                'whatsapp' => is_string($whatsapp) && $whatsapp !== '' ? $whatsapp : null,
            ],
        ];
    }

    private function imageUrl(ListingImage $image): string
    {
        return route('api.v1.public.listings.images.show', ['listing' => $this->resource->id, 'image' => $image->id]);
    }
}
