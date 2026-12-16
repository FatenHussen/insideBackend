<?php

namespace Tests\Feature;

use Database\Seeders\StaffAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Tests\TestCase;

/** Staff accounts come from .env only, are created once and are never overwritten. */
class StaffAccountSeederTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Strong-Seed-Password-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_nothing_is_created_without_configured_credentials(): void
    {
        $this->seed(StaffAccountSeeder::class);

        $this->assertDatabaseCount('staff_users', 0);
    }

    public function test_admin_and_team_accounts_are_created_with_their_roles_and_can_start_signing_in(): void
    {
        config([
            'identity.seed_staff.admin' => ['email' => 'Maria@Admin.com', 'password' => self::PASSWORD, 'username' => null, 'full_name' => 'Maria'],
            'identity.seed_staff.reviewer' => ['email' => 'reviewer@insidesy.com', 'password' => self::PASSWORD, 'username' => 'rev', 'full_name' => null],
            // An incomplete entry is skipped.
            'identity.seed_staff.sales' => ['email' => 'sales@insidesy.com', 'password' => null, 'username' => null, 'full_name' => null],
        ]);

        $this->seed(StaffAccountSeeder::class);

        $admin = StaffUser::query()->where('email', 'maria@admin.com')->firstOrFail();
        $this->assertSame('maria', $admin->username);
        $this->assertTrue($admin->hasRole('admin', 'staff'));
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->password));
        $this->assertTrue(StaffUser::query()->where('username', 'rev')->firstOrFail()->hasRole('reviewer', 'staff'));
        $this->assertDatabaseMissing('staff_users', ['email' => 'sales@insidesy.com']);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.seeded', 'target_id' => $admin->id]);

        // The seeded administrator passes the password step and is asked for MFA.
        $this->postJson('/api/v1/admin/auth/login', ['login' => 'maria@admin.com', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.mfa_required', true);
    }

    public function test_re_running_never_resets_an_existing_password_or_adds_a_second_administrator(): void
    {
        config(['identity.seed_staff.admin' => ['email' => 'maria@admin.com', 'password' => self::PASSWORD, 'username' => 'maria', 'full_name' => 'Maria']]);
        $this->seed(StaffAccountSeeder::class);

        config(['identity.seed_staff.admin.password' => 'Another-Strong-Pass-99!']);
        $this->seed(StaffAccountSeeder::class);
        $this->assertTrue(Hash::check(self::PASSWORD, StaffUser::query()->where('username', 'maria')->firstOrFail()->password));

        config(['identity.seed_staff.admin' => ['email' => 'second@admin.com', 'password' => self::PASSWORD, 'username' => 'second', 'full_name' => 'Second']]);
        $this->seed(StaffAccountSeeder::class);
        $this->assertDatabaseMissing('staff_users', ['email' => 'second@admin.com']);
        $this->assertDatabaseCount('staff_users', 1);
    }

    public function test_a_weak_password_stops_the_seed_with_an_explicit_error(): void
    {
        config(['identity.seed_staff.admin' => ['email' => 'maria@admin.com', 'password' => 'password', 'username' => null, 'full_name' => 'Maria']]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('[admin]');

        $this->seed(StaffAccountSeeder::class);
    }
}
