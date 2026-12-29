<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Help and contact-support buttons read the configured INSIDE numbers. */
class PublicSupportTest extends TestCase
{
    public function test_support_returns_configured_numbers_and_null_when_unset(): void
    {
        config([
            'inside.contact.phone' => '+963944000000', 'inside.contact.whatsapp' => '+963 955 000 000', 'inside.contact.email' => ' support@inside.sy ',
            'inside.contact.hours_ar' => 'الفريق متاح من السبت للخميس، 9 الصبح لـ 6 المسا', 'inside.contact.hours_en' => ' ',
        ]);
        $this->getJson('/api/v1/public/support')->assertOk()
            ->assertJsonPath('data.phone', '+963944000000')
            ->assertJsonPath('data.whatsapp', '+963 955 000 000')
            ->assertJsonPath('data.whatsapp_url', 'https://wa.me/963955000000')
            ->assertJsonPath('data.email', 'support@inside.sy')
            ->assertJsonPath('data.hours_ar', 'الفريق متاح من السبت للخميس، 9 الصبح لـ 6 المسا')
            ->assertJsonPath('data.hours_en', null);

        config(['inside.contact.phone' => null, 'inside.contact.whatsapp' => '', 'inside.contact.email' => null]);
        $this->getJson('/api/v1/public/support')->assertOk()
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.whatsapp', null)
            ->assertJsonPath('data.whatsapp_url', null)
            ->assertJsonPath('data.email', null);
    }
}
