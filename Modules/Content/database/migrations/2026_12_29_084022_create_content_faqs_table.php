<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «أسئلة شائعة» on «المساعدة والدعم» (Figma 1:7327), managed from the
 * dashboard and searchable in the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_faqs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('question_ar', 300);
            $table->string('question_en', 300)->nullable();
            $table->text('answer_ar');
            $table->text('answer_en')->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('created_by')->constrained('staff_users');
            $table->foreignUuid('updated_by')->nullable()->constrained('staff_users');
            $table->timestamps();
            $table->index(['is_active', 'display_order'], 'content_faqs_active_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_faqs');
    }
};
