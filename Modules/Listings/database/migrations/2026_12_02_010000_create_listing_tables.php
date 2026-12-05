<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M05 Listings core tables for the D1 public read model.
 *
 * Rooms, floor, furnishing and area are fixed indexed columns rather than
 * dynamic attribute values: the search screen treats them as first-class
 * filters needing range queries and ordering, which an EAV lookup cannot serve
 * efficiently. Type-specific extras stay in the Catalog attribute system, per
 * the hybrid typed-relational decision in ADR 0003.
 *
 * This migration covers the published read model. Draft revisions, review
 * leases and decisions belong to the Listings write slice and M07 Moderation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 32)->unique();

            // Ownership: an individual owner, or an office acting for one.
            $table->foreignUuid('owner_user_id')->constrained('identity_users')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();

            // Catalog references. Restrictive deletes keep a referenced catalog
            // entry from disappearing under a published listing.
            $table->foreignUuid('property_type_id')->constrained('catalog_property_types')->restrictOnDelete();
            $table->foreignUuid('purpose_id')->constrained('catalog_property_purposes')->restrictOnDelete();
            $table->foreignUuid('region_id')->constrained('catalog_regions')->restrictOnDelete();
            $table->foreignUuid('neighborhood_id')->nullable()->constrained('catalog_neighborhoods')->restrictOnDelete();

            $table->string('title_ar', 200);
            $table->string('title_en', 200)->nullable();
            $table->text('description')->nullable();
            $table->string('address_line', 500)->nullable();

            /**
             * Price is an exact decimal with its own currency. No conversion is
             * performed at query time: FX policy is unresolved under GAP-011,
             * so a filter compares within one currency only.
             */
            $table->decimal('price_amount', 20, 4);
            $table->char('price_currency', 3);

            // The four first-class search filters.
            $table->unsignedSmallInteger('rooms')->nullable();
            $table->smallInteger('floor')->nullable();
            $table->string('furnishing', 20)->nullable();
            $table->unsignedInteger('area_sqm')->nullable();

            $table->unsignedTinyInteger('bathrooms')->nullable();

            /**
             * Publication state. Only `published` is publicly readable; hidden
             * and archived listings are excluded from every public query
             * without being deleted (FR-LST-04, FR-OFC-05).
             */
            $table->string('status', 20)->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->dateTime('hidden_at')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('expires_at')->nullable();

            /**
             * Featuring is granted by a package credit (FR-LST-09 D1 office
             * credit). The window is stored so expiry needs no extra table.
             */
            $table->dateTime('featured_until')->nullable();

            $table->timestamps();

            // Composite indexes matching the filters the search screen sends.
            $table->index(['status', 'purpose_id', 'region_id'], 'listings_public_scope_idx');
            $table->index(['status', 'property_type_id'], 'listings_type_idx');
            $table->index(['status', 'price_currency', 'price_amount'], 'listings_price_idx');
            $table->index(['status', 'area_sqm'], 'listings_area_idx');
            $table->index(['status', 'rooms'], 'listings_rooms_idx');
            $table->index(['status', 'featured_until'], 'listings_featured_idx');
            $table->index(['organization_id', 'status'], 'listings_office_idx');
            $table->index(['owner_user_id', 'status'], 'listings_owner_idx');
        });

        /**
         * FR-LST-02 requires 3 to 20 images. Ordering is explicit so the first
         * image is a deliberate cover rather than an upload artefact.
         */
        Schema::create('listing_images', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->string('path', 500);
            $table->string('disk', 40)->default('public');
            $table->unsignedInteger('display_order')->default(0);
            $table->unsignedInteger('byte_size');
            $table->string('mime_type', 100);
            $table->char('content_hash', 64);
            $table->timestamps();
            $table->index(['listing_id', 'display_order'], 'listing_images_order_idx');
        });

        /**
         * Typed values for the type-specific attributes defined in Catalog.
         * One row per listing and attribute; the column used depends on the
         * definition's value_type, which Catalog forbids changing once mapped.
         */
        Schema::create('listing_attribute_values', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignUuid('attribute_definition_id')->constrained('catalog_attribute_definitions')->restrictOnDelete();
            $table->decimal('numeric_value', 20, 4)->nullable();
            $table->string('text_value', 500)->nullable();
            $table->boolean('boolean_value')->nullable();
            $table->foreignUuid('option_id')->nullable()->constrained('catalog_attribute_options')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['listing_id', 'attribute_definition_id'], 'listing_attribute_values_pair_uq');
        });

        /**
         * FR-SRCH-04: a seeker's saved listings. Unique per seeker and listing
         * so repeating the action cannot create duplicates.
         */
        Schema::create('listing_favorites', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('identity_users')->cascadeOnDelete();
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->dateTime('favorited_at');
            $table->timestamps();
            $table->unique(['user_id', 'listing_id'], 'listing_favorites_pair_uq');
            $table->index(['user_id', 'favorited_at'], 'listing_favorites_recent_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_favorites');
        Schema::dropIfExists('listing_attribute_values');
        Schema::dropIfExists('listing_images');
        Schema::dropIfExists('listings');
    }
};
