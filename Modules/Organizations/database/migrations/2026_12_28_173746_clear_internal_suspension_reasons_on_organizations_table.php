<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `organizations.suspension_reason` is shown to the office, so it holds only
 * the public reason staff write for it. Rows suspended before that split
 * stored the internal staff reason there; it is cleared so it never reaches
 * the app. The internal reason stays in the audit log (organization.suspended).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('organizations')->whereNotNull('suspension_reason')->update(['suspension_reason' => null]);
    }

    public function down(): void
    {
        // The internal reasons remain in audit_logs; nothing is restored here.
    }
};
