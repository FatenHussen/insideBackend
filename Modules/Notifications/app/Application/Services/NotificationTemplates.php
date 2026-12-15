<?php

namespace Modules\Notifications\Application\Services;

use InvalidArgumentException;

/**
 * Localised wording for every notification type.
 *
 * Each owning module registers its own templates from its service provider,
 * so a module's wording lives beside the action that triggers it. `:name`
 * placeholders are replaced from the dispatch data. `screen` names the app
 * screen the notification opens (FR-NTF-01 AC-1).
 *
 * @phpstan-type Template array{category: string, screen: string, title_ar: string, title_en: string, body_ar: string, body_en: string}
 */
final class NotificationTemplates
{
    /** @var array<string, Template> */
    private array $templates = [];

    /** @param array<string, Template> $templates */
    public function register(array $templates): void
    {
        foreach ($templates as $type => $template) {
            if (! in_array($template['category'], ['operational', 'marketing'], true)) {
                throw new InvalidArgumentException("Notification template [$type] has an invalid category.");
            }
            $this->templates[$type] = $template;
        }
    }

    public function has(string $type): bool
    {
        return isset($this->templates[$type]);
    }

    /**
     * A list value (such as the ids a digest covers) is deep-link data only
     * and never a placeholder.
     *
     * @param  array<string, scalar|list<scalar>|null>  $data
     * @return Template
     */
    public function render(string $type, array $data): array
    {
        $template = $this->templates[$type] ?? throw new InvalidArgumentException("Unknown notification type [$type].");

        $replacements = [];
        foreach ($data as $key => $value) {
            if (! is_array($value)) {
                $replacements[':'.$key] = (string) $value;
            }
        }
        // Longest keys first so `:reference_number` is not cut by `:reference`.
        uksort($replacements, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach (['title_ar', 'title_en', 'body_ar', 'body_en'] as $field) {
            $template[$field] = strtr($template[$field], $replacements);
        }

        return $template;
    }

    /** @return array<string, Template> */
    public function all(): array
    {
        return $this->templates;
    }
}
