<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Brokerage\Application\Services\InquiryFollowUp;
use Modules\Brokerage\Application\Services\InquiryIntake;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Content\Infrastructure\Persistence\Models\Banner;
use Modules\Content\Infrastructure\Persistence\Models\Faq;
use Modules\Content\Infrastructure\Persistence\Models\LegalPage;
use Modules\Identity\Application\Services\DemoAccounts;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Application\Services\InterestRegistry;
use Modules\Investments\Application\Services\InvestmentDisclaimer;
use Modules\Investments\Application\Services\InvestmentMediaStore;
use Modules\Investments\Application\Services\OpportunityPublishing;
use Modules\Investments\Application\Services\ProgressUpdates;
use Modules\Investments\Application\Services\ProjectPublishing;
use Modules\Investments\Database\Seeders\InvestmentDisclaimerSeeder;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityFile;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectMedia;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectUnit;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask as InvestmentReviewTask;
use Modules\Listings\Application\Services\ListingFeaturingService;
use Modules\Listings\Application\Services\ListingPublishing;
use Modules\Listings\Application\Services\ListingVisibility;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingAvailabilityCheck;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFavorite;
use Modules\Moderation\Infrastructure\Persistence\Models\ReviewTask;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Organizations\Database\Seeders\CapabilityDocumentRequirementSeeder;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Modules\Payments\Application\Services\PaymentCheckout;
use Modules\Payments\Application\Services\PaymentSettings;
use Modules\Payments\Application\Services\PaymentSettlement;
use Modules\PropertyRequests\Application\Services\ContinuationCheck;
use Modules\PropertyRequests\Application\Services\RequestInbox;
use Modules\PropertyRequests\Application\Services\RequestMatching;
use Modules\PropertyRequests\Application\Services\RequestOffers;
use Modules\PropertyRequests\Application\Services\SeekerRequests;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestOffer;
use Modules\Services\Application\Services\ServiceRequestWorkflow;
use Modules\Services\Database\Seeders\ServicesDatabaseSeeder;
use Modules\Services\Domain\ServiceRequestStatus;
use Modules\Services\Infrastructure\Persistence\Models\ServiceType;
use Modules\Subscriptions\Application\Services\SocialPublicationService;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionExpiryNotice;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;
use RuntimeException;

/**
 * Demo content for every approved app screen (`config('identity.demo_accounts')`):
 *
 *     php artisan db:seed --class=DemoAccountSeeder
 *     php artisan inside:demo-purge          # before launch
 *
 * - Nothing happens unless demo accounts are enabled with a six-digit code.
 *   In production it also needs INSIDE_DEMO_SEED_ALLOW_PRODUCTION=true.
 * - A role is seeded only when its phone is set and no account holds it yet;
 *   an existing account is never changed, so a re-run is safe.
 * - Content goes through the same services as the app and the dashboard.
 *   Staff decisions are made by a suspended "demo content" staff record that
 *   cannot sign in. History (approved weeks ago, an availability question
 *   already asked) is created by running those services at an earlier time.
 * - Every row and file created is recorded in `demo_content_records`, which
 *   `inside:demo-purge` uses to remove exactly this content.
 * - Without login accounts, four more verified offices fill the offices strip
 *   and directory; their owners have deliberately invalid phone numbers.
 */
class DemoAccountSeeder extends Seeder
{
    use DemoSeedingToolkit;

    /** Sections in order: later sections link to content of earlier ones. */
    private const ROLES = ['owner', 'office', 'seeker', 'developer', 'investment_company'];

    /**
     * Starter neighborhoods for the location pickers, by region code: code,
     * Arabic and English name. Added only while the catalog has none.
     *
     * @var array<string, list<array{0: string, 1: string, 2: string}>>
     */
    private const DEMO_NEIGHBORHOODS = [
        'damascus-mazzeh' => [
            ['damascus-mazzeh-western-villas', 'فيلات غربية', 'Western Villas'],
            ['damascus-mazzeh-eastern-villas', 'فيلات شرقية', 'Eastern Villas'],
            ['damascus-mazzeh-86', 'المزة 86', 'Mazzeh 86'],
            ['damascus-mazzeh-sheikh-saad', 'الشيخ سعد', 'Sheikh Saad'],
            ['damascus-mazzeh-highway', 'أوتوستراد المزة', 'Mazzeh Highway'],
            ['damascus-mazzeh-jabal', 'المزة جبل', 'Mazzeh Jabal'],
        ],
        'damascus-kafr-souseh' => [
            ['damascus-kafr-souseh-village', 'كفرسوسة البلد', 'Kafr Souseh Village'],
            ['damascus-kafr-souseh-southern-ring', 'المتحلق الجنوبي', 'Southern Ring Road'],
            ['damascus-kafr-souseh-lawan', 'اللوان', 'Al-Lawan'],
        ],
        'damascus-malki' => [
            ['damascus-malki-square', 'ساحة المالكي', 'Malki Square'],
            ['damascus-malki-jisr-abyad', 'الجسر الأبيض', 'Jisr al-Abyad'],
        ],
    ];

    /** @var array<string, string> */
    private const ROLE_NAMES = [
        'owner' => 'محمد (مالك تجريبي)',
        'office' => 'أحمد (مكتب تجريبي)',
        'seeker' => 'سارة (باحثة تجريبية)',
        'developer' => 'خالد (مطوّر تجريبي)',
        'investment_company' => 'ليلى (شركة استثمار تجريبية)',
    ];

    public function run(DemoAccounts $demoAccounts): void
    {
        if (app()->isProduction()) {
            if (! $this->productionSeedAllowed()) {
                $this->command?->error('Demo content is not seeded in production unless INSIDE_DEMO_SEED_ALLOW_PRODUCTION=true.');

                return;
            }
            $this->command?->warn('PRODUCTION: seeding demo content that real users can see. Remove it before launch with `php artisan inside:demo-purge`.');
        }
        if (! $demoAccounts->enabled()) {
            $this->command?->warn('Demo accounts are off. Set INSIDE_DEMO_ACCOUNTS_ENABLED=true and a six-digit INSIDE_DEMO_OTP_CODE first.');

            return;
        }
        if (! DemoContentLedger::available()) {
            throw new RuntimeException('The demo content ledger table is missing. Run `php artisan migrate` first.');
        }
        foreach ($demoAccounts->invalidPhones() as $role => $phone) {
            $this->command?->warn("The demo phone for [$role] is not a valid number and was skipped: $phone");
        }
        if (! PropertyType::query()->where('code', 'apartment')->exists() || ! Region::query()->where('code', 'damascus-mazzeh')->exists()) {
            throw new RuntimeException('The catalog reference data is missing. Run `php artisan db:seed` first.');
        }

        /**
         * Reference data the demo content builds on (permissions, the four
         * services, capability documents, the investment disclaimer). Each of
         * these seeders is idempotent and adds no business content, so a
         * server that never ran `db:seed` still gets a complete demo.
         */
        $this->call([
            AccessControlDatabaseSeeder::class,
            ServicesDatabaseSeeder::class,
            CapabilityDocumentRequirementSeeder::class,
            InvestmentDisclaimerSeeder::class,
        ]);

        $this->startedAt = CarbonImmutable::now();
        $this->workDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inside-demo-seed-'.Str::lower(Str::random(8));
        File::ensureDirectoryExists($this->workDirectory);
        $this->ledger = new DemoContentLedger;
        $phones = $demoAccounts->phones();
        $rows = [];
        $created = [];

        try {
            $this->ledger->start();
            $this->ledger->label('shared');
            $this->reviewer = $this->contentReviewer();

            if (! $this->ledger->hasSection('help_content')) {
                $this->ledger->label('help_content');
                $added = $this->seedHelpContent();
                $this->ledger->markSection('help_content');
                $rows[] = ['help_content', '-', 'أسئلة شائعة وشروط وخصوصية', $added ? 'created' : 'already set in the dashboard; left unchanged'];
            }

            if (! $this->ledger->hasSection('neighborhoods')) {
                $this->ledger->label('neighborhoods');
                $added = $this->seedNeighborhoods();
                $this->ledger->markSection('neighborhoods');
                $rows[] = ['neighborhoods', '-', 'أحياء للاختيار', $added ? 'created' : 'already set in the dashboard; left unchanged'];
            }

            if (! $this->ledger->hasSection('offices') && $phones !== []) {
                $this->ledger->label('offices');
                $this->seedDirectoryOffices();
                $this->ledger->markSection('offices');
                $rows[] = ['offices', '-', 'مكاتب إضافية للدليل', 'created'];
            }

            foreach (self::ROLES as $role) {
                $phone = $phones[$role] ?? null;
                if ($phone === null) {
                    continue;
                }
                $existing = User::query()->where('phone', $phone)->first();
                if ($existing instanceof User) {
                    $rows[] = [$role, $phone, (string) $existing->display_name, $this->existingState($role, $existing)];

                    continue;
                }
                $this->ledger->label($role);
                $user = match ($role) {
                    'owner' => $this->seedOwner($phone),
                    'office' => $this->seedOffice($phone),
                    'seeker' => $this->seedSeeker($phone),
                    'developer' => $this->seedDeveloper($phone),
                    'investment_company' => $this->seedInvestmentCompany($phone, $phones['seeker'] ?? null),
                };
                $this->ledger->markSection($role);
                $created[] = $role;
                $rows[] = [$role, $phone, (string) $user->display_name, 'created'];

                if ($role === 'seeker') {
                    // The «still looking?» question, as the daily 08:00 job would ask it now.
                    $this->ledger->paused(fn (): array => app(ContinuationCheck::class)->run());
                }
            }

            if (array_intersect(['owner', 'office'], $created) !== []) {
                $this->askAvailabilityQuestions();
            }

            $this->ledger->label('shared');
            $rows = [...$rows, ...$this->alignEarlierDemoContent()];
        } finally {
            $this->ledger->stop();
            File::deleteDirectory($this->workDirectory);
        }

        $this->command?->table(['Role', 'Phone', 'Name', 'Result'], $rows);
        $this->command?->info('Sign in with these phones and the code in INSIDE_DEMO_OTP_CODE. Remove everything before launch with `php artisan inside:demo-purge`.');
    }

