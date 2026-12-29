<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Shared\Contracts\AuditRecorder;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\Brokerage\Application\Services\BrokerageTermsService;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeOption;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyTypeAttribute;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Application\Services\InvestmentReviewQueue;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask as InvestmentReviewTask;
use Modules\Listings\Application\Services\ListingPublishing;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Moderation\Application\Services\ReviewQueue;
use Modules\Moderation\Infrastructure\Persistence\Models\ListingReport;
use Modules\Moderation\Infrastructure\Persistence\Models\ReviewTask;
use Modules\Organizations\Application\Services\CapabilityVerification;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityRequest;
use Modules\Organizations\Infrastructure\Persistence\Models\DocumentRequirement;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationDocument;
use Modules\Payments\Application\Services\ManualPaymentAccounts;
use Modules\Payments\Application\Services\PaymentProofs;
use Modules\Payments\Application\Services\PaymentSettings;
use Modules\Payments\Application\Services\PaymentSettlement;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Settings\Application\Services\ExchangeRateLookup;
use Modules\Settings\Infrastructure\Persistence\Models\ExchangeRate;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackage;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use RuntimeException;

/**
 * Building blocks of {@see DemoAccountSeeder}: accounts, organizations,
 * listings, reviews, payments and generated images, all through the same
 * services the app and the dashboard use.
 */
trait DemoSeedingToolkit
{
    /**
     * The packages screens (1:14648): name, tagline, monthly USD price, active
     * listings, featured credits, social posts, search priority, order,
     * whether the one-month free trial runs on it (1:13957 shows the trial on
     * Professional) and the verified badge (not included in Basic).
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: int, 7: int, 8: int, 9: bool, 10: int, 11: bool, 12: bool}>
     */
    private const DEMO_PACKAGES = [
        ['demo_basic', 'أساسية', 'Basic', 'للعقارات القليلة', 'For a few properties', '29', 10, 2, 0, false, 97, false, false],
        ['demo_professional', 'احترافية', 'Professional', 'للمكاتب النشطة', 'For active offices', '59', 25, 5, 4, true, 98, true, true],
        ['demo_elite', 'نخبة', 'Elite', 'للمكاتب الكبيرة', 'For large offices', '99', 60, 12, 10, true, 99, false, true],
    ];

    /** The note earlier seeds ended descriptions with; {@see DemoAccountSeeder::dropDemoLabels()} removes it. */
    private const DEMO_NOTE = 'إعلان تجريبي لاختبار تطبيق INSIDE.';

    /** The manual-transfer method the demo payments use. */
    private const PAYMENT_METHOD = 'sham_cash';

    private StaffUser $reviewer;

    private DemoContentLedger $ledger;

    private string $workDirectory;

    private int $imageCounter = 0;

    /** The real time the seed started; demo history is placed relative to it. */
    private CarbonImmutable $startedAt;

    private function daysAgo(int $days): CarbonImmutable
    {
        return $this->startedAt->subDays($days);
    }

    /**
     * Runs a step as if it happened at another time, so the services stamp
     * realistic history (approved weeks ago, an availability question already
     * asked). The real clock is restored afterwards.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $step
     * @return TResult
     */
    private function at(CarbonImmutable $moment, Closure $step): mixed
    {
        $previousMutable = Carbon::getTestNow();
        $previousImmutable = CarbonImmutable::getTestNow();
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
        try {
            return $step();
        } finally {
            Carbon::setTestNow($previousMutable);
            CarbonImmutable::setTestNow($previousImmutable);
        }
    }

    /** @param list<string> $accountTypes */
    private function customer(string $phone, string $name, array $accountTypes, string $homeRegion, bool $isLoginAccount = true): User
    {
        return $this->at($this->daysAgo(90), function () use ($phone, $name, $accountTypes, $homeRegion, $isLoginAccount): User {
            $user = new User;
            $user->forceFill([
                'phone' => $phone, 'display_name' => $name, 'preferred_language' => 'ar', 'status' => 'active',
                'phone_verified_at' => now(), 'requested_account_types' => $accountTypes, 'marketing_opt_in' => false,
                'home_region_id' => $this->regionId($homeRegion),
            ])->save();
            if ($isLoginAccount) {
                $this->ledger->tag($user, DemoContentLedger::LABEL_ACCOUNT);
            }
            app(AuditRecorder::class)->record('customer.demo_seeded', $this->reviewer, 'customer', $user->id);

            return $user;
        });
    }

