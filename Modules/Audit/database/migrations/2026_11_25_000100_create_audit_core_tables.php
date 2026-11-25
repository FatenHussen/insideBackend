<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('event_type', 120)->index();
            $table->string('actor_type')->nullable();
            $table->uuid('actor_id')->nullable();
            $table->string('target_type')->nullable();
            $table->uuid('target_id')->nullable();
            $table->uuid('request_id')->nullable()->index();
            $table->json('metadata');
            $table->json('before_values');
            $table->json('after_values');
            $table->timestamp('occurred_at', 6)->index();
            $table->index(['actor_type', 'actor_id', 'occurred_at'], 'audit_actor_time');
            $table->index(['target_type', 'target_id', 'occurred_at'], 'audit_target_time');
        });

        Schema::create('sensitive_access_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('actor_type');
            $table->uuid('actor_id');
            $table->string('target_type');
            $table->uuid('target_id');
            $table->string('field', 120);
            $table->string('purpose', 500);
            $table->uuid('request_id')->nullable()->index();
            $table->json('metadata');
            $table->timestamp('occurred_at', 6)->index();
            $table->index(['actor_id', 'occurred_at']);
            $table->index(['target_type', 'target_id', 'occurred_at'], 'sensitive_target_time');
        });

        foreach (['audit_logs', 'sensitive_access_logs'] as $table) {
            foreach (['UPDATE' => 'update', 'DELETE' => 'delete'] as $operation => $suffix) {
                if (DB::getDriverName() === 'sqlite') {
                    DB::unprepared("CREATE TRIGGER {$table}_no_{$suffix} BEFORE {$operation} ON {$table} BEGIN SELECT RAISE(ABORT, 'Audit records are append-only'); END");
                } elseif (DB::getDriverName() === 'mysql') {
                    DB::unprepared("CREATE TRIGGER {$table}_no_{$suffix} BEFORE {$operation} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit records are append-only'");
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['audit_logs', 'sensitive_access_logs'] as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_delete");
        }

        Schema::dropIfExists('sensitive_access_logs');
        Schema::dropIfExists('audit_logs');
    }
};
