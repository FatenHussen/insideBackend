<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_regions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('parent_id')->nullable()->constrained('catalog_regions')->restrictOnDelete();
            $table->string('code', 80)->unique();
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->string('kind', 40)->default('region');
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['parent_id', 'name_ar']);
        });

        Schema::create('catalog_neighborhoods', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('region_id')->constrained('catalog_regions')->restrictOnDelete();
            $table->string('code', 80)->unique();
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['region_id', 'name_ar']);
            $table->unique(['region_id', 'name_en']);
        });

        Schema::create('catalog_property_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 80)->unique();
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->text('description')->nullable();
            $table->string('icon_key', 120)->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('catalog_property_purposes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 80)->unique();
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('catalog_attribute_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 80)->unique();
            $table->string('label_ar', 160);
            $table->string('label_en', 160);
            $table->string('value_type', 20);
            $table->string('unit', 40)->nullable();
            $table->decimal('numeric_min', 20, 6)->nullable();
            $table->decimal('numeric_max', 20, 6)->nullable();
            $table->unsignedSmallInteger('text_min_length')->nullable();
            $table->unsignedSmallInteger('text_max_length')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('catalog_attribute_options', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('attribute_definition_id')->constrained('catalog_attribute_definitions')->restrictOnDelete();
            $table->string('code', 80);
            $table->string('label_ar', 160);
            $table->string('label_en', 160);
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['attribute_definition_id', 'code'], 'cat_attr_options_definition_code_uq');
        });

        Schema::create('catalog_property_type_attributes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('property_type_id')->constrained('catalog_property_types')->restrictOnDelete();
            $table->foreignUuid('attribute_definition_id')->constrained('catalog_attribute_definitions')->restrictOnDelete();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_filterable')->default(false);
            $table->unsignedInteger('display_order')->default(0);
            $table->json('validation_overrides')->nullable();
            $table->timestamps();
            $table->unique(['property_type_id', 'attribute_definition_id'], 'cat_type_attributes_pair_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_property_type_attributes');
        Schema::dropIfExists('catalog_attribute_options');
        Schema::dropIfExists('catalog_attribute_definitions');
        Schema::dropIfExists('catalog_property_purposes');
        Schema::dropIfExists('catalog_property_types');
        Schema::dropIfExists('catalog_neighborhoods');
        Schema::dropIfExists('catalog_regions');
    }
};