    /**
     * Starter FAQs (1:7327) and published terms and privacy texts (1:7444),
     * each only while the dashboard has none. They are written by the first
     * active staff account when there is one, so an admin's later edits never
     * depend on the demo reviewer. An FAQ is guarded on `updated_by`: once
     * edited from the dashboard, the purge keeps it.
     */
    private function seedHelpContent(): bool
    {
        $author = (string) (StaffUser::query()->where('status', 'active')->where('username', '!=', 'inside-demo-content')
            ->orderBy('created_at')->value('id') ?? $this->reviewer->id);
        $added = false;

        if (! Faq::query()->exists()) {
            foreach (DemoHelpContent::faqs() as $index => $faq) {
                $record = $this->ledger->paused(fn (): Faq => Faq::query()->create($faq + [
                    'display_order' => ($index + 1) * 10, 'is_active' => true, 'created_by' => $author,
                ]));
                $this->ledger->recordRow($record->getTable(), $record->getKeyName(), (string) $record->getKey(), 'updated_by', model: Faq::class);
            }
            $this->command?->warn('No FAQ existed: starter questions were added. Edit them from the dashboard.');
            $added = true;
        }

        $documents = [
            LegalPage::TYPE_TERMS => [DemoHelpContent::terms(), config('identity.terms_version')],
            LegalPage::TYPE_PRIVACY => [DemoHelpContent::privacy(), config('identity.privacy_policy_version')],
        ];
        foreach ($documents as $type => [$text, $configuredVersion]) {
            if (LegalPage::current($type) !== null) {
                continue;
            }
            $version = is_string($configuredVersion) && preg_match('/^[A-Za-z0-9._-]{1,40}$/', $configuredVersion) === 1 ? $configuredVersion : 'demo-1';
            if (LegalPage::query()->where('type', $type)->where('version', $version)->exists()) {
                continue;
            }
            LegalPage::query()->create($text + [
                'type' => $type, 'version' => $version, 'created_by' => $author,
                'published_at' => CarbonImmutable::now(), 'published_by' => $author,
            ]);
            $this->command?->warn("No {$type} text was published: a starter version {$version} was published. Publish the approved text from the dashboard before launch.");
            $added = true;
        }

        return $added;
    }

    /** UC-02 location pickers: {@see self::DEMO_NEIGHBORHOODS}, only while the catalog has no neighborhood. */
    private function seedNeighborhoods(): bool
    {
        if (Neighborhood::query()->exists()) {
            return false;
        }
        foreach (self::DEMO_NEIGHBORHOODS as $region => $neighborhoods) {
            $regionId = Region::query()->where('code', $region)->value('id');
            if ($regionId === null) {
                continue;
            }
            foreach ($neighborhoods as $index => [$code, $nameAr, $nameEn]) {
                Neighborhood::query()->create([
                    'region_id' => $regionId, 'code' => $code, 'name_ar' => $nameAr, 'name_en' => $nameEn,
                    'display_order' => ($index + 1) * 10, 'is_active' => true,
                ]);
            }
        }
        $this->command?->warn('No neighborhood existed: starter neighborhoods were added. Curate them from the dashboard.');

        return true;
    }

    /**
     * Brings content an earlier run of this seeder created up to the approved
     * screens. Each step touches only demo records the dashboard has not
     * changed, so it runs every time and does nothing once applied.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private function alignEarlierDemoContent(): array
    {
        $rows = [];
        $packages = $this->alignDemoPackages();
        if ($packages > 0) {
            $rows[] = ['packages', '-', 'أساسية، احترافية، نخبة', $packages.' updated to the packages screens'];
        }
        if ($this->replaceDemoBrokerageTerms()) {
            $rows[] = ['brokerage_terms', '-', 'شروط الوساطة', 'placeholder replaced with the starter text'];
        }
        $relabelled = $this->dropDemoLabels();
        if ($relabelled > 0) {
            $rows[] = ['labels', '-', 'أسماء وأوصاف', $relabelled.' records no longer marked «تجريبي»'];
        }
        $units = ProjectUnit::query()->whereIn('project_id', $this->ledger->ids('investment_projects'))->whereNull('property_type_id')
            ->update(['property_type_id' => PropertyType::query()->where('code', 'apartment')->value('id')]);
        if ($units > 0) {
            $rows[] = ['project_units', '-', 'وحدات المشاريع', $units.' units typed as apartments'];
        }
        $documents = $this->opportunityDocuments();
        if ($documents > 0) {
            $rows[] = ['opportunity_files', '-', 'نشرة الاكتتاب ودراسة الجدوى', $documents.' opportunities given their PDFs'];
        }
        if (Schema::hasColumn('organizations', 'past_projects_count')) {
            $developers = OrganizationCapability::query()->where('type', OrganizationCapability::TYPE_DEVELOPER)->select('organization_id');
            Organization::query()->whereIn('id', $this->ledger->ids('organizations'))->whereIn('id', $developers)
                ->whereNull('past_projects_count')->update(['past_projects_count' => 12]);
        }
        $organizations = Organization::query()->whereIn('id', $this->ledger->ids('organizations'))
            ->where(fn ($query) => $query->whereNull('logo_path')->orWhereNull('cover_path'))->get();
        foreach ($organizations as $organization) {
            $organization->forceFill([
                'logo_path' => $organization->logo_path ?? $this->image('logo', 320, 320)->store('organization-logos/'.$organization->id, 'public'),
                'cover_path' => $organization->cover_path ?? $this->image('cover', 960, 480)->store('organization-covers/'.$organization->id, 'public'),
            ])->save();
            $rows[] = ['organization', '-', (string) $organization->commercial_name, 'logo and cover added'];
        }

        return $rows;
    }

    /**
     * Earlier seeds marked names with «(تجريبي)» and ended descriptions with
     * {@see self::DEMO_NOTE}; the screens show neither. Only records of this
     * seeder that still carry the mark are changed.
     *
     * @return int The number of records changed.
     */
    private function dropDemoLabels(): int
    {
        $changed = 0;
        $targets = [
            [Organization::class, ['commercial_name']],
            [Project::class, ['name', 'description']],
            [Opportunity::class, ['title', 'underlying_description']],
            [Banner::class, ['title_ar']],
        ];
        foreach ($targets as [$model, $columns]) {
            $records = $model::query()->whereIn('id', $this->ledger->ids((new $model)->getTable()))
                ->where(function ($query) use ($columns): void {
                    foreach ($columns as $column) {
                        $query->orWhere($column, 'like', '%(تجريبي)%')->orWhere($column, 'like', '%'.self::DEMO_NOTE.'%');
                    }
                })->get();
            foreach ($records as $record) {
                foreach ($columns as $column) {
                    $record->{$column} = trim(str_replace([' (تجريبي)', ' '.self::DEMO_NOTE, self::DEMO_NOTE], '', (string) $record->{$column}));
                }
                if ($record instanceof Project && $record->description === 'مشروع سكني بمواقف وحديقة داخلية وخدمات متكاملة.') {
                    $record->description = 'مشروع سكني بمواقف وحديقة داخلية وخدمات متكاملة، وتسليم على مراحل حسب نسبة الإنجاز.';
                }
                if ($record instanceof Opportunity && $record->underlying_description === 'فرصة استثمارية مع تقارير دورية للمستثمرين.') {
                    $record->underlying_description = 'فرصة استثمارية مع تقارير دورية للمستثمرين وحساب مستقل لأموال المشروع.';
                }
                $record->save();
                $changed++;
            }
        }

        $listings = Listing::query()->whereIn('id', $this->ledger->ids('listings'))->where('description', 'like', '%'.self::DEMO_NOTE.'%')->get();
        foreach ($listings as $listing) {
            $prefix = trim(str_replace(self::DEMO_NOTE, '', (string) $listing->description));
            $listing->forceFill(['description' => trim($prefix.' '.$this->listingDescription($listing->only(['area_sqm', 'rooms', 'bathrooms', 'floor', 'furnishing'])))])->save();
            $changed++;
        }

        return $changed;
    }

