<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The approved office documents screen (Figma 1:1497, 1:19840) asks for two
 * files: the account owner's or representative's ID, then a proof of
 * activity (a licence or a contract). The company logo on that screen is the
 * organization's logo, not a document. The other rows are switched off, not
 * deleted, so files already uploaded against them keep their requirement.
 */
return new class extends Migration
{
    private const TYPE = 'real_estate_office';

    public function up(): void
    {
        $now = now();
        foreach ([
            ['owner_identity', 'هوية صاحب الحساب أو المفوّض', 'Account owner or authorised representative ID', 10],
            ['activity_proof', 'وثيقة تثبت النشاط (رخصة أو عقد)', 'Proof of activity (licence or contract)', 20],
        ] as [$code, $nameAr, $nameEn, $order]) {
            $values = ['name_ar' => $nameAr, 'name_en' => $nameEn, 'is_required' => true, 'is_active' => true, 'display_order' => $order, 'updated_at' => $now];
            $row = DB::table('organization_document_requirements')->where('organization_type', self::TYPE)->where('code', $code);
            $row->exists()
                ? $row->update($values)
                : DB::table('organization_document_requirements')->insert($values + [
                    'id' => (string) Str::uuid(), 'organization_type' => self::TYPE, 'code' => $code, 'created_at' => $now,
                ]);
        }

        DB::table('organization_document_requirements')->where('organization_type', self::TYPE)
            ->whereNotIn('code', ['owner_identity', 'activity_proof'])
            ->update(['is_active' => false, 'is_required' => false, 'updated_at' => $now]);
    }

    public function down(): void
    {
        // Office documents may already point at these rows; they are left as they are.
    }
};
