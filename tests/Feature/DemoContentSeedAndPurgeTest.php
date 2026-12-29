<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoAccountSeeder;
use Database\Seeders\DemoContentLedger;
use Database\Seeders\DemoHelpContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Brokerage\Application\Services\BrokerageTermsService;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Content\Infrastructure\Persistence\Models\AppScreen;
use Modules\Content\Infrastructure\Persistence\Models\Banner;
use Modules\Content\Infrastructure\Persistence\Models\Faq;
use Modules\Content\Infrastructure\Persistence\Models\LegalPage;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityFile;
use Modules\Investments\Infrastructure\Persistence\Models\ProgressUpdate;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectUnit;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingAvailabilityCheck;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFavorite;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFeaturing;
use Modules\Moderation\Infrastructure\Persistence\Models\ListingReport;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Payments\Infrastructure\Persistence\Models\PaymentReceipt;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequest;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SocialPublicationRequest;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackage;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;
use Tests\TestCase;

/**
 * The demo seed fills every screen area, a second run changes nothing, and
 * `inside:demo-purge` removes all of it, files included.
 */
class DemoContentSeedAndPurgeTest extends TestCase
{
    use RefreshDatabase;

    private const PHONES = [
        'seeker' => '+963930000001',
        'owner' => '+963930000002',
        'office' => '+963930000003',
        'developer' => '+963930000004',
        'investment_company' => '+963930000005',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->isolateDisks();
        $this->seed(DatabaseSeeder::class);
        config([
            'identity.otp_secret' => str_repeat('s', 64),
            'identity.demo_accounts' => ['enabled' => true, 'code' => '246810', 'phones' => self::PHONES],
        ]);
    }

