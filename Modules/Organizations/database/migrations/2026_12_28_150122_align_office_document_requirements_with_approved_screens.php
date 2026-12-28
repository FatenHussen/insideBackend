<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The approved office documents screen asks for three files, in this order:
 * commercial-registration image, proof of activity, and the company notice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('organization_document_requirements', 'display_order')) {
            Schema::table('organization_document_requirements', function (Blueprint $table): void {
                $table->unsignedInteger('display_order')->default(0)->after('is_active');
            });
        }

        $now = now();
        DB::table('organization_document_requirements')
            ->where('organization_type', 'real_estate_office')
            ->where('code', 'owner_identity')
            ->update(['is_required' => false, 'is_active' => false, 'updated_at' => $now]);

        DB::table('organization_document_requirements')
            ->where('organization_type', 'real_estate_office')
            ->where('code', 'commercial_registration')
            ->update([
                'name_ar' => 'صورة السجل التجاري أو ما يعادله',
                'name_en' => 'Commercial registration image or equivalent',
                'is_required' => true,
                'is_active' => true,
                'display_order' => 10,
                'updated_at' => $now,
            ]);

        foreach ([
            ['activity_proof', 'وثيقة تثبت النشاط (رخصة أو عقد)', 'Proof of activity (licence or contract)', 20],
            ['company_notice', 'إشعار الشركة', 'Company notice', 30],
        ] as [$code, $nameAr, $nameEn, $order]) {
            $exists = DB::table('organization_document_requirements')
                ->where('organization_type', 'real_estate_office')
                ->where('code', $code)
                ->exists();
            if ($exists) {
                continue;
            }
            DB::table('organization_document_requirements')->insert([
                'id' => (string) Str::uuid(),
                'organization_type' => 'real_estate_office',
                'code' => $code,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'is_required' => true,
                'is_active' => true,
                'display_order' => $order,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Approved-screen requirements stay; uploaded files may already reference them.
    }
};
