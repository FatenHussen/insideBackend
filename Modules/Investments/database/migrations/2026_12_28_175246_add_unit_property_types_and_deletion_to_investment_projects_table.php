<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Project screens: each unit may name its catalog property type, so a card
 * reads «شقق ومكاتب»; and a rejected or draft project may be deleted by its
 * developer (soft, so references and review history stay intact).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investment_project_units', function (Blueprint $table): void {
            $table->foreignUuid('property_type_id')->nullable()->after('unit_code')->constrained('catalog_property_types')->restrictOnDelete();
        });

        Schema::table('investment_projects', function (Blueprint $table): void {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('investment_projects', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });

        Schema::table('investment_project_units', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('property_type_id');
        });
    }
};