    /**
     * Screen 12: every demo opportunity offers «نشرة الاكتتاب.pdf» and
     * «دراسة الجدوى.pdf» besides its photos.
     *
     * @return int The number of opportunities given documents.
     */
    private function opportunityDocuments(): int
    {
        $opportunities = Opportunity::query()->whereIn('id', $this->ledger->ids('investment_opportunities'))
            ->whereDoesntHave('files', fn ($files) => $files->where('kind', OpportunityFile::KIND_DOCUMENT))->get();
        $media = app(InvestmentMediaStore::class);
        foreach ($opportunities as $opportunity) {
            $order = (int) OpportunityFile::query()->where('opportunity_id', $opportunity->id)->max('display_order');
            foreach (['نشرة الاكتتاب.pdf' => 'Subscription prospectus', 'دراسة الجدوى.pdf' => 'Feasibility study'] as $name => $heading) {
                $file = new OpportunityFile;
                $file->forceFill($media->store($this->pdf($name, $heading), 'investments/opportunities/'.$opportunity->id) + [
                    'opportunity_id' => $opportunity->id, 'kind' => OpportunityFile::KIND_DOCUMENT, 'is_public' => true, 'display_order' => ++$order,
                ])->save();
            }
        }

        return $opportunities->count();
    }

    private function productionSeedAllowed(): bool
    {
        return (bool) (config('identity.demo_accounts.allow_production_seed') ?? config('demo.allow_production_seed', false));
    }

    private function existingState(string $role, User $user): string
    {
        if ($this->ledger->hasSection($role) && $this->ledger->owns($user)) {
            return 'already seeded; left unchanged';
        }
        if ($this->ledger->owns($user)) {
            return 'demo account without its full content; run inside:demo-purge, then seed again';
        }

        return 'already existed; left unchanged';
    }

    /**
     * Four more verified offices without a login, for the offices strip and the
     * directory: three on a package with published listings, one without.
     */
    private function seedDirectoryOffices(): void
    {
        $package = $this->officePackage();
        $offices = [
            ['+963000000101', 'مكتب دمشق الذهبية للعقارات', 'damascus-mazzeh', 'دمشق، المزة، شارع الجلاء', 'خبرة 15 عاماً في بيع وتأجير الشقق السكنية في المزة وكفرسوسة.', [
                ['apartment', 'sale', ['region' => 'damascus-mazzeh', 'title_ar' => 'شقة للبيع قرب جامعة دمشق في المزة', 'price_amount' => '95000', 'price_currency' => 'USD', 'rooms' => 3, 'bathrooms' => 2, 'floor' => 3, 'area_sqm' => 130, 'furnishing' => Listing::FURNISHING_UNFURNISHED, 'attributes' => ['finishing' => 'deluxe', 'direction' => 'north', 'has_balcony' => true]], true],
                ['shop', 'rent', ['region' => 'damascus-mazzeh', 'title_ar' => 'محل تجاري للإيجار على أوتوستراد المزة', 'price_amount' => '600', 'price_currency' => 'USD', 'area_sqm' => 45, 'attributes' => ['finishing' => 'standard', 'serviced_area' => true]], false],
            ]],
            ['+963000000102', 'مكتب الياسمين العقاري', 'damascus-kafr-souseh', 'دمشق، كفرسوسة، قرب دوار كفرسوسة', 'نخدم عائلات دمشق منذ 2010، متخصصون في الإيجارات المفروشة.', [
                ['apartment', 'rent', ['region' => 'damascus-abu-rummaneh', 'title_ar' => 'شقة مفروشة للإيجار في أبو رمانة', 'price_amount' => '650', 'price_currency' => 'USD', 'rooms' => 2, 'bathrooms' => 1, 'floor' => 2, 'area_sqm' => 95, 'furnishing' => Listing::FURNISHING_FURNISHED, 'attributes' => ['finishing' => 'super_deluxe', 'ac_units' => 2, 'internet_4g' => true]], false],
                ['house', 'sale', ['region' => 'damascus-kafr-souseh', 'title_ar' => 'منزل مستقل للبيع في كفرسوسة', 'price_amount' => '180000', 'price_currency' => 'USD', 'rooms' => 4, 'bathrooms' => 2, 'floor' => 0, 'area_sqm' => 200, 'attributes' => ['finishing' => 'deluxe', 'has_rooftop' => true]], false],
            ]],
            ['+963000000103', 'مكتب قاسيون للعقارات', 'damascus-dummar', 'دمشق، مشروع دمر، الجزيرة الثامنة', 'شقق وفيلات مشروع دمر والربوة.', [
                ['villa', 'sale', ['region' => 'damascus-dummar', 'title_ar' => 'فيلا بحديقة للبيع في مشروع دمر', 'price_amount' => '520000', 'price_currency' => 'USD', 'rooms' => 6, 'bathrooms' => 4, 'floor' => 0, 'area_sqm' => 380, 'attributes' => ['finishing' => 'super_deluxe', 'has_pool' => true, 'prime_location' => true]], true],
            ]],
            ['+963000000104', 'مكتب الفيحاء العقاري', 'damascus-abu-rummaneh', 'دمشق، أبو رمانة، شارع المهدي بن بركة', 'استشارات عقارية وتقييم عقارات.', []],
        ];

        foreach ($offices as [$phone, $name, $region, $address, $description, $listings]) {
            $owner = $this->customer($phone, 'مالك '.$name, ['individual', 'office'], $region, isLoginAccount: false);
            $office = $this->organization($owner, $name, $region, $address, $description);
            $this->verifyOffice($office);
            if ($listings === []) {
                continue;
            }
            app(SubscriptionLifecycle::class)->activateManually($office, $package, 60, 'Demo directory office', $this->reviewer);
            foreach ($listings as [$type, $purpose, $details, $featured]) {
                $listing = $this->publishedListing($owner, Listing::PUBLISHER_OFFICE, $type, $purpose, $details);
                if ($featured) {
                    app(ListingFeaturingService::class)->feature($listing);
                }
            }
        }
    }

