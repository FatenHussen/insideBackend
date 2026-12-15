<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-INV-02 project screens: the construction stage badge, how precisely the
 * delivery date is promised (a day, a month, a quarter such as "Q4 2027" or a
 * year), and per unit its code, room count and availability. Existing rows
 * keep a day-precise delivery date and available units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investment_projects', function (Blueprint $table): void {
            /** planned | under_construction | finishing | completed */
            $table->string('construction_status', 30)->nullable()->after('current_status_note');
            /** day | month | quarter | year */
            $table->string('delivery_precision', 10)->default('day')->after('delivery_date');
        });

        Schema::table('investment_project_units', function (Blueprint $table): void {
            $table->string('unit_code', 40)->nullable()->after('project_id');
            $table->unsignedTinyInteger('rooms')->nullable()->after('details');
            /** available | reserved | sold */
            $table->string('availability', 20)->default('available')->after('price_currency');
        });
    }

    public function down(): void
    {
        Schema::table('investment_project_units', function (Blueprint $table): void {
            $table->dropColumn(['unit_code', 'rooms', 'availability']);
        });

        Schema::table('investment_projects', function (Blueprint $table): void {
            $table->dropColumn(['construction_status', 'delivery_precision']);
        });
    }
};
