<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Listing numbers on the approved screens read «IN-24017»: "IN-" and a
 * sequence number. A listing that already carries an IN-number keeps it;
 * every other listing gets the next number in creation order, and its old
 * reference (e.g. LST-00123456) stays as an alias so shared links still open.
 */
return new class extends Migration
{
    /** The first number issued when no listing has one yet. */
    private const FIRST_NUMBER = 10001;

    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->unsignedInteger('reference_number')->nullable()->after('reference');
            $table->string('legacy_reference', 32)->nullable()->after('reference_number');
        });

        $listings = DB::table('listings')->orderBy('created_at')->orderBy('id')->get(['id', 'reference']);
        $numbers = [];
        foreach ($listings as $listing) {
            if (preg_match('/^IN-(\d{1,9})$/', (string) $listing->reference, $match) === 1 && ! isset($numbers[(int) $match[1]])) {
                $numbers[(int) $match[1]] = true;
                DB::table('listings')->where('id', $listing->id)->update(['reference_number' => (int) $match[1]]);
            }
        }
        $next = max([self::FIRST_NUMBER - 1, ...array_keys($numbers)]) + 1;
        foreach ($listings as $listing) {
            if (DB::table('listings')->where('id', $listing->id)->whereNotNull('reference_number')->exists()) {
                continue;
            }
            DB::table('listings')->where('id', $listing->id)->update([
                'reference_number' => $next,
                'reference' => 'IN-'.$next,
                'legacy_reference' => $listing->reference,
            ]);
            $next++;
        }

        Schema::table('listings', function (Blueprint $table): void {
            $table->unique('reference_number', 'listings_reference_number_uq');
            $table->unique('legacy_reference', 'listings_legacy_reference_uq');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropUnique('listings_reference_number_uq');
            $table->dropUnique('listings_legacy_reference_uq');
        });
        DB::table('listings')->whereNotNull('legacy_reference')->orderBy('id')->each(function (object $listing): void {
            DB::table('listings')->where('id', $listing->id)->update(['reference' => $listing->legacy_reference]);
        });
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn(['reference_number', 'legacy_reference']);
        });
    }
};