    /**
     * An individual owner at the three-listing limit: two published (one paid
     * featured with an edit in review, one asked to confirm availability), one
     * in review, one rejected, one draft, one sold and one rented.
     */
    private function seedOwner(string $phone): User
    {
        $owner = $this->customer($phone, self::ROLE_NAMES['owner'], ['individual'], 'damascus-mazzeh');
        $termsId = $this->brokerageTermsId();

        $sold = $this->publishedListing($owner, Listing::PUBLISHER_OWNER, 'apartment', 'sale', [
            'region' => 'damascus-kafr-souseh', 'title_ar' => 'شقة للبيع في كفرسوسة', 'price_amount' => '85000', 'price_currency' => 'USD',
            'rooms' => 3, 'bathrooms' => 1, 'floor' => 2, 'area_sqm' => 115, 'attributes' => ['finishing' => 'standard', 'direction' => 'east'],
        ], $termsId, $this->daysAgo(60));
        $rented = $this->publishedListing($owner, Listing::PUBLISHER_OWNER, 'apartment', 'rent', [
            'region' => 'damascus-malki', 'title_ar' => 'شقة مفروشة للإيجار في المالكي', 'price_amount' => '700', 'price_currency' => 'USD',
            'rooms' => 2, 'bathrooms' => 1, 'floor' => 5, 'area_sqm' => 100, 'furnishing' => Listing::FURNISHING_FURNISHED, 'attributes' => ['finishing' => 'deluxe', 'ac_units' => 2],
        ], $termsId, $this->daysAgo(55));
        // Approved 35 days ago: its 30-day availability question is due now.
        $this->publishedListing($owner, Listing::PUBLISHER_OWNER, 'house', 'rent', [
            'region' => 'damascus-kafr-souseh', 'title_ar' => 'منزل مفروش للإيجار في كفرسوسة',
            'price_amount' => '6500000', 'price_currency' => 'SYP', 'rooms' => 3, 'bathrooms' => 2, 'floor' => 1, 'area_sqm' => 140,
            'furnishing' => Listing::FURNISHING_FURNISHED, 'attributes' => ['finishing' => 'deluxe', 'direction' => 'west', 'ac_units' => 2, 'has_rooftop' => true, 'serviced_area' => true],
        ], $termsId, $this->daysAgo(35));
        $publishing = app(ListingPublishing::class);
        $this->at($this->daysAgo(30), fn (): Listing => $publishing->archive($sold->refresh(), $owner, Listing::ARCHIVE_SOLD));
        $this->at($this->daysAgo(29), fn (): Listing => $publishing->archive($rented->refresh(), $owner, Listing::ARCHIVE_RENTED));

        $apartment = $this->publishedListing($owner, Listing::PUBLISHER_OWNER, 'apartment', 'sale', [
            'region' => 'damascus-mazzeh', 'title_ar' => 'شقة واسعة بإطلالة مفتوحة في المزة', 'address_line' => 'المزة، أوتوستراد المزة، قرب جامع الأكرم',
            'price_amount' => '120000', 'price_currency' => 'USD', 'rooms' => 3, 'bathrooms' => 2, 'floor' => 4, 'area_sqm' => 150,
            'furnishing' => Listing::FURNISHING_FURNISHED,
            'attributes' => ['finishing' => 'super_deluxe', 'ownership_type' => 'green_tabu', 'direction' => 'south', 'ac_units' => 3, 'has_balcony' => true, 'internet_4g' => true],
        ], $termsId, $this->daysAgo(14));

        if ($this->paymentsReady()) {
            $this->ownerFeaturingPayments($owner, $apartment);
        }

        // Rejected before the last listing is submitted, so it does not count against the limit.
        $rejected = $this->listing($owner, Listing::PUBLISHER_OWNER, 'apartment', 'sale', [
            'region' => 'damascus-malki', 'title_ar' => 'شقة أرضية مع حديقة في المالكي',
            'price_amount' => '95000', 'price_currency' => 'USD', 'rooms' => 2, 'bathrooms' => 1, 'floor' => 0, 'area_sqm' => 110,
            'furnishing' => Listing::FURNISHING_UNFURNISHED, 'attributes' => ['finishing' => 'standard', 'direction' => 'east'],
        ], termsVersionId: $termsId);
        $this->review($rejected, ReviewTask::DECISION_REJECT, 'images_not_matching', 'الصور لعقار آخر. ارفع صور الشقة نفسها ثم أعد الإرسال.');

        $this->listing($owner, Listing::PUBLISHER_OWNER, 'house', 'rent', [
            'region' => 'damascus-dummar', 'title_ar' => 'منزل عربي للإيجار في مشروع دمر', 'area_sqm' => 180, 'rooms' => 4,
        ], images: 1, submit: false, wizardStep: 2);

        $this->listing($owner, Listing::PUBLISHER_OWNER, 'villa', 'sale', [
            'region' => 'damascus-abu-rummaneh', 'title_ar' => 'فيلا مع مسبح في أبو رمانة',
            'price_amount' => '450000', 'price_currency' => 'USD', 'rooms' => 6, 'bathrooms' => 4, 'floor' => 0, 'area_sqm' => 420,
            'attributes' => ['finishing' => 'super_deluxe', 'has_pool' => true, 'prime_location' => true],
        ], termsVersionId: $termsId);

        // «تعديل إعلان منشور»: a price change waiting for review while the listing stays public.
        $publishing->updateDraft($apartment->refresh(), $owner, ['price_amount' => '115000', 'description' => 'خصم على السعر للبيع السريع. '.$apartment->description]);
        $publishing->submit($apartment->refresh(), $owner, $termsId, '127.0.0.1', 'DemoAccountSeeder');

        // An individual account is also a seeker: one request waiting for review.
        app(SeekerRequests::class)->submit($owner, $this->criteria('office', 'rent', 'damascus-shaalan', '0', '900', 'USD', [
            'area_sqm' => 80, 'description' => 'مكتب صغير لعيادة، طابق أول أو ثاني.',
        ]));

        return $owner;
    }

    /** UC-20: a cancelled featuring checkout, then a paid one with its receipt. */
    private function ownerFeaturingPayments(User $owner, Listing $listing): void
    {
        $options = app(PaymentSettings::class)->featuringOptions();
        $checkout = app(PaymentCheckout::class);
        $this->at($this->daysAgo(6), function () use ($checkout, $owner, $listing, $options): void {
            $payment = $checkout->forFeaturing($owner, $listing->id, (int) end($options)['days'], self::PAYMENT_METHOD);
            app(PaymentSettlement::class)->cancelByPayer($payment);
        });
        $this->at($this->daysAgo(2), function () use ($checkout, $owner, $listing, $options): void {
            $payment = $checkout->forFeaturing($owner, $listing->id, (int) $options[0]['days'], self::PAYMENT_METHOD);
            $this->confirmTransfer($this->submitProof($payment, $owner, 'تم التحويل من حساب شام كاش.'));
        });
    }

