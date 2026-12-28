<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Request numbers on the approved screens read «REQ-0148»: "REQ-" and a
 * sequence number padded to at least four digits. `reference_number` holds
 * the sequence so the next number is max + 1 even past REQ-9999. Requests
 * already filed are renumbered in the order they were filed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_requests', function (Blueprint $table): void {
            $table->unsignedInteger('reference_number')->nullable()->after('reference');
        });

        $number = 0;
        foreach (DB::table('property_requests')->orderBy('created_at')->orderBy('id')->get(['id']) as $request) {
            $number++;
            DB::table('property_requests')->where('id', $request->id)->update([
                'reference_number' => $number,
                'reference' => 'REQ-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
            ]);
        }

        Schema::table('property_requests', function (Blueprint $table): void {
            $table->unique('reference_number', 'property_requests_reference_number_uq');
        });
    }

    /** The earlier random references are not restored; the REQ-0001 style ones stay unique. */
    public function down(): void
    {
        Schema::table('property_requests', function (Blueprint $table): void {
            $table->dropUnique('property_requests_reference_number_uq');
        });

        Schema::table('property_requests', function (Blueprint $table): void {
            $table->dropColumn('reference_number');
        });
    }
};
