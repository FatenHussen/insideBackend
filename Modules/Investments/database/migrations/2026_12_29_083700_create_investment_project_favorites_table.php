<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The heart on the project screen (1:4613): a signed-in customer saves a
 * project once; saving again changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_project_favorites', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('identity_users')->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('investment_projects')->cascadeOnDelete();
            $table->dateTime('favorited_at');
            $table->timestamps();
            $table->unique(['user_id', 'project_id'], 'investment_project_favorites_uq');
            $table->index(['user_id', 'favorited_at'], 'investment_project_favorites_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_project_favorites');
    }
};