    /**
     * A verified office whose package ends in five days (renewal reminder):
     * published listings (two featured, one promoted), one hidden to make
     * room, one hidden after an unanswered availability question, one in
     * review; social publication requests; and payments in every state.
     */
    private function seedOffice(string $phone): User
    {
        $owner = $this->customer($phone, self::ROLE_NAMES['office'], ['individual', 'office'], 'damascus-malki');
        $office = $this->at($this->daysAgo(60), function () use ($owner): Organization {
            $office = $this->organization($owner, 'مكتب الشام العقاري', 'damascus-malki', 'دمشق، المالكي، شارع عبد المنعم رياض',
                'مكتب عقاري في قلب المالكي: بيع وتأجير الشقق والفيلات والمكاتب التجارية في دمشق.');
            $this->verifyOffice($office);

            return $office;
        });
        $package = $this->officePackage();
        $this->at($this->daysAgo(45), fn (): Subscription => app(SubscriptionLifecycle::class)
            ->activateManually($office, $package, 50, 'Demo account sample content', $this->reviewer));

        // Approved 40 days ago; asked eight days ago and never answered, so it is hidden now.
        $this->publishedListing($owner, Listing::PUBLISHER_OFFICE, 'apartment', 'sale', [
            'region' => 'damascus-mazzeh', 'title_ar' => 'شقة سكنية حديثة في المزة', 'price_amount' => '460000', 'price_currency' => 'USD',
            'rooms' => 4, 'bathrooms' => 3, 'floor' => 6, 'area_sqm' => 210, 'attributes' => ['finishing' => 'super_deluxe', 'has_balcony' => true, 'ac_units' => 4],
        ], at: $this->daysAgo(40));

        $villa = $this->publishedListing($owner, Listing::PUBLISHER_OFFICE, 'villa', 'sale', [
            'region' => 'damascus-malki', 'title_ar' => 'فيلا فاخرة مع حديقة في المالكي',
            'price_amount' => '650000', 'price_currency' => 'USD', 'rooms' => 7, 'bathrooms' => 5, 'floor' => 0, 'area_sqm' => 500,
            'attributes' => ['finishing' => 'super_deluxe', 'ownership_type' => 'green_tabu', 'has_pool' => true, 'prime_location' => true, 'ac_units' => 6],
        ], at: $this->daysAgo(20));
        $officeSpace = $this->publishedListing($owner, Listing::PUBLISHER_OFFICE, 'office', 'rent', [
            'region' => 'damascus-shaalan', 'title_ar' => 'مكتب تجاري للإيجار في الشعلان',
            'price_amount' => '900', 'price_currency' => 'USD', 'rooms' => 4, 'bathrooms' => 1, 'floor' => 3, 'area_sqm' => 120,
            'attributes' => ['finishing' => 'deluxe', 'air_conditioning' => true, 'internet_4g' => true],
        ], at: $this->daysAgo(18));
        $shop = $this->publishedListing($owner, Listing::PUBLISHER_OFFICE, 'shop', 'sale', [
            'region' => 'damascus-salhiyeh', 'title_ar' => 'محل تجاري على شارع رئيسي في الصالحية',
            'price_amount' => '1250000000', 'price_currency' => 'SYP', 'area_sqm' => 60,
            'attributes' => ['finishing' => 'standard', 'serviced_area' => true],
        ], at: $this->daysAgo(15));
        $glassOffice = $this->publishedListing($owner, Listing::PUBLISHER_OFFICE, 'office', 'sale', [
            'region' => 'damascus-abu-rummaneh', 'title_ar' => 'مكتب إداري بواجهة زجاجية في أبو رمانة',
            'price_amount' => '310000', 'price_currency' => 'USD', 'rooms' => 5, 'bathrooms' => 2, 'floor' => 2, 'area_sqm' => 170,
            'attributes' => ['finishing' => 'super_deluxe', 'air_conditioning' => true],
        ], at: $this->daysAgo(10));
        $toHide = $this->publishedListing($owner, Listing::PUBLISHER_OFFICE, 'apartment', 'rent', [
            'region' => 'damascus-malki', 'title_ar' => 'شقة مفروشة في المالكي', 'price_amount' => '1500', 'price_currency' => 'USD',
            'rooms' => 3, 'bathrooms' => 2, 'floor' => 4, 'area_sqm' => 140, 'furnishing' => Listing::FURNISHING_FURNISHED,
            'attributes' => ['finishing' => 'deluxe', 'ac_units' => 3],
        ], at: $this->daysAgo(8));
        $this->listing($owner, Listing::PUBLISHER_OFFICE, 'apartment', 'rent', [
            'region' => 'damascus-baramkeh', 'title_ar' => 'شقة طلابية للإيجار في البرامكة',
            'price_amount' => '350', 'price_currency' => 'USD', 'rooms' => 2, 'bathrooms' => 1, 'floor' => 2, 'area_sqm' => 85,
            'furnishing' => Listing::FURNISHING_SEMI_FURNISHED,
        ]);

        $subscription = app(SubscriptionLifecycle::class)->entitledSubscriptionFor($office->id);
        $featuring = app(ListingFeaturingService::class);
        foreach (array_slice([$villa, $officeSpace], 0, max(0, min(2, (int) $subscription?->featured_credit))) as $listing) {
            $featuring->feature($listing->refresh());
        }

        $this->socialPublications($office, $owner, [$villa, $glassOffice, $shop]);
        app(ListingVisibility::class)->hideToMakeRoom($toHide->refresh());
        $this->promoteListing($villa);

        if ($this->paymentsReady() && $subscription instanceof Subscription) {
            $this->officePayments($owner, $office, $subscription);
        }
        if ($subscription instanceof Subscription) {
            $this->renewalReminder($owner, $subscription);
        }
        $this->homeBanners($office);

        return $owner;
    }

    /**
     * «النشر الاجتماعي»: requests for up to three listings (quota 4 leaves «1
     * من 4 متبقٍ»), one published, one scheduled and one new.
     *
     * @param  list<Listing>  $listings
     */
    private function socialPublications(Organization $office, User $owner, array $listings): void
    {
        $service = app(SocialPublicationService::class);
        $remaining = (int) ($service->quotaFor($office)['remaining'] ?? 0);
        $chosen = array_slice($listings, 0, min(3, $remaining));
        if ($chosen === []) {
            return;
        }

        $requests = $service->request($office, $owner->id, array_map(fn (Listing $listing): string => $listing->id, $chosen));
        if (isset($requests[0])) {
            $service->publish($requests[0], $this->reviewer->id, 'https://www.instagram.com/inside.sy/');
        }
        if (isset($requests[1])) {
            $service->schedule($requests[1], $this->reviewer->id, $this->startedAt->addDays(2)->setTime(18, 0), 'ينشر مساء الخميس');
        }
    }

    /** A manual home promotion of a listing, as PromotionController::store records it. */
    private function promoteListing(Listing $listing): void
    {
        $promotion = new SubscriptionPromotion;
        $promotion->forceFill([
            'target_type' => SubscriptionPromotion::TARGET_LISTING, 'target_id' => $listing->id, 'placement' => 'home',
            'source' => SubscriptionPromotion::SOURCE_MANUAL, 'reason' => 'Demo content',
            'starts_at' => $this->daysAgo(1), 'ends_at' => $this->startedAt->addDays(13), 'created_by' => $this->reviewer->id,
        ])->save();
        app(AuditRecorder::class)->record('promotion.activated_manually', $this->reviewer, 'promotion', $promotion->id, ['reason' => 'Demo content']);
    }

    /**
     * «الدفعات والإيصالات»: a cancelled and a failed renewal, a paid office
     * promotion with its receipt, and a renewal transfer waiting for review.
     */
    private function officePayments(User $owner, Organization $office, Subscription $subscription): void
    {
        $checkout = app(PaymentCheckout::class);
        $settlement = app(PaymentSettlement::class);
        $versionId = (string) $subscription->package_version_id;

        $this->at($this->daysAgo(6), fn () => $settlement->cancelByPayer($checkout->forSubscription($owner, $versionId, self::PAYMENT_METHOD)));
        $this->at($this->daysAgo(4), function () use ($checkout, $settlement, $owner, $versionId): void {
            $payment = $this->submitProof($checkout->forSubscription($owner, $versionId, self::PAYMENT_METHOD), $owner, 'حولت المبلغ من حساب آخر.');
            $settlement->rejectTransfer($payment, $this->reviewer, 'لم يصل التحويل إلى حساب شام كاش. تأكد من رقم العملية وأعد المحاولة.');
        });

        $option = collect(app(PaymentSettings::class)->promotionOptions())
            ->first(fn (array $option): bool => $option['target_type'] === SubscriptionPromotion::TARGET_ORGANIZATION);
        if (is_array($option)) {
            $this->at($this->daysAgo(3), function () use ($checkout, $owner, $office, $option): void {
                $payment = $checkout->forPromotion($owner, $option['placement'], SubscriptionPromotion::TARGET_ORGANIZATION, $office->id, (int) $option['days'], null, self::PAYMENT_METHOD);
                $this->confirmTransfer($this->submitProof($payment, $owner, 'دفعة الظهور المروّج.'));
            });
        }

        $this->submitProof($checkout->forSubscription($owner, $versionId, self::PAYMENT_METHOD), $owner, 'تجديد الباقة لشهر إضافي.');
    }

