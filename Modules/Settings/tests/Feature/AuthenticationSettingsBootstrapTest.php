<?php

namespace Modules\Settings\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Identity\Domain\Contracts\AuthenticationSettings;
use Modules\Settings\Domain\Rules\AuthenticationSettingSchema;
use Tests\TestCase;

class AuthenticationSettingsBootstrapTest extends TestCase
{
    public function test_defaults_are_available_before_settings_migration(): void
    {
        config(['database.connections.settings_bootstrap' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        DB::setDefaultConnection('settings_bootstrap');
        Schema::clearResolvedInstance('db.schema');

        $this->assertSame(AuthenticationSettingSchema::DEFAULTS, app(AuthenticationSettings::class)->all());
    }

    public function test_database_connection_errors_are_not_silently_replaced_by_defaults(): void
    {
        config(['database.connections.settings_unavailable' => ['driver' => 'sqlite', 'database' => storage_path('nonexistent-settings-database.sqlite'), 'prefix' => '']]);
        DB::setDefaultConnection('settings_unavailable');
        Schema::clearResolvedInstance('db.schema');

        $this->expectException(QueryException::class);
        app(AuthenticationSettings::class)->all();
    }
}
