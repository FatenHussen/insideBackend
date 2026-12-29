<?php

namespace Modules\Settings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Tests\TestCase;

/**
 * «المساعدة والدعم» (Figma 1:7327): the team edits the support channels from
 * the dashboard; an empty field keeps the deployment's configured value.
 */
class SupportContactSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        config(['inside.contact.phone' => '+963944000000', 'inside.contact.whatsapp' => null, 'inside.contact.email' => 'support@inside.sy', 'inside.contact.hours_ar' => null]);
    }

    public function test_the_dashboard_sets_the_support_channels_and_empty_ones_fall_back(): void
    {
        $this->getJson('/api/v1/public/support')->assertOk()->assertJsonPath('data.phone', '+963944000000')->assertJsonPath('data.whatsapp', null);

        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->givePermissionTo('settings.view');
        $this->actingAsStaff($staff)->getJson('/api/v1/admin/settings/support-contact')->assertOk()
            ->assertJsonPath('data.stored.phone', null)
            ->assertJsonPath('data.effective.phone', '+963944000000');
        $this->patchJson('/api/v1/admin/settings/support-contact', ['whatsapp' => '+963955000000'])->assertForbidden();

        $staff->givePermissionTo('settings.manage');
        $this->actingAsStaff($staff)->patchJson('/api/v1/admin/settings/support-contact', [
            'whatsapp' => '+963 955 000 000', 'hours_ar' => 'الفريق متاح من السبت للخميس، 9 الصبح لـ 6 المسا', 'email' => ' ',
        ])->assertOk()
            ->assertJsonPath('data.stored.whatsapp', '+963 955 000 000')
            ->assertJsonPath('data.stored.email', null)
            ->assertJsonPath('data.effective.email', 'support@inside.sy');
        $this->patchJson('/api/v1/admin/settings/support-contact', ['email' => 'not an email', 'phone' => 'call us'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'phone'], 'error.details');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'settings.support_contact_updated']);

        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/support')->assertOk()
            ->assertJsonPath('data.phone', '+963944000000')
            ->assertJsonPath('data.whatsapp', '+963 955 000 000')
            ->assertJsonPath('data.whatsapp_url', 'https://wa.me/963955000000')
            ->assertJsonPath('data.hours_ar', 'الفريق متاح من السبت للخميس، 9 الصبح لـ 6 المسا');
    }
}