    /**
     * «حسابي/مكتب - تذكير التجديد»: the seven-day notice as the hourly
     * `subscriptions:process-lifecycle` sends it, claimed so it is not sent twice.
     */
    private function renewalReminder(User $owner, Subscription $subscription): void
    {
        if (SubscriptionExpiryNotice::query()->where('subscription_id', $subscription->id)->exists()) {
            return;
        }
        SubscriptionExpiryNotice::query()->create([
            'subscription_id' => $subscription->id, 'notice_kind' => SubscriptionExpiryNotice::KIND_SEVEN_DAYS, 'dispatched_at' => now(),
        ]);
        app(NotificationDispatcher::class)->toCustomer($owner->id, 'subscription.expiring_seven_days', [
            'subscription_id' => $subscription->id,
            'ends_at' => $subscription->ends_at?->toDateString(),
            'is_trial' => false,
            'subject_ar' => 'باقتك', 'subject_en' => 'package',
            'action_ar' => 'جدّدها لتبقى عقاراتك ظاهرة.', 'action_en' => 'Renew to keep your listings visible.',
        ], 'subscription.expiring_seven_days:'.$subscription->id);
    }

    /** Two home banners: the demo office and the packages screen. */
    private function homeBanners(Organization $office): void
    {
        foreach ([
            ['اكتشف مكتب الشام العقاري', 'فيلات وشقق مختارة في المالكي وأبو رمانة', 'زيارة المكتب', 'organization', $office->id, 1],
            ['اعرض عقارك مع باقات المكاتب', 'ظهور أعلى وتمييز ونشر على حسابات INSIDE', 'الباقات', 'packages', null, 2],
        ] as [$title, $subtitle, $cta, $screen, $targetId, $order]) {
            $banner = new Banner;
            $banner->forceFill([
                'title_ar' => $title, 'subtitle_ar' => $subtitle, 'cta_label_ar' => $cta,
                'image_path' => $this->image('banner', 1200, 500)->store('content/banners', 'public'),
                'placement' => 'home_top', 'link_type' => 'internal', 'link_screen' => $screen, 'link_target_id' => $targetId,
                'starts_at' => $this->daysAgo(1), 'ends_at' => $this->startedAt->addDays(60), 'is_active' => true,
                'display_order' => $order, 'created_by' => $this->reviewer->id,
            ])->save();
        }
    }

    /**
     * Availability questions (UC-16) as the 15-minute lifecycle job asks them:
     * once eight days ago (so the office's unanswered question has expired
     * and hidden its listing) and once now. The back-dated pass runs only
     * when no other listing would be affected by it.
     */
    private function askAvailabilityQuestions(): void
    {
        $visibility = app(ListingVisibility::class);
        $past = $this->daysAgo(8);
        $demoListings = $this->ledger->ids('listings');
        $othersDue = Listing::query()->where('status', Listing::STATUS_PUBLISHED)->whereNull('archived_at')
            ->whereNotIn('id', $demoListings)->where('availability_due_at', '<=', $past)->exists();
        $othersOpen = ListingAvailabilityCheck::query()->whereNotIn('listing_id', $demoListings)
            ->whereNull('responded_at')->whereNull('outcome')->where('respond_by', '<=', $past)->exists();

        $this->ledger->paused(function () use ($visibility, $past, $othersDue, $othersOpen): void {
            if (! $othersDue && ! $othersOpen) {
                $this->at($past, fn (): array => $visibility->runAvailabilityCycle($past));
            } else {
                $this->command?->warn('Other listings are waiting for the availability job, so the demo «hidden, awaiting confirmation» listing was not back-dated.');
            }
            $visibility->runAvailabilityCycle(CarbonImmutable::now());
        });
    }

    /**
     * A seeker at the three-open-request limit (offers with a «not suitable»
     * answer, a viewing, and matches with a «still looking?» question), plus
     * a rejected and a closed request; favourites (one sold), brokerage
     * inquiries, service requests in each state and two listing reports.
     */
    private function seedSeeker(string $phone): User
    {
        $seeker = $this->customer($phone, self::ROLE_NAMES['seeker'], ['individual'], 'damascus-mazzeh');
        $requests = app(SeekerRequests::class);
        $inbox = app(RequestInbox::class);
        $offers = app(RequestOffers::class);
        $listing = fn (string $title): ?Listing => Listing::query()->whereIn('id', $this->ledger->ids('listings'))->where('title_ar', $title)->first();

        // 35 days without activity: the daily job asks «still looking?».
        $quiet = $this->at($this->daysAgo(35), fn (): PropertyRequest => $inbox->accept($this->reviewer, $requests->submit($seeker, $this->criteria('apartment', 'rent', 'damascus-abu-rummaneh', '0', '700', 'USD', [
            'rooms' => 2, 'furnishing' => Listing::FURNISHING_FURNISHED, 'rent_duration_months' => 12, 'description' => 'شقة مفروشة للإيجار لمدة سنة.',
        ])), claimIfUnassigned: true));

        $rejected = $requests->submit($seeker, $this->criteria('shop', 'rent', 'damascus-shaalan', '0', '400', 'USD', ['area_sqm' => 40]));
        $inbox->reject($this->reviewer, $rejected, 'unrealistic_budget', 'الميزانية أقل بكثير من أسعار المنطقة الحالية. يمكنك تعديل الطلب وإعادة إرساله.');

        $closed = $inbox->accept($this->reviewer, $requests->submit($seeker, $this->criteria('apartment', 'sale', 'damascus-dummar', '0', '200000', 'USD', ['rooms' => 3])), claimIfUnassigned: true);
        $requests->close($seeker, $closed->id, PropertyRequest::CLOSURE_FOUND_ELSEWHERE, 'لقيت شقة عن طريق أقارب.');

        $withOffers = $inbox->accept($this->reviewer, $requests->submit($seeker, $this->criteria('apartment', 'sale', 'damascus-mazzeh', '0', '150000', 'USD', [
            'rooms' => 3, 'area_sqm' => 120, 'description' => 'شقة طابق متوسط مع مصعد.',
        ])), claimIfUnassigned: true);
        $offered = array_values(array_filter([
            $listing('شقة واسعة بإطلالة مفتوحة في المزة')?->id,
            $listing('شقة للبيع قرب جامعة دمشق في المزة')?->id,
        ]));
        if ($offered !== []) {
            $sent = $offers->send($this->reviewer, $withOffers, $offered, 'عرضان يطابقان المنطقة والميزانية.');
            $notSuitable = $sent->last();
            if ($sent->count() > 1 && $notSuitable instanceof PropertyRequestOffer) {
                $offers->respond($seeker, $withOffers->id, $notSuitable->id, PropertyRequestOffer::RESPONSE_NOT_SUITABLE, 'السعر أعلى من ميزانيتي مع التشطيب المطلوب.', 'price');
            }
        }

        $viewing = $inbox->accept($this->reviewer, $requests->submit($seeker, $this->criteria('house', 'rent', 'damascus-kafr-souseh', '3000000', '8000000', 'SYP', [
            'rooms' => 3, 'description' => 'منزل مفروش قريب من الخدمات، لعائلة من أربعة أشخاص.',
        ])), claimIfUnassigned: true);
        $house = $listing('منزل مفروش للإيجار في كفرسوسة');
        if ($house instanceof Listing && $house->isPubliclyVisible()) {
            $offer = $offers->send($this->reviewer, $viewing, [$house->id], 'هذا المنزل يطابق المنطقة والميزانية التي طلبتها.')->first();
            if ($offer instanceof PropertyRequestOffer) {
                $offers->respond($seeker, $viewing->id, $offer->id, PropertyRequestOffer::RESPONSE_WANT_VIEWING, null);
            }
        }

        app(RequestMatching::class)->refreshForRequest($quiet->refresh());

        $favourites = array_filter([
            $listing('شقة واسعة بإطلالة مفتوحة في المزة'), $listing('فيلا فاخرة مع حديقة في المالكي'),
            $listing('مكتب إداري بواجهة زجاجية في أبو رمانة'), $listing('شقة مفروشة للإيجار في أبو رمانة'),
            $listing('شقة للبيع في كفرسوسة'),
        ]);
        foreach ($favourites as $index => $favourite) {
            ListingFavorite::query()->create(['user_id' => $seeker->id, 'listing_id' => $favourite->id, 'favorited_at' => $this->daysAgo(40 - $index * 5)]);
        }

        $this->seekerInquiries($seeker, $listing('شقة واسعة بإطلالة مفتوحة في المزة'), $house);
        $this->seekerServiceRequests($seeker, $listing('شقة واسعة بإطلالة مفتوحة في المزة'));

        foreach ([
            [$listing('محل تجاري على شارع رئيسي في الصالحية'), 'incorrect_price', 'السعر المكتوب لا يطابق السعر الذي ذكره المكتب على الهاتف.'],
            [$listing('محل تجاري للإيجار على أوتوستراد المزة'), 'unavailable', 'اتصلت بالمكتب وقالوا إن المحل تم تأجيره.'],
        ] as [$reported, $reason, $description]) {
            if ($reported instanceof Listing && $reported->isPubliclyVisible()) {
                $this->report($seeker, $reported, $reason, $description);
            }
        }

        // Older notifications read, today's unread.
        InboxNotification::query()->where('recipient_type', InboxNotification::RECIPIENT_CUSTOMER)->where('recipient_id', $seeker->id)
            ->where('created_at', '<', $this->startedAt->subDay())->update(['read_at' => $this->startedAt]);

        return $seeker;
    }

