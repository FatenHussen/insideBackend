<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The approved office documents screen (Figma 1:1497, 1:19840) asks for two
 * files: the account owner's or representative's ID, then a proof of
 * activity. Restores that list after the earlier three-file alignment; the
 * company logo is the organization's logo, not a document. A requirement no
 * upload points at is removed; one already used is only switched off.
 */
return new class extends Migration
{
    private const TYPE = 'real_estate_office';

    public function up(): void
    {
        $now = now();
        foreach ([
            ['owner_identity', 'هوية صاحب الحساب أو المفوّض', 'Account owner or authorised representative ID', 10],
            ['commercial_registration', 'وثيقة تثبت النشاط (رخصة أو عقد)', 'Proof of activity (licence or contract)', 20],
        ] as [$code, $nameAr, $nameEn, $order]) {
            $values = ['name_ar' => $nameAr, 'name_en' => $nameEn, 'is_required' => true, 'is_active' => true, 'display_order' => $order, 'updated_at' => $now];
            $updated = DB::table('organization_document_requirements')->where('organization_type', self::TYPE)->where('code', $code)->update($values);
            if ($updated === 0) {
                DB::table('organization_document_requirements')->insert($values + [
                    'id' => (string) Str::uuid(), 'organization_type' => self::TYPE, 'code' => $code, 'created_at' => $now,
                ]);
            }
        }

        $retired = DB::table('organization_document_requirements')->where('organization_type', self::TYPE)
            ->whereIn('code', ['activity_proof', 'company_notice'])->get(['id', 'code']);
        foreach ($retired as $requirement) {
            $used = DB::table('organization_documents')
                ->where(fn ($query) => $query->where('requirement_id', $requirement->id)->orWhere('document_type', $requirement->code))
                ->exists();
            $row = DB::table('organization_document_requirements')->where('id', $requirement->id);
            $used
                ? $row->update(['is_active' => false, 'is_required' => false, 'updated_at' => $now])
                : $row->delete();
        }
    }

    public function down(): void
    {
        // Office documents may already point at these rows; they are left in place.
    }
};
