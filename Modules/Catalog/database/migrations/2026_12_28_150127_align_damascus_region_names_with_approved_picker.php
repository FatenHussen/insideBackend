<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The approved region picker uses كفرسوسة and مشروع دمر. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('catalog_regions')) {
            return;
        }

        DB::table('catalog_regions')->where('code', 'damascus-kafr-souseh')->where('name_ar', 'كفر سوسة')
            ->update(['name_ar' => 'كفرسوسة', 'updated_at' => now()]);
        DB::table('catalog_regions')->where('code', 'damascus-dummar')->where('name_ar', 'دمر')
            ->update(['name_ar' => 'مشروع دمر', 'name_en' => 'Dummar Project', 'updated_at' => now()]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('catalog_regions')) {
            return;
        }

        DB::table('catalog_regions')->where('code', 'damascus-kafr-souseh')->where('name_ar', 'كفرسوسة')
            ->update(['name_ar' => 'كفر سوسة', 'updated_at' => now()]);
        DB::table('catalog_regions')->where('code', 'damascus-dummar')->where('name_ar', 'مشروع دمر')
            ->update(['name_ar' => 'دمر', 'name_en' => 'Dummar', 'updated_at' => now()]);
    }
};