    public function test_the_seed_fills_every_screen_area_once_and_the_purge_removes_it(): void
    {
        $settingsBefore = DB::table('payment_settings')->pluck('key')->all();
        $this->seed(DemoAccountSeeder::class);
        $snapshot = $this->snapshot();
        $this->seed(DemoAccountSeeder::class);
        $this->assertSame($snapshot, $this->snapshot(), 'A second run must not add anything.');

        $this->assertOwnerScreens($this->user('owner'));
        $this->assertOfficeScreens($this->user('office'));
        $this->assertSeekerScreens($this->user('seeker'));
        $this->assertInvestmentScreens($this->user('developer'), $this->user('investment_company'));
        $this->getJson('/api/v1/public/offices')->assertOk()->assertJsonPath('data.pagination.total', 5);
        $this->getJson('/api/v1/public/faqs')->assertOk()->assertJsonCount(count(DemoHelpContent::faqs()), 'data.items');
        $this->getJson('/api/v1/public/legal-documents/terms')->assertOk()->assertJsonPath('data.document.title_ar', 'شروط الاستخدام');
        $this->getJson('/api/v1/public/legal-documents/privacy')->assertOk()->assertJsonPath('data.document.title_ar', 'سياسة الخصوصية');
        $this->assertSame('شروط الوساطة', app(BrokerageTermsService::class)->currentPublished()?->title_ar);
        $this->assertSame(11, Neighborhood::query()->count());
        $this->assertSame(0, Organization::query()->whereNull('logo_path')->count(), 'Every publisher card has a logo.');
        $this->assertPackagesScreens();
        $this->assertSame([], $this->demoLabels(), 'Names and descriptions read as on the screens.');

        $this->artisan('inside:demo-purge', ['--force' => true])->assertSuccessful();

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, StaffUser::query()->where('username', 'inside-demo-content')->count());
        foreach ([Listing::class, Organization::class, Subscription::class, Payment::class, PaymentReceipt::class, PropertyRequest::class,
            ServiceRequest::class, BrokerageInquiry::class, ListingReport::class, Project::class, Opportunity::class, InboxNotification::class,
            SubscriptionPromotion::class, SocialPublicationRequest::class, Faq::class, LegalPage::class, Neighborhood::class, SubscriptionPackage::class] as $model) {
            $this->assertSame(0, $model::query()->count(), $model.' should be empty after the purge.');
        }
        $this->assertSame($settingsBefore, DB::table('payment_settings')->pluck('key')->all(), 'Only the payment settings the seed added are removed.');
        $this->assertDatabaseCount(DemoContentLedger::TABLE, 0);
        $demoFiles = array_filter(Storage::disk('public')->allFiles(), fn (string $file): bool => ! str_starts_with($file, AppScreen::DIRECTORY.'/'));
        $this->assertSame([], array_values($demoFiles), 'Only the bundled splash and welcome backdrops (reference data, not demo) stay.');
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->artisan('inside:demo-purge', ['--force' => true])->expectsOutputToContain('Nothing to delete')->assertSuccessful();
    }

    public function test_a_later_run_brings_an_earlier_demo_seed_to_the_screens(): void
    {
        config(['identity.demo_accounts.phones' => ['owner' => self::PHONES['owner'], 'office' => self::PHONES['office'], 'developer' => self::PHONES['developer']]]);
        $this->seed(DemoAccountSeeder::class);
        SubscriptionPackage::query()->where('code', 'demo_professional')->update(['name_ar' => 'الباقة الاحترافية (تجريبية)']);
        SubscriptionPackageVersion::query()->whereHas('package', fn ($package) => $package->where('code', 'demo_professional'))
            ->update(['name_ar' => 'الباقة الاحترافية (تجريبية)', 'tagline_ar' => 'للمكاتب المتوسطة', 'trial_available' => false]);
        SubscriptionPackage::query()->where('code', 'demo_elite')->update(['name_ar' => 'نخبة المكاتب']);
        app(BrokerageTermsService::class)->currentPublished()?->forceFill(['title_ar' => 'شروط الوساطة (نسخة تجريبية)'])->save();
        $developer = Organization::query()->where('owner_user_id', $this->user('developer')->id)->firstOrFail();
        $developer->forceFill(['logo_path' => null, 'commercial_name' => $developer->commercial_name.' (تجريبي)'])->save();
        $listing = Listing::query()->where('status', Listing::STATUS_PUBLISHED)->firstOrFail();
        $listing->forceFill(['description' => 'إعلان تجريبي لاختبار تطبيق INSIDE.'])->save();
        ProjectUnit::query()->update(['property_type_id' => null]);
        OpportunityFile::query()->where('kind', OpportunityFile::KIND_DOCUMENT)->delete();

        $this->seed(DemoAccountSeeder::class);

        $this->assertPackagesScreens(except: ['demo_elite']);
        $this->assertSame('نخبة المكاتب', SubscriptionPackage::query()->where('code', 'demo_elite')->value('name_ar'), 'A package renamed from the dashboard is left alone.');
        $this->assertSame('شروط الوساطة', app(BrokerageTermsService::class)->currentPublished()?->title_ar);
        $this->assertNotNull($developer->refresh()->logo_path);
        $this->assertSame('شركة الإعمار للتطوير العقاري', $developer->commercial_name);
        $this->assertStringStartsWith('مساحة ', (string) $listing->refresh()->description);
        $this->assertSame([], $this->demoLabels());
        $this->assertSame(0, ProjectUnit::query()->whereNull('property_type_id')->count());
        $this->assertSame(0, Opportunity::query()->whereDoesntHave('files', fn ($files) => $files->where('kind', OpportunityFile::KIND_DOCUMENT))->count());
    }

    public function test_keep_accounts_removes_the_content_but_not_the_login_accounts(): void
    {
        config(['identity.demo_accounts.phones' => ['owner' => self::PHONES['owner']]]);
        $this->seed(DemoAccountSeeder::class);
        $this->assertGreaterThan(0, Listing::query()->count());

        $this->artisan('inside:demo-purge', ['--force' => true, '--keep-accounts' => true])->assertSuccessful();

        $this->assertSame(0, Listing::query()->count());
        $this->assertSame(0, Organization::query()->count());
        $this->assertSame(['+963930000002'], User::query()->pluck('phone')->all());
    }

    public function test_the_purge_asks_before_deleting(): void
    {
        config(['identity.demo_accounts.phones' => ['owner' => self::PHONES['owner']]]);
        $this->seed(DemoAccountSeeder::class);
        $listings = Listing::query()->count();

        $this->artisan('inside:demo-purge')->expectsConfirmation('Delete this demo content permanently?', 'no')->assertFailed();

        $this->assertSame($listings, Listing::query()->count());
    }

    public function test_production_needs_the_explicit_opt_in(): void
    {
        config(['identity.demo_accounts.phones' => ['owner' => self::PHONES['owner']]]);
        $this->app->detectEnvironment(fn (): string => 'production');

        (new DemoAccountSeeder)->setContainer($this->app)->__invoke();
        $this->assertSame(0, User::query()->count());

        config(['demo.allow_production_seed' => true]);
        (new DemoAccountSeeder)->setContainer($this->app)->__invoke();
        $this->assertSame(1, User::query()->where('phone', self::PHONES['owner'])->count());
    }

    private function assertOwnerScreens(User $owner): void
    {
        $listings = Listing::query()->where('owner_user_id', $owner->id);
        $this->assertSame(['changes_requested' => 0, 'draft' => 1, 'pending_review' => 1, 'published' => 4, 'rejected' => 1], $this->statusCounts($listings));
        $this->assertEqualsCanonicalizing([Listing::ARCHIVE_SOLD, Listing::ARCHIVE_RENTED], (clone $listings)->whereNotNull('archived_at')->pluck('archive_reason')->all());
        $this->assertSame(1, (clone $listings)->whereNotNull('pending_revision_id')->where('status', Listing::STATUS_PUBLISHED)->count(), 'An edit waits for review.');
        $this->assertSame(1, ListingAvailabilityCheck::query()->whereIn('listing_id', (clone $listings)->pluck('id'))->whereNull('responded_at')->count());
        $this->assertSame(1, ListingFeaturing::query()->whereIn('listing_id', (clone $listings)->pluck('id'))->whereNotNull('payment_id')->count());
        $this->assertEqualsCanonicalizing([Payment::STATUS_CANCELLED, Payment::STATUS_SUCCEEDED], Payment::query()->where('payer_user_id', $owner->id)->pluck('status')->all());
        $this->assertSame(1, PropertyRequest::query()->where('seeker_user_id', $owner->id)->where('status', PropertyRequest::STATUS_PENDING_REVIEW)->count());
    }

    private function assertOfficeScreens(User $owner): void
    {
        $office = Organization::query()->where('owner_user_id', $owner->id)->firstOrFail();
        $this->assertSame('verified', $office->verification_status);
        $subscription = Subscription::query()->where('organization_id', $office->id)->where('status', Subscription::STATUS_ACTIVE)->firstOrFail();
        $this->assertTrue($subscription->ends_at->between(now()->addDays(4), now()->addDays(6)), 'The renewal reminder needs an end within seven days.');

        $listings = Listing::query()->where('organization_id', $office->id);
        $this->assertSame(1, (clone $listings)->where('status', Listing::STATUS_PENDING_REVIEW)->count());
        $this->assertSame(['availability', 'over_limit'], (clone $listings)->whereNotNull('hidden_at')->orderBy('hidden_reason')->pluck('hidden_reason')->all());
        $this->assertSame(2, ListingFeaturing::query()->where('organization_id', $office->id)->whereNull('payment_id')->count());
        $this->assertEqualsCanonicalizing(['new', 'scheduled', 'published'], SocialPublicationRequest::query()->where('organization_id', $office->id)->pluck('status')->all());
        $this->assertEqualsCanonicalizing([Payment::STATUS_CANCELLED, Payment::STATUS_FAILED, Payment::STATUS_SUCCEEDED, Payment::STATUS_UNDER_REVIEW],
            Payment::query()->where('payer_user_id', $owner->id)->pluck('status')->all());
        $this->assertSame(1, PaymentReceipt::query()->whereIn('payment_id', Payment::query()->where('payer_user_id', $owner->id)->select('id'))->count());
        $this->assertSame(1, SubscriptionPromotion::query()->where('target_id', $office->id)->where('source', 'paid')->count());
        $this->assertSame(1, InboxNotification::query()->where('recipient_id', $owner->id)->where('type', 'subscription.expiring_seven_days')->count());

        $this->getJson('/api/v1/public/listings/home')->assertOk();
    }

    private function assertSeekerScreens(User $seeker): void
    {
        $requests = PropertyRequest::query()->where('seeker_user_id', $seeker->id);
        $this->assertEqualsCanonicalizing(['searching', 'offers_received', 'viewing', 'rejected', 'closed'], (clone $requests)->pluck('status')->all());
        $this->assertSame(1, (clone $requests)->whereNotNull('continuation_asked_at')->count());
        $this->assertGreaterThan(0, DB::table('property_request_matches')->whereIn('request_id', (clone $requests)->pluck('id'))->whereNull('removed_at')->count());
        $this->assertSame(5, ListingFavorite::query()->where('user_id', $seeker->id)->count());
        $this->assertEqualsCanonicalizing(['viewing', 'new'], BrokerageInquiry::query()->where('seeker_user_id', $seeker->id)->pluck('stage')->all());
        $this->assertEqualsCanonicalizing(['new', 'scheduled', 'executed', 'cancelled'],
            ServiceRequest::query()->where('requester_user_id', $seeker->id)->get()->map(fn (ServiceRequest $request): string => $request->status->value)->all());
        $this->assertSame(2, ListingReport::query()->where('reporter_user_id', $seeker->id)->whereNotNull('reference')->count());
        $this->assertGreaterThanOrEqual(5, InboxNotification::query()->where('recipient_id', $seeker->id)->distinct()->count('type'));
    }

    private function assertInvestmentScreens(User $developer, User $company): void
    {
        $this->assertSame(['changes_requested' => 1, 'pending_review' => 1, 'published' => 2, 'rejected' => 1],
            Project::query()->where('created_by_user_id', $developer->id)->pluck('status')->countBy()->sortKeys()->all());
        $this->assertEqualsCanonicalizing(['approved', 'pending_review'], ProgressUpdate::query()->pluck('status')->all());
        $opportunities = Opportunity::query()->where('created_by_user_id', $company->id);
        $this->assertSame(['pending_review' => 1, 'published' => 3, 'rejected' => 1], (clone $opportunities)->pluck('status')->countBy()->sortKeys()->all());
        $this->assertSame(1, (clone $opportunities)->whereNotNull('closed_at')->count());
        $this->assertSame(3, Interest::query()->count());
        $this->assertSame(0, ProjectUnit::query()->whereNull('property_type_id')->count(), 'Every unit names its type.');
        foreach ($opportunities->get() as $opportunity) {
            $this->assertSame(['دراسة الجدوى.pdf', 'نشرة الاكتتاب.pdf'], OpportunityFile::query()->where('opportunity_id', $opportunity->id)
                ->where('kind', OpportunityFile::KIND_DOCUMENT)->where('is_public', true)->where('mime_type', 'application/pdf')->orderBy('original_name')->pluck('original_name')->all());
        }
    }

    /**
     * The packages screens (1:14648) with the trial on Professional (1:13957)
     * and no verified badge in Basic.
     *
     * @param  list<string>  $except
     */
    private function assertPackagesScreens(array $except = []): void
    {
        $expected = [
            'demo_basic' => ['أساسية', 'للعقارات القليلة', 10, 2, 0, false, false],
            'demo_professional' => ['احترافية', 'للمكاتب النشطة', 25, 5, 4, true, true],
            'demo_elite' => ['نخبة', 'للمكاتب الكبيرة', 60, 12, 10, false, true],
        ];
        foreach (array_diff_key($expected, array_flip($except)) as $code => $values) {
            $version = SubscriptionPackageVersion::query()->where('status', SubscriptionPackageVersion::STATUS_PUBLISHED)
                ->whereHas('package', fn ($package) => $package->where('code', $code))->firstOrFail();
            $this->assertSame($values, [$version->name_ar, $version->tagline_ar, $version->listing_limit, $version->featured_credit,
                $version->social_publication_quota, $version->trial_available, $version->includes_verified_badge], $code);
            $this->assertSame($values[0], $version->package->name_ar, $code);
        }
    }

    /** @return list<string> Names and descriptions still marked as demo. */
    private function demoLabels(): array
    {
        return array_values(array_filter([
            ...Organization::query()->pluck('commercial_name')->all(),
            ...Project::query()->pluck('name')->all(), ...Project::query()->pluck('description')->all(),
            ...Opportunity::query()->pluck('title')->all(), ...Opportunity::query()->pluck('underlying_description')->all(),
            ...Listing::query()->pluck('description')->all(), ...Banner::query()->pluck('title_ar')->all(),
        ], fn (?string $text): bool => $text !== null && (str_contains($text, 'تجريبي') || str_contains($text, 'INSIDE.'))));
    }

    /** @return array<string, int> */
    private function statusCounts($query): array
    {
        $counts = ['changes_requested' => 0, 'draft' => 0, 'pending_review' => 0, 'published' => 0, 'rejected' => 0];

        return array_merge($counts, (clone $query)->pluck('status')->countBy()->all());
    }

    /** @return array<string, int> */
    private function snapshot(): array
    {
        return [
            'users' => User::query()->count(),
            'listings' => Listing::query()->count(),
            'payments' => Payment::query()->count(),
            'requests' => PropertyRequest::query()->count(),
            'projects' => Project::query()->count(),
            'ledger' => DB::table(DemoContentLedger::TABLE)->count(),
        ];
    }

    private function user(string $role): User
    {
        return User::query()->where('phone', self::PHONES[$role])->firstOrFail();
    }

    /**
     * Fake `local` and `public` disks in a directory of this test's own:
     * `Storage::fake()` shares storage/framework/testing/disks with test
     * runs in other processes, which may empty it while the seed writes.
     */
    private function isolateDisks(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inside-demo-disks-'.Str::lower(Str::random(10));
        foreach (['local', 'public'] as $disk) {
            Storage::set($disk, Storage::createLocalDriver(['root' => $root.DIRECTORY_SEPARATOR.$disk], $disk));
        }
        $this->beforeApplicationDestroyed(fn (): bool => File::deleteDirectory($root));
    }
}
