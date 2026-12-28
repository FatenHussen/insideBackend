<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Help and contact-support buttons read the configured INSIDE numbers. */
class PublicSupportTest extends TestCase
{
    public function test_support_returns_configured_numbers_and_null_when_unset(): void
    {
        config(['inside.contact.phone' => '+963944000000', 'inside.contact.whatsapp' => '+963955000000']);
        $this->getJson('/api/v1/public/support')->assertOk()
            ->assertJsonPath('data.phone', '+963944000000')
            ->assertJsonPath('data.whatsapp', '+963955000000');

        config(['inside.contact.phone' => null, 'inside.contact.whatsapp' => '']);
        $this->getJson('/api/v1/public/support')->assertOk()
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.whatsapp', null);
    }
}
