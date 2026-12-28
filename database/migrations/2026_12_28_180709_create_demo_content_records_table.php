<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ledger of demo content (database/seeders/DemoAccountSeeder.php): every
 * row and file the demo seeder creates, so `php artisan inside:demo-purge`
 * removes exactly that content before launch and nothing else.
 *
 * - `table_name` / `key_name` / `key_value` locate a row. Files use the table
 *   `_files` (disk in `key_name`, path in `key_value`) and finished seeding
 *   sections use `_sections`.
 * - `guard_column` / `guard_hash`: a shared setting the seeder created only
 *   because none existed is removed only while that column is unchanged.
 * - `label` groups rows by seeding section; `account` marks the demo login
 *   accounts that `--keep-accounts` keeps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_content_records', function (Blueprint $table): void {
            $table->id();
            $table->string('table_name', 64);
            $table->string('key_name', 64);
            $table->string('key_value', 255);
            $table->string('model', 255)->nullable();
            $table->string('label', 40)->nullable();
            $table->string('guard_column', 64)->nullable();
            $table->char('guard_hash', 64)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['table_name', 'key_name', 'key_value'], 'demo_content_records_row_uq');
            $table->index('label', 'demo_content_records_label_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_content_records');
    }
};
