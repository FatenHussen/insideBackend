<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The office documents screen asks for the owner's ID and a proof of
 * activity. The list lives in the database so every environment has it;
 * rows staff already edited are never overwritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        /** The screen order: the list is read oldest first. */
        $rows = [
            ['owner_identity', 'هوية صاحب الحساب أو المفوّض', 'Account owner or authorised representative ID', $now->copy()],
            ['commercial_registration', 'وثيقة تثبت النشاط (رخصة أو عقد)', 'Proof of activity (licence or contract)', $now->copy()->addSecond()],
        ];

        DB::table('organization_document_requirements')->insertOrIgnore(array_map(fn (array $row): array => [
            'id' => (string) Str::uuid(),
            'organization_type' => 'real_estate_office',
            'code' => $row[0],
            'name_ar' => $row[1],
            'name_en' => $row[2],
            'is_required' => true,
            'is_active' => true,
            'created_at' => $row[3],
            'updated_at' => $row[3],
        ], $rows));
    }

    public function down(): void
    {
        // Office documents may already point at these rows; they are left in place.
    }
};
