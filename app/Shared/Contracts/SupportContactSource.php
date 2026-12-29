<?php

namespace App\Shared\Contracts;

/**
 * The support channels as the team set them from the dashboard. A channel
 * left empty there is absent here, so the deployment configuration fills it.
 */
interface SupportContactSource
{
    /** @return array<'phone'|'whatsapp'|'email'|'hours_ar'|'hours_en', string> */
    public function stored(): array;
}