    private function seekerInquiries(User $seeker, ?Listing $apartment, ?Listing $house): void
    {
        $intake = app(InquiryIntake::class);
        if ($apartment instanceof Listing && $apartment->isPubliclyVisible()) {
            $inquiry = $intake->contact($seeker, $apartment->id, BrokerageInquiry::CHANNEL_WHATSAPP)['inquiry'];
            $followUp = app(InquiryFollowUp::class);
            $followUp->changeStage($this->reviewer, $inquiry, BrokerageInquiry::STAGE_CONTACTED, 'تم التواصل مع الباحثة وتأكيد الاهتمام.');
            $followUp->changeStage($this->reviewer, $inquiry->refresh(), BrokerageInquiry::STAGE_VIEWING, 'معاينة يوم السبت الساعة 11 صباحاً.');
        }
        if ($house instanceof Listing && $house->isPubliclyVisible()) {
            $intake->contact($seeker, $house->id, BrokerageInquiry::CHANNEL_CALL);
        }
    }

    /** «طلباتي من الخدمات»: scheduled, executed, new and cancelled. */
    private function seekerServiceRequests(User $seeker, ?Listing $listing): void
    {
        $permissionModel = (string) config('permission.models.permission');
        if ($permissionModel::query()->where('name', 'service_requests.view_all')->where('guard_name', 'staff')->exists()) {
            $this->reviewer->givePermissionTo('service_requests.view_all');
        } else {
            $this->command?->warn('The service_requests.view_all permission is missing: service requests stay new.');
        }
        $canWork = $this->reviewer->can('service_requests.view_all');
        $workflow = app(ServiceRequestWorkflow::class);
        $type = fn (string $code): string => (string) ServiceType::query()->where('code', $code)->value('id');
        $mazzeh = $this->regionId('damascus-mazzeh');

        $photography = $workflow->submit($seeker, ['service_type_id' => $type('professional_photography'), 'listing_id' => $listing?->id, 'region_id' => $mazzeh, 'note' => 'تصوير الشقة قبل نشرها.', 'preferred_contact_time' => 'مساءً بعد الساعة 5']);
        $marketing = $workflow->submit($seeker, ['service_type_id' => $type('social_media_marketing'), 'region_id' => $mazzeh, 'note' => 'حملة إعلانية لمدة أسبوع.']);
        $workflow->submit($seeker, ['service_type_id' => $type('inspection'), 'listing_id' => $listing?->id, 'region_id' => $mazzeh, 'note' => 'كشف هندسي على التمديدات قبل الشراء.']);
        $legal = $workflow->submit($seeker, ['service_type_id' => $type('legal_consultation'), 'region_id' => $mazzeh, 'note' => 'استشارة حول نقل الملكية.']);
        $workflow->cancelByCustomer($seeker, $legal, 'لم أعد بحاجة للاستشارة.');

        if (! $canWork) {
            return;
        }
        foreach ([$photography, $marketing] as $request) {
            $workflow->claim($this->reviewer, $request);
            $workflow->changeStatus($this->reviewer, $request->refresh(), ServiceRequestStatus::Contacted, 'تم الاتصال وتحديد التفاصيل.');
            $workflow->changeStatus($this->reviewer, $request->refresh(), ServiceRequestStatus::Scheduled, 'الموعد مؤكد.', $this->startedAt->addDays(3)->setTime(10, 0));
        }
        $workflow->changeStatus($this->reviewer, $marketing->refresh(), ServiceRequestStatus::Executed, 'تم تنفيذ الحملة.');
    }

    /**
     * A developer with an approved capability and five projects: two
     * published (one with an approved progress update and another in review),
     * one in review, one rejected and one with changes requested (D3, gated).
     */
    private function seedDeveloper(string $phone): User
    {
        $owner = $this->customer($phone, self::ROLE_NAMES['developer'], ['individual', 'developer'], 'damascus-mazzeh');
        $organization = $this->at($this->daysAgo(70), function () use ($owner): Organization {
            $organization = $this->organization($owner, 'شركة الإعمار للتطوير العقاري', 'damascus-mazzeh', 'دمشق، المزة، فيلات غربية',
                'شركة تطوير عقاري تعمل في دمشق منذ 2005، نفذنا أكثر من 12 مشروعاً سكنياً.');
            $this->approveCapability($owner, $organization, OrganizationCapability::TYPE_DEVELOPER);

            return $organization;
        });

        $qasioun = $this->at($this->daysAgo(60), fn (): Project => $this->project($owner, $organization, 'أبراج قاسيون ريزيدنس', 'damascus-mazzeh', 'المزة 86، قرب دوار المواساة', 30, [
            ['A-302', 'غرفتان، إطلالة شمالية', 2, '95', '62000', 'available'],
            ['B-805', '3 غرف، زاوية', 3, '140', '98000', 'reserved'],
            ['C-1201', '4 غرف، طابق علوي', 4, '190', '148000', 'available'],
            ['C-101', 'استوديو', 1, '45', '450000000', 'sold'],
        ], InvestmentReviewTask::DECISION_APPROVE));
        $progress = app(ProgressUpdates::class);
        $this->at($this->daysAgo(20), function () use ($progress, $qasioun, $owner): void {
            $update = $progress->submit($qasioun->refresh(), $owner, 45, 'اكتمل الهيكل الخرساني للبرج الأول وبدأ العمل بالبرج الثاني.', false, null, [$this->image('progress', 960, 640)]);
            $this->decideInvestment(InvestmentReviewTask::SUBJECT_PROGRESS_UPDATE, $update->id);
        });
        $progress->submit($qasioun->refresh(), $owner, 52, 'انتهاء صب سقف الطابق العاشر في البرج الثاني.', false, null, [$this->image('progress', 960, 640)]);

        $this->at($this->daysAgo(30), fn (): Project => $this->project($owner, $organization, 'أبراج الربوة السكنية', 'damascus-rabwah', 'الربوة، طريق بيروت القديم', 65, [
            ['R-201', 'غرفتان وصالون', 2, '100', '68000', 'available'],
            ['R-704', '3 غرف مع تراس', 3, '150', '142000', 'available'],
        ], InvestmentReviewTask::DECISION_APPROVE));
        $this->project($owner, $organization, 'مجمع الياسمين', 'rural-damascus-qudsaya', 'قدسيا، الضاحية الجديدة', 10, [
            ['Y-11', 'شقة عائلية 3 غرف', 3, '130', '55000', 'available'],
        ]);
        $this->project($owner, $organization, 'برج الشعلان التجاري', 'damascus-shaalan', 'الشعلان، قرب ساحة عرنوس', 20, [
            ['S-3', 'مكتب تجاري', null, '80', '120000', 'available'],
        ], InvestmentReviewTask::DECISION_REJECT, 'الصور لا تُظهر الموقع الفعلي للمشروع، والوحدات بلا مخطط طوابق.');
        $this->project($owner, $organization, 'ضاحية دمر الجديدة', 'damascus-dummar', 'مشروع دمر، الجزيرة 15', 5, [
            ['D-1', 'شقة غرفتين', 2, '90', '58000', 'available'],
        ], InvestmentReviewTask::DECISION_CHANGES, 'أضف مخطط الطوابق وموعد التسليم المتوقع لكل مرحلة.');

        return $owner;
    }

