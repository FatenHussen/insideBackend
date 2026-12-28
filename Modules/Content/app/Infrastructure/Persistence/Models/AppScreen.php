<?php

namespace Modules\Content\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One pre-auth app screen (splash or welcome) whose copy and background
 * image the dashboard edits. The app falls back to its bundled design when
 * `image_path` is empty.
 *
 * @property string $id
 * @property string $key
 * @property string|null $image_path
 * @property string|null $tagline_ar
 * @property string|null $tagline_en
 * @property string|null $location_ar
 * @property string|null $location_en
 * @property string|null $headline_ar
 * @property string|null $headline_en
 * @property string|null $body_ar
 * @property string|null $body_en
 * @property string|null $primary_cta_ar
 * @property string|null $primary_cta_en
 * @property string|null $secondary_cta_ar
 * @property string|null $secondary_cta_en
 * @property string|null $tertiary_cta_ar
 * @property string|null $tertiary_cta_en
 * @property string|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class AppScreen extends Model
{
    use HasUuids;

    public const DISK = 'public';

    public const DIRECTORY = 'content/app-screens';

    public const SPLASH = 'splash';

    public const WELCOME = 'welcome';

    /** @var list<string> */
    public const KEYS = [self::SPLASH, self::WELCOME];

    /** @var list<string> */
    public const SPLASH_FIELDS = ['tagline_ar', 'tagline_en', 'location_ar', 'location_en'];

    /** @var list<string> */
    public const WELCOME_FIELDS = [
        'headline_ar', 'headline_en', 'body_ar', 'body_en',
        'primary_cta_ar', 'primary_cta_en', 'secondary_cta_ar', 'secondary_cta_en',
        'tertiary_cta_ar', 'tertiary_cta_en',
    ];

    /** @var list<string> */
    public const AUDITED_FIELDS = [
        'key', 'image_path',
        'tagline_ar', 'tagline_en', 'location_ar', 'location_en',
        'headline_ar', 'headline_en', 'body_ar', 'body_en',
        'primary_cta_ar', 'primary_cta_en', 'secondary_cta_ar', 'secondary_cta_en',
        'tertiary_cta_ar', 'tertiary_cta_en',
    ];

    protected $table = 'content_app_screens';

    protected $guarded = ['*'];

    /** Creates the two screens with the approved design copy when they are missing. */
    public static function ensure(): void
    {
        $existing = self::query()->pluck('key')->all();

        foreach (self::defaults() as $key => $attributes) {
            if (in_array($key, $existing, true)) {
                continue;
            }

            $screen = (new self)->forceFill(['key' => $key] + $attributes);
            $screen->setUniqueIds();
            $now = $screen->freshTimestampString();
            self::query()->insertOrIgnore($screen->getAttributes() + ['created_at' => $now, 'updated_at' => $now]);
        }
    }

    public static function findByKey(string $key): self
    {
        self::ensure();

        return self::query()->where('key', $key)->firstOrFail();
    }

    /** @return list<string> */
    public function editableFields(): array
    {
        return $this->key === self::SPLASH ? self::SPLASH_FIELDS : self::WELCOME_FIELDS;
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return $this->only(self::AUDITED_FIELDS);
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function defaults(): array
    {
        return [
            self::SPLASH => [
                'tagline_ar' => 'من زاوية مختلفة',
                'tagline_en' => 'From a different angle',
                'location_ar' => 'دمشق · سوريا',
                'location_en' => 'Damascus · Syria',
            ],
            self::WELCOME => [
                'headline_ar' => 'بيتك القادم، من زاوية مختلفة',
                'headline_en' => 'Your next home, from a different angle',
                'body_ar' => 'عقارات موثوقة ومراجَعة في دمشق وريفها',
                'body_en' => 'Trusted, reviewed properties in Damascus and its countryside',
                'primary_cta_ar' => 'ابدأ الآن',
                'primary_cta_en' => 'Get started',
                'secondary_cta_ar' => 'تصفّح كزائر',
                'secondary_cta_en' => 'Browse as guest',
                'tertiary_cta_ar' => 'تسجيل الدخول',
                'tertiary_cta_en' => 'Sign in',
            ],
        ];
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
