<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Brokerage\Application\Services\BrokerageTermsService;
use Modules\Brokerage\Application\Services\InquiryIntake;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeOption;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyTypeAttribute;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Application\Services\DemoAccounts;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Application\Services\InvestmentReviewQueue;
use Modules\Investments\Application\Services\OpportunityPublishing;
use Modules\Investments\Application\Services\ProjectPublishing;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Investments\Infrastructure\Persistence\Models\OpportunityFile;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectMedia;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask as InvestmentReviewTask;
use Modules\Listings\Application\Services\ListingFeaturingService;
use Modules\Listings\Application\Services\ListingPublishing;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFavorite;
use Modules\Moderation\Application\Services\ReviewQueue;
use Modules\Moderation\Infrastructure\Persistence\Models\ReviewTask;
use Modules\Organizations\Application\Services\CapabilityVerification;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityRequest;
use Modules\Organizations\Infrastructure\Persistence\Models\DocumentRequirement;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Modules\PropertyRequests\Application\Services\RequestInbox;
use Modules\PropertyRequests\Application\Services\RequestOffers;
use Modules\PropertyRequests\Application\Services\SeekerRequests;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackage;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use RuntimeException;

/**
 * Demo customer accounts with sample content, for the app team
 * (`config('identity.demo_accounts')`). Run outside production only:
 *
 *     php artisan db:seed --class=DemoAccountSeeder
 *
 * - Nothing happens unless demo accounts are enabled with a six-digit code.
 * - A role is created only when its phone is set and no account holds it yet;
 *   an existing account is never changed, so a re-run is safe.
 * - Content goes through the same services as the app and the dashboard:
 *   listings are submitted and reviewed, the office is activated manually,
 *   and requests are accepted and answered with an offer. Decisions are made
 *   by a suspended "demo content" staff record that cannot sign in.
 * - Investment accounts (D3) stay invisible while the investments gate is closed.
 */
class DemoAccountSeeder extends Seeder
{
    private const DEMO_NOTE = 'إعلان تجريبي لاختبار تطبيق INSIDE.';

    private StaffUser $reviewer;

    private string $workDirectory;

    private int $imageCounter = 0;

    public function run(DemoAccounts $demoAccounts): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Demo content is never seeded in production.');