    /**
     * @param  list<array{0: string, 1: string, 2: int|null, 3: string, 4: string, 5: string}>  $units
     */
    private function project(User $owner, Organization $organization, string $name, string $region, string $address, int $completion, array $units, ?string $decision = null, ?string $reason = null): Project
    {
        $projects = app(ProjectPublishing::class);
        $apartmentTypeId = (string) PropertyType::query()->where('code', 'apartment')->value('id');
        $project = $projects->createDraft([
            'name' => $name,
            'description' => 'مشروع سكني بمواقف وحديقة داخلية وخدمات متكاملة، وتسليم على مراحل حسب نسبة الإنجاز.',
            'region_id' => $this->regionId($region),
            'address_line' => $address,
            'current_status_note' => 'الأعمال جارية حسب الجدول الزمني',
            'construction_status' => $completion > 0 ? Project::CONSTRUCTION_UNDER_CONSTRUCTION : Project::CONSTRUCTION_PLANNED,
            'completion_percentage' => $completion,
            'delivery_date' => CarbonImmutable::now()->addYear()->endOfQuarter()->toDateString(),
            'delivery_precision' => Project::PRECISION_QUARTER,
            'payment_method' => Project::PAYMENT_BOTH,
            'units' => array_map(fn (array $unit): array => [
                'unit_code' => $unit[0], 'property_type_id' => $apartmentTypeId, 'details' => $unit[1], 'rooms' => $unit[2], 'area_sqm' => $unit[3],
                'price_amount' => $unit[4], 'price_currency' => strlen($unit[4]) > 7 ? 'SYP' : 'USD', 'availability' => $unit[5],
            ], $units),
        ], Project::PUBLISHER_DEVELOPER, $organization->id, $owner);
        $projects->addMedia($project, ProjectMedia::KIND_CURRENT_STATE, $this->image('site', 960, 640), $owner);
        $projects->addMedia($project, ProjectMedia::KIND_RENDER, $this->image('render', 960, 640), $owner);
        $projects->submit($project, $owner);
        if ($decision !== null) {
            $this->decideInvestment(InvestmentReviewTask::SUBJECT_PROJECT, $project->id, $decision, $reason);
        }

        return $project->refresh();
    }

    /**
     * An investment company with an approved capability and five
     * opportunities: two open, one closed by the company, one in review and
     * one rejected; the demo seeker registered interest (D3, gated).
     */
    private function seedInvestmentCompany(string $phone, ?string $seekerPhone): User
    {
        $owner = $this->customer($phone, self::ROLE_NAMES['investment_company'], ['individual', 'investment_company'], 'damascus-old-city');
        $organization = $this->at($this->daysAgo(50), function () use ($owner): Organization {
            $organization = $this->organization($owner, 'صندوق الشام للاستثمار', 'damascus-old-city', 'دمشق القديمة، باب توما',
                'شركة استثمار عقاري متخصصة في المشاريع التجارية والسياحية في دمشق وريفها.');
            $this->approveCapability($owner, $organization, OrganizationCapability::TYPE_INVESTMENT_COMPANY);

            return $organization;
        });

        $mall = $this->at($this->daysAgo(20), fn (): Opportunity => $this->opportunity($owner, $organization, Opportunity::KIND_DEAL, 'مجمع تجاري في جرمانا', 'rural-damascus-jaramana', '450000', '10000', '14.00', 60, InvestmentReviewTask::DECISION_APPROVE));
        $olives = $this->at($this->daysAgo(10), fn (): Opportunity => $this->opportunity($owner, $organization, Opportunity::KIND_COLLECTIVE_FUND, 'مزرعة زيتون في الكسوة', 'rural-damascus-kiswah', '120000', '2000', '9.50', 75, InvestmentReviewTask::DECISION_APPROVE));
        $hotel = $this->at($this->daysAgo(35), fn (): Opportunity => $this->opportunity($owner, $organization, Opportunity::KIND_COLLECTIVE_FUND, 'ترميم بيت دمشقي إلى فندق تراثي', 'damascus-old-city', '500000', '5000', '12.50', 45, InvestmentReviewTask::DECISION_APPROVE));
        $this->opportunity($owner, $organization, Opportunity::KIND_COLLECTIVE_FUND, 'فندق بوتيك في باب توما', 'damascus-bab-touma', '900000', '10000', '15.00', 90);
        $this->opportunity($owner, $organization, Opportunity::KIND_DEAL, 'شقق فندقية في الشعلان', 'damascus-shaalan', '300000', '5000', '20.00', 60, InvestmentReviewTask::DECISION_REJECT, 'العائد المتوقع غير مدعوم بدراسة جدوى مرفقة.');

        $seeker = $seekerPhone === null ? null : User::query()->where('phone', $seekerPhone)->first();
        if ($seeker instanceof User && $this->ledger->owns($seeker)) {
            $disclaimerId = app(InvestmentDisclaimer::class)->requireCurrent()->id;
            $interests = app(InterestRegistry::class);
            $this->at($this->daysAgo(25), fn (): array => $interests->register($hotel->refresh(), $seeker, '15000', true, $disclaimerId));
            $this->at($this->daysAgo(5), fn (): array => $interests->register($mall->refresh(), $seeker, '10000', true, $disclaimerId));
            $interests->register($olives->refresh(), $seeker, null, false, $disclaimerId);
        }
        $this->at($this->daysAgo(3), fn (): Opportunity => app(OpportunityPublishing::class)->close($hotel->refresh(), 'اكتمل جمع المبلغ المطلوب.', $owner));

        return $owner;
    }

    private function opportunity(User $owner, Organization $organization, string $kind, string $title, string $region, string $cost, string $minimum, string $return, int $closesInDays, ?string $decision = null, ?string $reason = null): Opportunity
    {
        $closesOn = CarbonImmutable::now()->addDays($closesInDays);
        $opportunities = app(OpportunityPublishing::class);
        $opportunity = $opportunities->createDraft([
            'kind' => $kind,
            'title' => $title,
            'underlying_description' => 'فرصة استثمارية مع تقارير دورية للمستثمرين وحساب مستقل لأموال المشروع.',
            'region_id' => $this->regionId($region),
            'currency' => 'USD',
            'total_cost_amount' => $cost,
            'minimum_participation_amount' => $minimum,
            'collection_closes_on' => $closesOn->toDateString(),
            'investment_starts_on' => $closesOn->addMonth()->startOfMonth()->toDateString(),
            'investment_starts_precision' => Opportunity::PRECISION_MONTH,
            'expected_return_percentage' => $return,
            'expected_return_note' => 'سنوياً بعد مصاريف التشغيل',
            'return_period' => Opportunity::RETURN_PERIOD_ANNUAL,
            'return_is_estimated' => true,
            'funds_return_on' => $closesOn->addYears(3)->toDateString(),
            'completion_percentage' => 10,
        ], Opportunity::PUBLISHER_COMPANY, $organization->id, $owner);
        $opportunities->addFile($opportunity, OpportunityFile::KIND_IMAGE, true, $this->image('opportunity', 960, 640), $owner);
        $opportunities->submit($opportunity, $owner);
        if ($decision !== null) {
            $this->decideInvestment(InvestmentReviewTask::SUBJECT_OPPORTUNITY, $opportunity->id, $decision, $reason);
        }

        return $opportunity->refresh();
    }
}