    /** An active organization registered as the app does, with the office capability inactive. */
    private function organization(User $owner, string $name, string $region, string $address, ?string $description = null): Organization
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
        $profile = array_filter([
            'description' => $description,
            'working_hours' => 'السبت – الخميس، 9 صباحاً – 6 مساءً',
        ], fn (?string $value, string $column): bool => $value !== null && $organization->getConnection()->getSchemaBuilder()->hasColumn('organizations', $column), ARRAY_FILTER_USE_BOTH);
        if ($profile !== []) {
            $organization->forceFill($profile)->save();
        }
        OrganizationCapability::query()->create(['organization_id' => $organization->id, 'type' => OrganizationCapability::TYPE_OFFICE, 'status' => OrganizationCapability::STATUS_INACTIVE]);

        return $organization;
    }

    /**
     * Office verification as the dashboard approves it (OrganizationController):
     * the two required documents, then verified with the office capability active.
     */
    private function verifyOffice(Organization $office): void
    {
        $requirements = DocumentRequirement::query()->where('organization_type', OrganizationCapability::TYPE_OFFICE)
            ->where('is_active', true)->where('is_required', true)->get();
        foreach ($requirements as $requirement) {
            $file = $this->image('document', 600, 800);
            OrganizationDocument::query()->create([
                'organization_id' => $office->id, 'requirement_id' => $requirement->id, 'document_type' => $requirement->code,
                'disk' => 'local', 'path' => $file->store('organization-documents/'.$office->id, 'local'),
                'original_name' => $file->getClientOriginalName(), 'mime_type' => 'image/jpeg',
                'size_bytes' => (int) $file->getSize(), 'sha256' => (string) hash_file('sha256', (string) $file->getRealPath()), 'version' => 1,
            ]);
        }

        $office->forceFill([
            'verification_status' => 'verified', 'verified_at' => now(),
            'logo_path' => $this->image('logo', 320, 320)->store('organization-logos/'.$office->id, 'public'),
            'cover_path' => $this->image('cover', 960, 480)->store('organization-covers/'.$office->id, 'public'),
        ])->save();
        OrganizationCapability::query()->where('organization_id', $office->id)->where('type', OrganizationCapability::TYPE_OFFICE)
            ->update(['status' => OrganizationCapability::STATUS_ACTIVE]);
        app(AuditRecorder::class)->record('organization.demo_seeded', $this->reviewer, 'organization', $office->id);
    }

    /** UC-30: request the capability, upload every required document, submit and approve. */
    private function approveCapability(User $owner, Organization $organization, string $type): void
    {
        $verification = app(CapabilityVerification::class);
        $verification->request($owner, $organization, $type);
        $required = DocumentRequirement::query()->where('organization_type', $type)->where('is_active', true)->where('is_required', true)->pluck('code');
        foreach ($required as $documentType) {
            $verification->uploadDocument($owner, $organization, $type, (string) $documentType, $this->image('document', 600, 800));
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
            'description' => $this->listingDescription($details),
            'attributes' => $this->attributeValues($typeId, (array) ($details['attributes'] ?? [])),
        ];
        if ($wizardStep !== null) {
            $fields['wizard_step'] = $wizardStep;
        }
        $publishing->updateDraft($listing, $publisher, $fields);
        for ($i = 0; $i < $images; $i++) {
            $publishing->addImage($listing, $publisher, $this->image('listing', 960, 640));
        }
        if ($submit) {
            $publishing->submit($listing->refresh(), $publisher, $termsVersionId, '127.0.0.1', 'DemoAccountSeeder');
        }

        return $listing->refresh();
    }

    /**
     * A listing submitted and approved, optionally at an earlier time.
     *
     * @param  array<string, mixed>  $details
     */
    private function publishedListing(User $publisher, string $publisherType, string $typeCode, string $purposeCode, array $details, ?string $termsVersionId = null, ?CarbonImmutable $at = null): Listing
    {
        return $this->at($at ?? CarbonImmutable::now(), function () use ($publisher, $publisherType, $typeCode, $purposeCode, $details, $termsVersionId): Listing {
            $listing = $this->listing($publisher, $publisherType, $typeCode, $purposeCode, $details, termsVersionId: $termsVersionId);
            $this->review($listing, ReviewTask::DECISION_APPROVE);

            return $listing->refresh();
        });
    }

    /**
     * A description in the voice of the listing screens, from the listing's
     * own area, rooms, bathrooms, floor and furnishing.
     *
     * @param  array<string, mixed>  $details
     */
    private function listingDescription(array $details): string
    {
        $count = fn (int $value, string $one, string $two, string $many): string => match (true) {
            $value === 1 => $one, $value === 2 => $two, default => $value.' '.$many,
        };
        $parts = [];
        if (isset($details['area_sqm'])) {
            $parts[] = 'مساحة '.(int) $details['area_sqm'].' م²';
        }
        if (isset($details['rooms'])) {
            $parts[] = $count((int) $details['rooms'], 'غرفة واحدة', 'غرفتان', 'غرف');
        }
        if (isset($details['bathrooms'])) {
            $parts[] = $count((int) $details['bathrooms'], 'حمام واحد', 'حمامان', 'حمامات');
        }
        if (isset($details['floor'])) {
            $parts[] = (int) $details['floor'] === 0 ? 'طابق أرضي' : 'الطابق '.(int) $details['floor'];
        }
        $parts[] = match ($details['furnishing'] ?? null) {
            Listing::FURNISHING_FURNISHED => 'مفروش بالكامل',
            Listing::FURNISHING_SEMI_FURNISHED => 'مفروش جزئياً',
            Listing::FURNISHING_UNFURNISHED => 'غير مفروش',
            default => null,
        };

        return implode('، ', array_filter($parts)).'. قريب من الخدمات والمواصلات، والمعاينة بموعد مسبق.';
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

    private function decideInvestment(string $subjectType, string $subjectId, string $decision = InvestmentReviewTask::DECISION_APPROVE, ?string $reason = null): void
    {
        $queue = app(InvestmentReviewQueue::class);
        $task = InvestmentReviewTask::query()->where('subject_type', $subjectType)->where('subject_id', $subjectId)
            ->where('status', InvestmentReviewTask::STATUS_OPEN)->firstOrFail();
        $claim = $queue->claim($task, $this->reviewer);
        $queue->decide($claim['task'], $this->reviewer, $claim['claim_token'], $decision, $reason);
    }

    /**
     * A listing report as the app files it (ReportController::store): numbered,
     * open, with the duplicate key the «already reported» state reads.
     */
    private function report(User $reporter, Listing $listing, string $reason, string $description): ListingReport
    {
        $number = ((int) ListingReport::query()->max('reference_number')) + 1;
        $report = new ListingReport;
        $report->forceFill([
            'reference_number' => $number,
            'reference' => ListingReport::referenceFor($number),
            'listing_id' => $listing->id,
            'reporter_user_id' => $reporter->id,
            'reason' => $reason,
            'open_key' => ListingReport::openKey($listing->id, $reporter->id, $reason),
            'description' => $description,
            'status' => ListingReport::STATUS_OPEN,
        ])->save();

        return $report;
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

    /** The brokerage terms in force; the starter text is published when none is. */
    private function brokerageTermsId(): string
    {
        $terms = app(BrokerageTermsService::class);
        $current = $terms->currentPublished();
        if ($current !== null) {
            return $current->id;
        }

        $draft = $terms->draft(DemoHelpContent::brokerage(), $this->reviewer->id);
        $this->command?->warn('No brokerage terms were published: a starter version was published. Publish the approved terms before launch.');

        return $terms->publish($draft, $this->reviewer->id)->id;
    }

    /**
     * A published package that allows featuring and social publication. When
     * none fits, the demo packages from the packages screens are published
     * (Basic 29, Professional 59 and Elite 99 USD) and Professional is used.
     */
    private function officePackage(): SubscriptionPackageVersion
    {
        $existing = SubscriptionPackageVersion::query()->where('status', SubscriptionPackageVersion::STATUS_PUBLISHED)
            ->where('listing_limit', '>=', 10)->where('featured_credit', '>=', 3)->where('social_publication_quota', '>=', 3)
            ->whereHas('package', fn ($package) => $package->where('is_active', true))
            ->orderBy('price_amount')->first();
        if ($existing instanceof SubscriptionPackageVersion) {
            return $existing;
        }

        $versions = [];
        foreach (self::DEMO_PACKAGES as [$code, $nameAr, $nameEn, $taglineAr, $taglineEn, $price, $limit, $featured, $social, $priority, $order, $trial, $badge]) {
            $package = SubscriptionPackage::query()->firstOrCreate(['code' => $code], [
                'name_ar' => $nameAr, 'name_en' => $nameEn, 'is_active' => true,
                'display_order' => $order, 'created_by' => $this->reviewer->id,
            ]);
            $version = SubscriptionPackageVersion::query()->where('package_id', $package->id)->where('status', SubscriptionPackageVersion::STATUS_PUBLISHED)->first();
            if (! $version instanceof SubscriptionPackageVersion) {
                $version = new SubscriptionPackageVersion;
                $version->forceFill([
                    'package_id' => $package->id,
                    'version_number' => (int) SubscriptionPackageVersion::query()->where('package_id', $package->id)->max('version_number') + 1,
                    'name_ar' => $nameAr, 'name_en' => $nameEn, 'tagline_ar' => $taglineAr, 'tagline_en' => $taglineEn,
                    'price_amount' => $price, 'price_currency' => 'USD', 'duration_days' => 30, 'listing_limit' => $limit,
                    'featured_credit' => $featured, 'social_publication_quota' => $social, 'includes_verified_badge' => $badge, 'includes_search_priority' => $priority,
                    'trial_available' => $trial, 'status' => SubscriptionPackageVersion::STATUS_PUBLISHED, 'published_at' => now(), 'created_by' => $this->reviewer->id,
                ])->save();
            }
            $versions[$code] = $version;
        }

        return $versions['demo_professional'];
    }

    /**
     * Packages an earlier demo seed published under the old «(تجريبية)» names
     * get the names, taglines, quotas and trial of {@see self::DEMO_PACKAGES}.
     * A package renamed from the dashboard is left alone.
     *
     * @return int The number of packages updated.
     */
    private function alignDemoPackages(): int
    {
        $updated = 0;
        foreach (self::DEMO_PACKAGES as [$code, $nameAr, $nameEn, $taglineAr, $taglineEn, , $limit, $featured, $social, $priority, , $trial, $badge]) {
            $package = SubscriptionPackage::query()->where('code', $code)->first();
            if (! $package instanceof SubscriptionPackage || ! $this->ledger->owns($package) || ! str_ends_with((string) $package->getAttribute('name_ar'), '(تجريبية)')) {
                continue;
            }
            $package->forceFill(['name_ar' => $nameAr, 'name_en' => $nameEn])->save();
            $versions = SubscriptionPackageVersion::query()->where('package_id', $package->id)
                ->where('status', SubscriptionPackageVersion::STATUS_PUBLISHED)->get();
            foreach ($versions as $version) {
                if (! $this->ledger->owns($version) || ! str_ends_with((string) $version->name_ar, '(تجريبية)')) {
                    continue;
                }
                $version->forceFill([
                    'name_ar' => $nameAr, 'name_en' => $nameEn, 'tagline_ar' => $taglineAr, 'tagline_en' => $taglineEn,
                    'listing_limit' => $limit, 'featured_credit' => $featured, 'social_publication_quota' => $social,
                    'includes_search_priority' => $priority, 'trial_available' => $trial, 'includes_verified_badge' => $badge,
                ])->save();
            }
            $updated++;
        }

        return $updated;
    }

    /** Replaces the placeholder brokerage terms an earlier demo seed published with {@see DemoHelpContent::brokerage()}. */
    private function replaceDemoBrokerageTerms(): bool
    {
        $terms = app(BrokerageTermsService::class);
        $current = $terms->currentPublished();
        if ($current === null || $current->title_ar !== 'شروط الوساطة (نسخة تجريبية)' || ! $this->ledger->owns($current)) {
            return false;
        }
        $terms->publish($terms->draft(DemoHelpContent::brokerage(), $this->reviewer->id), $this->reviewer->id);

        return true;
    }

    /**
     * What the demo payments need: the Sham Cash QR code, a USD rate and the
     * featuring and promotion prices. Each is created only when the
     * administration has not set it, and the purge removes it only while it
     * is unchanged. False when Sham Cash is switched off.
     */
    private function paymentsReady(): bool
    {
        if (! (bool) config('payments.methods.'.self::PAYMENT_METHOD.'.enabled')) {
            $this->command?->warn('Sham Cash is disabled (PAYMENT_SHAM_CASH_ENABLED): demo payments, featuring and paid promotion were skipped.');

            return false;
        }

        $accounts = app(ManualPaymentAccounts::class);
        if (! $accounts->hasQr(self::PAYMENT_METHOD)) {
            $accounts->replaceQr(self::PAYMENT_METHOD, $this->image('sham-cash-qr', 400, 400), $this->reviewer->id);
            $this->ledger->recordRow('payment_settings', 'key', 'manual_account.'.self::PAYMENT_METHOD, 'value');
            $this->ledger->recordFile(ManualPaymentAccounts::DISK, (string) $accounts->for(self::PAYMENT_METHOD)['qr_path']);
            $this->command?->warn('No Sham Cash QR code was set: a demo placeholder was stored. Upload the real QR code in the dashboard before launch.');
        }

        // The demo payment history starts about a week ago, so a rate must already apply then.
        if (app(ExchangeRateLookup::class)->latestBetween('USD', (string) config('payments.gateway_currency', 'SYP'), $this->daysAgo(10)) === null) {
            ExchangeRate::query()->create([
                'base_currency' => 'USD', 'quote_currency' => (string) config('payments.gateway_currency', 'SYP'), 'rate' => '13000',
                'effective_at' => $this->daysAgo(120), 'created_by' => $this->reviewer->id,
                'reason' => 'Demo rate for the demo payments; replace it with the real rate.',
            ]);
            $this->command?->warn('No USD exchange rate was set: a demo rate of 13,000 SYP was added. Set the real rate in the dashboard.');
        }

        $settings = app(PaymentSettings::class);
        if ($settings->featuringOptions() === []) {
            $settings->updateFeaturingOptions([['days' => 7, 'price_usd' => '5'], ['days' => 14, 'price_usd' => '9'], ['days' => 30, 'price_usd' => '16']], $this->reviewer->id);
            $this->ledger->recordRow('payment_settings', 'key', 'featuring_options', 'value');
        }
        if ($settings->promotionOptions() === []) {
            $options = [];
            foreach ([['home', 'organization', '6'], ['home', 'listing', '6'], ['search', 'listing', '4'], ['search', 'organization', '4']] as [$placement, $target, $rate]) {
                foreach ([7, 14, 30] as $days) {
                    $options[] = ['placement' => $placement, 'target_type' => $target, 'days' => $days, 'price_per_day_usd' => $rate];
                }
            }
            $settings->updatePromotionOptions($options, $this->reviewer->id);
            $this->ledger->recordRow('payment_settings', 'key', 'promotion_options', 'value');
        }

        return true;
    }

    /** The payer uploads a transfer receipt: the payment waits for review. */
    private function submitProof(Payment $payment, User $payer, string $note): Payment
    {
        return app(PaymentProofs::class)->submit($payment, $payer, $this->image('transfer-receipt', 600, 900), $note);
    }

    /** Finance confirms the transfer: the payment succeeds, a receipt is issued and the purchase is applied. */
    private function confirmTransfer(Payment $payment): Payment
    {
        return app(PaymentSettlement::class)->approveTransfer($payment, $this->reviewer, null, 'SC-'.random_int(10000000, 99999999), 'تحويل تجريبي');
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
     * duplicate detector never pairs two demo listings by their images and no
     * two transfer receipts share a hash.
     */
    /** A one-page PDF for the investment document lists, under the given file name. */
    private function pdf(string $fileName, string $heading): UploadedFile
    {
        $stream = 'BT /F1 22 Tf 72 760 Td ('.$heading.') Tj /F1 12 Tf 0 -30 Td (INSIDE sample document.) Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";

        $path = $this->workDirectory.'/document-'.(++$this->imageCounter).'.pdf';
        file_put_contents($path, $pdf);

        return new UploadedFile($path, $fileName, 'application/pdf', null, true);
    }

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
        imagestring($canvas, 5, 16, 16, 'INSIDE DEMO #'.$this->imageCounter.' '.Str::random(6), (int) imagecolorallocate($canvas, 255, 255, 255));

        $path = $this->workDirectory.'/'.$name.'-'.$this->imageCounter.'.jpg';
        imagejpeg($canvas, $path, 85);
        imagedestroy($canvas);

        return new UploadedFile($path, basename($path), 'image/jpeg', null, true);
    }
}
