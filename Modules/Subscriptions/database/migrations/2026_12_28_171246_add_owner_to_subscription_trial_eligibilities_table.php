<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The registration number is optional at approval, so a trial claim is also
 * keyed by the owner's account: one trial per registration when there is
 * one, and one per owner account in every case. Like the registration hash,
 * the owner id outlives the organization.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_trial_eligibilities', function (Blueprint $table): void {
            $table->uuid('owner_user_id')->nullable()->after('commercial_registration_hash');
        });
        Schema::table('subscription_trial_eligibilities', function (Blueprint $table): void {
            $table->string('commercial_registration_hash', 64)->nullable()->change();
        });

        $claims = DB::table('subscription_trial_eligibilities as eligibility')
            ->join('organizations', 'organizations.id', '=', 'eligibility.organization_id')
            ->orderBy('eligibility.claimed_at')->orderBy('eligibility.id')
            ->get(['eligibility.id', 'organizations.owner_user_id']);
        $owners = [];
        foreach ($claims as $claim) {
            if ($claim->owner_user_id === null || isset($owners[$claim->owner_user_id])) {
                continue;
            }
            $owners[$claim->owner_user_id] = true;
            DB::table('subscription_trial_eligibilities')->where('id', $claim->id)->update(['owner_user_id' => $claim->owner_user_id]);
        }

        Schema::table('subscription_trial_eligibilities', function (Blueprint $table): void {
            $table->unique('owner_user_id', 'trial_eligibility_owner_uq');
        });
    }

    /** The registration hash stays nullable: claims made without one are kept. */
    public function down(): void
    {
        Schema::table('subscription_trial_eligibilities', function (Blueprint $table): void {
            $table->dropUnique('trial_eligibility_owner_uq');
        });
        Schema::table('subscription_trial_eligibilities', function (Blueprint $table): void {
            $table->dropColumn('owner_user_id');
        });
    }
};
