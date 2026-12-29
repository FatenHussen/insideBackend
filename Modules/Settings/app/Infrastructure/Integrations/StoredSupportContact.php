<?php

namespace Modules\Settings\Infrastructure\Integrations;

use App\Shared\Contracts\SupportContactSource;
use Illuminate\Support\Facades\Schema;
use Modules\Settings\Infrastructure\Persistence\Models\SupportContactSettings;

/** The dashboard's support channels for SupportContact; empty fields are left to the configuration. */
final class StoredSupportContact implements SupportContactSource
{
    public function stored(): array
    {
        // Before the table is migrated the configuration alone applies; a database error is not hidden.
        if (! Schema::hasTable('support_contact_settings')) {
            return [];
        }
        $settings = SupportContactSettings::query()->find(SupportContactSettings::SINGLETON_ID);
        if ($settings === null) {
            return [];
        }

        $stored = [];
        foreach (SupportContactSettings::FIELDS as $field) {
            $value = $settings->getAttribute($field);
            if (is_string($value) && trim($value) !== '') {
                $stored[$field] = trim($value);
            }
        }

        return $stored;
    }
}