            return;
        }
        if (! $demoAccounts->enabled()) {
            $this->command?->warn('Demo accounts are off. Set INSIDE_DEMO_ACCOUNTS_ENABLED=true and a six-digit INSIDE_DEMO_OTP_CODE first.');

            return;
        }
        foreach ($demoAccounts->invalidPhones() as $role => $phone) {
            $this->command?->warn("The demo phone for [$role] is not a valid number and was skipped: $phone");
        }
        if (! PropertyType::query()->where('code', 'apartment')->exists() || ! Region::query()->where('code', 'damascus-mazzeh')->exists()) {
            throw new RuntimeException('The catalog reference data is missing. Run `php artisan db:seed` first.');
        }

        $this->workDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inside-demo-seed-'.Str::lower(Str::random(8));
        File::ensureDirectoryExists($this->workDirectory);
        $this->reviewer = $this->contentReviewer();

        $creators = [
            'owner' => fn (string $phone): User => $this->seedOwner($phone),
            'office' => fn (string $phone): User => $this->seedOffice($phone),
            'seeker' => fn (string $phone): User => $this->seedSeeker($phone),
            'developer' => fn (string $phone): User => $this->seedDeveloper($phone),
            'investment_company' => fn (string $phone): User => $this->seedInvestmentCompany($phone),
        ];
        $phones = $demoAccounts->phones();
        $rows = [];

        try {
            foreach ($creators as $role => $create) {
                $phone = $phones[$role] ?? null;
                if ($phone === null) {
                    continue;
                }
                $existing = User::query()->where('phone', $phone)->first();
                if ($existing instanceof User) {
                    $rows[] = [$role, $phone, (string) $existing->display_name, 'already existed; left unchanged'];

                    continue;
                }
                $user = $create($phone);
                $rows[] = [$role, $phone, (string) $user->display_name, 'created'];
            }
        } finally {
            File::deleteDirectory($this->workDirectory);
        }

        $this->command?->table(['Role', 'Phone', 'Name', 'Result'], $rows);
        $this->command?->info('Sign in with these phones and the code in INSIDE_DEMO_OTP_CODE.');
    }

    /** An individual owner: two published listings, one in review, one rejected and one draft. */
    private function seedOwner(string $phone): User
    {
        $owner = $this->customer($phone, 'محمد (مالك تجريبي)', ['individual'], 'damascus-mazzeh');
        $termsId = $this->brokerageTermsId();

        // Rejected first, so it no longer counts against the three active listings.
        $rejected = $this->listing($owner, Listing::PUBLISHER_OWNER, 'apartment', 'sale', [
            'region' => 'damascus-malki', 'title_ar' => 'شقة أرضية مع حديقة في المالكي',
            'price_amount' => '95000', 'price_currency' => 'USD', 'rooms' => 2, 'bathrooms' => 1, 'floor' => 0, 'area_sqm' => 110,
            'furnishing' => Listing::FURNISHING_UNFURNISHED, 'attributes' => ['finishing' => 'standard', 'direction' => 'east'],
        ], termsVersionId: $termsId);
        $this->review($rejected, ReviewTask::DECISION_REJECT, 'images_not_matching', 'الصور لعقار آخر. ارفع صور الشقة نفسها ثم أعد الإرسال.');

        $this->listing($owner, Listing::PUBLISHER_OWNER, 'house', 'rent', [
            'region' => 'damascus-dummar', 'title_ar' => 'منزل عربي للإيجار في دمر', 'area_sqm' => 180, 'rooms' => 4,
        ], images: 1, submit: false, wizardStep: 2);

        $apartment = $this->listing($owner, Listing::PUBLISHER_OWNER, 'apartment', 'sale', [
            'region' => 'damascus-mazzeh', 'title_ar' => 'شقة واسعة بإطلالة مفتوحة في المزة', 'address_line' => 'المزة، أوتوستراد المزة، قرب جامع الأكرم',
            'price_amount' => '120000', 'price_currency' => 'USD', 'rooms' => 3, 'bathrooms' => 2, 'floor' => 4, 'area_sqm' => 150,
            'furnishing' => Listing::FURNISHING_FURNISHED,
            'attributes' => ['finishing' => 'super_deluxe', 'ownership_type' => 'green_tabu', 'direction' => 'south', 'ac_units' => 3, 'has_balcony' => true, 'internet_4g' => true],
        ], termsVersionId: $termsId);
        $this->review($apartment, ReviewTask::DECISION_APPROVE);

        $house = $this->listing($owner, Listing::PUBLISHER_OWNER, 'house', 'rent', [
            'region' => 'damascus-kafr-souseh', 'title_ar' => 'منزل مفروش للإيجار في كفرسوسة',
            'price_amount' => '6500000', 'price_currency' => 'SYP', 'rooms' => 3, 'bathrooms' => 2, 'floor' => 1, 'area_sqm' => 140,
            'furnishing' => Listing::FURNISHING_FURNISHED,
            'attributes' => ['finishing' => 'deluxe', 'direction' => 'west', 'ac_units' => 2, 'has_rooftop' => true, 'serviced_area' => true],
        ], termsVersionId: $termsId);
        $this->review($house, ReviewTask::DECISION_APPROVE);

        $this->listing($owner, Listing::PUBLISHER_OWNER, 'villa', 'sale', [
            'region' => 'damascus-abu-rummaneh', 'title_ar' => 'فيلا مع مسبح في أبو رمانة',
            'price_amount' => '450000', 'price_currency' => 'USD', 'rooms' => 6, 'bathrooms' => 4, 'floor' => 0, 'area_sqm' => 420,
            'attributes' => ['finishing' => 'super_deluxe', 'has_pool' => true, 'prime_location' => true],
        ], termsVersionId: $termsId);

        return $owner;
    }

    /** A verified office on an active package: three published listings (one featured) and one in review. */
    private function seedOffice(string $phone): User
    {
        $owner = $this->customer($phone, 'أحمد (مكتب تجريبي)', ['individual', 'office'], 'damascus-malki');
        $office = $this->organization($owner, 'مكتب الشام العقاري (تجريبي)', 'damascus-malki', 'دمشق، المالكي، شارع عبد المنعم رياض');
        $office->forceFill([
            'verification_status' => 'verified', 'verified_at' => now(),
            'logo_path' => $this->image('logo', 400, 400)->store('organization-logos/'.$office->id, 'public'),
            'cover_path' => $this->image('cover', 1200, 600)->store('organization-covers/'.$office->id, 'public'),
        ])->save();
        OrganizationCapability::query()->where('organization_id', $office->id)->where('type', OrganizationCapability::TYPE_OFFICE)
            ->update(['status' => OrganizationCapability::STATUS_ACTIVE]);
        app(AuditRecorder::class)->record('organization.demo_seeded', $this->reviewer, 'organization', $office->id);

        app(SubscriptionLifecycle::class)->activateManually($office, $this->officePackage(), 30, 'Demo account sample content', $this->reviewer);

        $villa = $this->listing($owner, Listing::PUBLISHER_OFFICE, 'villa', 'sale', [
            'region' => 'damascus-malki', 'title_ar' => 'فيلا فاخرة مع حديقة في المالكي',
            'price_amount' => '650000', 'price_currency' => 'USD', 'rooms' => 7, 'bathrooms' => 5, 'floor' => 0, 'area_sqm' => 500,
            'attributes' => ['finishing' => 'super_deluxe', 'ownership_type' => 'green_tabu', 'has_pool' => true, 'prime_location' => true, 'ac_units' => 6],
        ]);
        $this->review($villa, ReviewTask::DECISION_APPROVE);
        app(ListingFeaturingService::class)->feature($villa->refresh());

        $officeSpace = $this->listing($owner, Listing::PUBLISHER_OFFICE, 'office', 'rent', [
            'region' => 'damascus-shaalan', 'title_ar' => 'مكتب تجاري للإيجار في الشعلان',
            'price_amount' => '900', 'price_currency' => 'USD', 'rooms' => 4, 'bathrooms' => 1, 'floor' => 3, 'area_sqm' => 120,
            'attributes' => ['finishing' => 'deluxe', 'air_conditioning' => true, 'internet_4g' => true],
        ]);
        $this->review($officeSpace, ReviewTask::DECISION_APPROVE);

        $shop = $this->listing($owner, Listing::PUBLISHER_OFFICE, 'shop', 'sale', [
            'region' => 'damascus-salhiyeh', 'title_ar' => 'محل تجاري على شارع رئيسي في الصالحية',
            'price_amount' => '1250000000', 'price_currency' => 'SYP', 'area_sqm' => 60,
            'attributes' => ['finishing' => 'standard', 'serviced_area' => true],
        ]);
        $this->review($shop, ReviewTask::DECISION_APPROVE);

        $this->listing($owner, Listing::PUBLISHER_OFFICE, 'apartment', 'rent', [
            'region' => 'damascus-baramkeh', 'title_ar' => 'شقة طلابية للإيجار في البرامكة',
            'price_amount' => '350', 'price_currency' => 'USD', 'rooms' => 2, 'bathrooms' => 1, 'floor' => 2, 'area_sqm' => 85,
            'furnishing' => Listing::FURNISHING_SEMI_FURNISHED,
        ]);

        return $owner;
    }

    /** A seeker with favourites, a brokerage inquiry, an answered request and one in review. */
    private function seedSeeker(string $phone): User
    {
        $seeker = $this->customer($phone, 'سارة (باحثة تجريبية)', ['individual'], 'damascus-mazzeh');
        $public = Listing::query()->publiclyVisible()->where('owner_user_id', '!=', $seeker->id)->orderBy('published_at')->get();

        foreach ($public->take(2) as $listing) {
            ListingFavorite::query()->create(['user_id' => $seeker->id, 'listing_id' => $listing->id, 'favorited_at' => now()]);
        }

        $brokered = $public->firstWhere('publisher_type', Listing::PUBLISHER_OWNER);
        if ($brokered instanceof Listing) {
            app(InquiryIntake::class)->contact($seeker, $brokered->id, BrokerageInquiry::CHANNEL_WHATSAPP);
        }

        $requests = app(SeekerRequests::class);
        $answered = $requests->submit($seeker, $this->criteria('house', 'rent', 'damascus-kafr-souseh', '3000000', '8000000', 'SYP', [
            'rooms' => 3, 'description' => 'منزل مفروش قريب من الخدمات، لعائلة من أربعة أشخاص.',
        ]));
        $accepted = app(RequestInbox::class)->accept($this->reviewer, $answered, claimIfUnassigned: true);
        $offer = $public->first(fn (Listing $listing): bool => $listing->purpose?->code === 'rent');
        if ($offer instanceof Listing) {
            app(RequestOffers::class)->send($this->reviewer, $accepted, [$offer->id], 'هذا المنزل يطابق المنطقة والميزانية التي طلبتها.');
        }

        $requests->submit($seeker, $this->criteria('apartment', 'sale', 'damascus-mazzeh', '0', '150000', 'USD', [
            'rooms' => 3, 'area_sqm' => 130, 'description' => 'شقة طابق متوسط مع مصعد.',
        ]));

        return $seeker;
    }

    /** A developer with an approved capability and a published project (D3, gated). */
    private function seedDeveloper(string $phone): User
    {
        $owner = $this->customer($phone, 'خالد (مطوّر تجريبي)', ['individual', 'developer'], 'damascus-mazzeh');
        $organization = $this->organization($owner, 'شركة الإعمار للتطوير العقاري (تجريبي)', 'damascus-mazzeh', 'دمشق، المزة، فيلات غربية');
        $this->approveCapability($owner, $organization, OrganizationCapability::TYPE_DEVELOPER);

        $projects = app(ProjectPublishing::class);
        $project = $projects->createDraft([
            'name' => 'أبراج المزة السكنية (تجريبي)',
            'description' => 'ثلاثة أبراج سكنية مع مواقف وحديقة داخلية. '.self::DEMO_NOTE,
            'region_id' => $this->regionId('damascus-mazzeh'),
            'address_line' => 'المزة، قرب دوار المواساة',
            'current_status_note' => 'اكتمل الهيكل حتى الطابق الخامس',
            'construction_status' => 'under_construction',
            'completion_percentage' => 40,
            'delivery_date' => now()->addYear()->endOfQuarter()->toDateString(),
            'delivery_precision' => 'quarter',
            'payment_method' => 'both',
            'units' => [
                ['unit_code' => 'A-302', 'details' => 'غرفتان، إطلالة شمالية', 'rooms' => 2, 'area_sqm' => '95', 'price_amount' => '62000', 'price_currency' => 'USD', 'availability' => 'available'],
                ['unit_code' => 'B-805', 'details' => '3 غرف، زاوية', 'rooms' => 3, 'area_sqm' => '140', 'price_amount' => '98000', 'price_currency' => 'USD', 'availability' => 'reserved'],
                ['unit_code' => 'C-101', 'details' => 'استوديو', 'rooms' => 1, 'area_sqm' => '45', 'price_amount' => '450000000', 'price_currency' => 'SYP', 'availability' => 'available'],
            ],
        ], Project::PUBLISHER_DEVELOPER, $organization->id, $owner);
        $projects->addMedia($project, ProjectMedia::KIND_CURRENT_STATE, $this->image('site', 1200, 800), $owner);
        $projects->addMedia($project, ProjectMedia::KIND_RENDER, $this->image('render', 1200, 800), $owner);
        $projects->submit($project, $owner);
        $this->approveInvestment(InvestmentReviewTask::SUBJECT_PROJECT, $project->id);

        return $owner;
    }

    /** An investment company with an approved capability and a published opportunity (D3, gated). */
    private function seedInvestmentCompany(string $phone): User
    {
        $owner = $this->customer($phone, 'ليلى (شركة استثمار تجريبية)', ['individual', 'investment_company'], 'damascus-old-city');
        $organization = $this->organization($owner, 'صندوق الشام للاستثمار (تجريبي)', 'damascus-old-city', 'دمشق القديمة، باب توما');
        $this->approveCapability($owner, $organization, OrganizationCapability::TYPE_INVESTMENT_COMPANY);

        $opportunities = app(OpportunityPublishing::class);
        $opportunity = $opportunities->createDraft([
            'kind' => 'collective_fund',
            'title' => 'ترميم بيت دمشقي إلى فندق تراثي (تجريبي)',
            'underlying_description' => 'تحويل بيت دمشقي قديم إلى فندق بوتيك من 12 غرفة. '.self::DEMO_NOTE,
            'region_id' => $this->regionId('damascus-old-city'),
            'currency' => 'USD',
            'total_cost_amount' => '500000',
            'minimum_participation_amount' => '5000',
            'collection_closes_on' => now()->addMonths(2)->toDateString(),
            'investment_starts_on' => now()->addMonths(3)->startOfMonth()->toDateString(),
            'investment_starts_precision' => 'month',
            'expected_return_percentage' => '12.50',
            'expected_return_note' => 'سنوياً بعد مصاريف التشغيل',
            'return_period' => 'annual',
            'return_is_estimated' => true,
            'funds_return_on' => now()->addYears(3)->toDateString(),
            'completion_percentage' => 10,
        ], Opportunity::PUBLISHER_COMPANY, $organization->id, $owner);
        $opportunities->addFile($opportunity, OpportunityFile::KIND_IMAGE, true, $this->image('hotel', 1200, 800), $owner);
        $opportunities->submit($opportunity, $owner);
        $this->approveInvestment(InvestmentReviewTask::SUBJECT_OPPORTUNITY, $opportunity->id);

        return $owner;
    }

    /** @param list<string> $accountTypes */
    private function customer(string $phone, string $name, array $accountTypes, string $homeRegion): User
    {
        $user = new User;
        $user->forceFill([
            'phone' => $phone, 'display_name' => $name, 'preferred_language' => 'ar', 'status' => 'active',
            'phone_verified_at' => now(), 'requested_account_types' => $accountTypes, 'marketing_opt_in' => false,
            'home_region_id' => $this->regionId($homeRegion),
        ])->save();
        app(AuditRecorder::class)->record('customer.demo_seeded', $this->reviewer, 'customer', $user->id);

        return $user;
    }

    /** An active organization registered as the app does, with the office capability inactive. */
    private function organization(User $owner, string $name, string $region, string $address): Organization
    {
        $registration = 'DEMO-'.Str::upper(Str::random(10));
        $organization = new Organization;
        $organization->forceFill([
            'owner_user_id' => $owner->id, 'slug' => 'demo-'.Str::lower(Str::random(12)),
            'commercial_name' => $name, 'address' => $address, 'region_id' => $this->regionId($region),
            'contact_numbers' => [$owner->phone], 'whatsapp_number' => $owner->phone,
            'commercial_registration_number' => $registration, 'commercial_registration_hash' => hash('sha256', $registration),
            'verification_status' => 'draft', 'account_status' => 'active',
        ])->save();
        OrganizationCapability::query()->create(['organization_id' => $organization->id, 'type' => OrganizationCapability::TYPE_OFFICE, 'status' => OrganizationCapability::STATUS_INACTIVE]);

        return $organization;
    }

    /** UC-30: request the capability, upload every required document, submit and approve. */
    private function approveCapability(User $owner, Organization $organization, string $type): void
    {
        $verification = app(CapabilityVerification::class);
        $verification->request($owner, $organization, $type);
        $required = DocumentRequirement::query()->where('organization_type', $type)->where('is_active', true)->where('is_required', true)->pluck('code');
        foreach ($required as $documentType) {
            $verification->uploadDocument($owner, $organization, $type, (string) $documentType, $this->image('document', 900, 1200));
        }
        $request = $verification->submit($owner, $organization, $type);
        $verification->decide($this->reviewer, $request, CapabilityRequest::DECISION_APPROVED, null);
    }

    /**
     * Creates a listing through the publishing service and, unless told to stop
     * at the draft, submits it for review.
     *
     * @param  array<string, mixed>  $details  Draft fields; `region` is a region code and `attributes` are keyed by attribute code.
     */
    private function listing(User $publisher, string $publisherType, string $typeCode, string $purposeCode, array $details, int $images = 3, ?string $termsVersionId = null, bool $submit = true, ?int $wizardStep = null): Listing
    {
        $publishing = app(ListingPublishing::class);
        $typeId = (string) PropertyType::query()->where('code', $typeCode)->value('id');
        $purposeId = (string) PropertyPurpose::query()->where('code', $purposeCode)->value('id');

        $listing = $publishing->createDraft($publisher, $publisherType, $typeId, $purposeId, $wizardStep);
        $fields = array_diff_key($details, ['region' => true, 'attributes' => true]) + [
            'region_id' => $this->regionId((string) $details['region']),
            'description' => self::DEMO_NOTE,
            'attributes' => $this->attributeValues($typeId, (array) ($details['attributes'] ?? [])),
        ];
        if ($wizardStep !== null) {
            $fields['wizard_step'] = $wizardStep;
        }
        $publishing->updateDraft($listing, $publisher, $fields);
        for ($i = 0; $i < $images; $i++) {
            $publishing->addImage($listing, $publisher, $this->image('listing', 1200, 800));
        }
        if ($submit) {
            $publishing->submit($listing->refresh(), $publisher, $termsVersionId, '127.0.0.1', 'DemoAccountSeeder');
        }

        return $listing->refresh();
    }

    /**
     * Attribute values keyed by definition id. A select value is an option
     * code; attributes the type does not use are left out.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function attributeValues(string $propertyTypeId, array $values): array
    {
        $mapped = PropertyTypeAttribute::query()->where('property_type_id', $propertyTypeId)->pluck('attribute_definition_id')->all();
        $result = [];
        foreach ($values as $code => $value) {
            $definition = AttributeDefinition::query()->where('code', $code)->where('is_active', true)->first();
            if (! $definition instanceof AttributeDefinition || ! in_array($definition->id, $mapped, true)) {
                continue;
            }
            if ($definition->value_type === 'select') {
                $value = AttributeOption::query()->where('attribute_definition_id', $definition->id)->where('code', $value)->where('is_active', true)->value('id');
                if ($value === null) {
                    continue;
                }
            }
            $result[$definition->id] = $value;
        }

        return $result;
    }

    /** Claims the open review task of a listing and records the decision. */
    private function review(Listing $listing, string $decision, ?string $reasonCode = null, ?string $note = null): void
    {
        $queue = app(ReviewQueue::class);
        $task = ReviewTask::query()->where('listing_id', $listing->id)->where('status', ReviewTask::STATUS_OPEN)->firstOrFail();
        $claim = $queue->claim($task, $this->reviewer);
        $queue->decide($claim['task'], $this->reviewer, $claim['claim_token'], $decision, $reasonCode, $note);
    }

    private function approveInvestment(string $subjectType, string $subjectId): void
    {
        $queue = app(InvestmentReviewQueue::class);
        $task = InvestmentReviewTask::query()->where('subject_type', $subjectType)->where('subject_id', $subjectId)
            ->where('status', InvestmentReviewTask::STATUS_OPEN)->firstOrFail();
        $claim = $queue->claim($task, $this->reviewer);
        $queue->decide($claim['task'], $this->reviewer, $claim['claim_token'], InvestmentReviewTask::DECISION_APPROVE, null);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function criteria(string $typeCode, string $purposeCode, string $region, string $budgetMin, string $budgetMax, string $currency, array $extra): array
    {
        return $extra + [
            'property_type_id' => PropertyType::query()->where('code', $typeCode)->value('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', $purposeCode)->value('id'),
            'region_id' => $this->regionId($region),
            'budget_min' => $budgetMin, 'budget_max' => $budgetMax, 'budget_currency' => $currency,
        ];
    }

    /** The brokerage terms in force; a demo version is published when none is. */
    private function brokerageTermsId(): string
    {
        $terms = app(BrokerageTermsService::class);
        $current = $terms->currentPublished();
        if ($current !== null) {
            return $current->id;
        }

        $draft = $terms->draft([
            'title_ar' => 'شروط الوساطة (نسخة تجريبية)',
            'title_en' => 'Brokerage terms (demo version)',
            'body_ar' => 'نسخة تجريبية لاختبار التطبيق. تُستبدل بالشروط المعتمدة من لوحة التحكم قبل الإطلاق.',
            'body_en' => 'A demo version for app testing. Replace it with the approved terms from the dashboard before launch.',
        ], $this->reviewer->id);

        return $terms->publish($draft, $this->reviewer->id)->id;
    }

    /** A published package that allows featuring; a demo package is published when none fits. */
    private function officePackage(): SubscriptionPackageVersion
    {
        $existing = SubscriptionPackageVersion::query()->where('status', SubscriptionPackageVersion::STATUS_PUBLISHED)
            ->where('listing_limit', '>=', 10)->where('featured_credit', '>=', 1)->orderBy('price_amount')->first();
        if ($existing instanceof SubscriptionPackageVersion) {
            return $existing;
        }

        $package = SubscriptionPackage::query()->firstOrCreate(['code' => 'demo_professional'], [
            'name_ar' => 'الباقة الاحترافية (تجريبية)', 'name_en' => 'Professional (demo)', 'is_active' => true,
            'display_order' => 99, 'created_by' => $this->reviewer->id,
        ]);
        $version = new SubscriptionPackageVersion;
        $version->forceFill([
            'package_id' => $package->id,
            'version_number' => (int) SubscriptionPackageVersion::query()->where('package_id', $package->id)->max('version_number') + 1,
            'name_ar' => 'الباقة الاحترافية (تجريبية)', 'name_en' => 'Professional (demo)',
            'tagline_ar' => 'للمكاتب المتوسطة', 'tagline_en' => 'For mid-size offices',
            'price_amount' => '59', 'price_currency' => 'USD', 'duration_days' => 30, 'listing_limit' => 25,
            'featured_credit' => 5, 'social_publication_quota' => 2, 'includes_verified_badge' => true, 'includes_search_priority' => true,
            'status' => SubscriptionPackageVersion::STATUS_PUBLISHED, 'published_at' => now(), 'created_by' => $this->reviewer->id,
        ])->save();

        return $version;
    }

    /** The staff record that makes demo review decisions. It stays suspended, so it can never sign in. */
    private function contentReviewer(): StaffUser
    {
        $existing = StaffUser::query()->where('username', 'inside-demo-content')->first();
        if ($existing instanceof StaffUser) {
            return $existing;
        }

        $staff = new StaffUser;
        $staff->forceFill([
            'username' => 'inside-demo-content', 'full_name' => 'محتوى تجريبي (INSIDE)',
            'email' => 'demo-content@inside.invalid', 'password' => bcrypt(Str::random(64)),
            'status' => 'suspended', 'auth_version' => 1,
        ])->save();

        return $staff;
    }

    private function regionId(string $code): string
    {
        return (string) Region::query()->where('code', $code)->value('id');
    }

    /**
     * A distinct JPEG drawn on the fly (sky, ground and a building), so the
     * duplicate detector never pairs two demo listings by their images.
     */
    private function image(string $name, int $width, int $height): UploadedFile
    {
        $this->imageCounter++;
        $canvas = imagecreatetruecolor($width, $height);
        if ($canvas === false) {
            throw new RuntimeException('The GD extension could not create a demo image.');
        }
        $sky = [mt_rand(90, 170), mt_rand(150, 210), mt_rand(200, 250)];
        for ($y = 0; $y < $height; $y++) {
            $shade = (int) (40 * $y / $height);
            imageline($canvas, 0, $y, $width, $y, (int) imagecolorallocate($canvas, min(255, $sky[0] + $shade), min(255, $sky[1] + $shade), min(255, $sky[2] + $shade)));
        }
        imagefilledrectangle($canvas, 0, (int) ($height * 0.72), $width, $height, (int) imagecolorallocate($canvas, mt_rand(70, 120), mt_rand(120, 170), mt_rand(60, 100)));
        $left = (int) ($width * mt_rand(15, 35) / 100);
        $right = (int) ($width * mt_rand(65, 85) / 100);
        $top = (int) ($height * mt_rand(30, 45) / 100);
        imagefilledrectangle($canvas, $left, $top, $right, (int) ($height * 0.8), (int) imagecolorallocate($canvas, mt_rand(200, 245), mt_rand(180, 230), mt_rand(150, 210)));
        imagefilledpolygon($canvas, [$left - 20, $top, $right + 20, $top, (int) (($left + $right) / 2), (int) ($top - $height * 0.18)], (int) imagecolorallocate($canvas, mt_rand(140, 190), mt_rand(50, 90), mt_rand(40, 70)));
        $window = (int) imagecolorallocate($canvas, 70, 110, 150);
        $step = max(30, (int) (($right - $left) / 4));
        for ($x = $left + 15; $x + 30 < $right; $x += $step) {
            imagefilledrectangle($canvas, $x, $top + 25, $x + 30, $top + 65, $window);
        }
        imagestring($canvas, 5, 16, 16, 'INSIDE DEMO #'.$this->imageCounter, (int) imagecolorallocate($canvas, 255, 255, 255));

        $path = $this->workDirectory.'/'.$name.'-'.$this->imageCounter.'.jpg';
        imagejpeg($canvas, $path, 85);
        imagedestroy($canvas);

        return new UploadedFile($path, basename($path), 'image/jpeg', null, true);
    }
}
