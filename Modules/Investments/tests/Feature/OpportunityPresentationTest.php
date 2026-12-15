<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The opportunity screen of the approved app design: return period and
 * estimate flag, month-precise start, payback months, cover image, file
 * sizes and download names, the verified company badge, and the signed-in
 * seeker's own registration state.
 */
class OpportunityPresentationTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    private const STUDY_NAME = 'دراسة الجدوى.pdf';

    private const STUDY_CONTENT = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_a_company_opportunity_shows_the_return_terms_payback_cover_and_files_publicly(): void
    {
        [$company, $organization] = $this->company();
        $organization->forceFill(['verification_status' => 'verified'])->save();
        $start = now()->addMonths(4)->startOfMonth();
        $id = $this->publishedWithFiles($company, [
            'investment_starts_on' => $start->toDateString(),
            'investment_starts_precision' => 'month',
            'funds_return_on' => $start->copy()->addMonths(36)->toDateString(),
            'expected_return_percentage' => '14',
            'return_period' => 'annual',
            'return_is_estimated' => true,
        ]);

        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $public = $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()
            ->assertJsonPath('data.opportunity.investment_starts_on', $start->toDateString())
            ->assertJsonPath('data.opportunity.investment_starts_precision', 'month')
            ->assertJsonPath('data.opportunity.expected_return.percentage', '14.00')
            ->assertJsonPath('data.opportunity.expected_return.period', 'annual')
            ->assertJsonPath('data.opportunity.expected_return.is_estimated', true)
            ->assertJsonPath('data.opportunity.payback_months', 36)
            ->assertJsonPath('data.opportunity.publisher.type', 'company')
            ->assertJsonPath('data.opportunity.publisher.verified', true)
            ->assertJsonCount(2, 'data.opportunity.files')
            ->assertJsonMissingPath('data.opportunity.viewer_interest');
        $files = $public->collect('data.opportunity.files');
        $image = $files->firstWhere('kind', 'image');
        $study = $files->firstWhere('original_name', self::STUDY_NAME);
        $this->assertSame($image['url'], $public->json('data.opportunity.cover_image_url'));
        $this->assertSame(strlen(self::STUDY_CONTENT), $study['size_bytes']);
        $this->assertIsInt($image['size_bytes']);
        $this->assertGreaterThan(0, $image['size_bytes']);

        $this->getJson('/api/v1/public/investments/opportunities')->assertOk()
            ->assertJsonPath('data.items.0.payback_months', 36)
            ->assertJsonPath('data.items.0.cover_image_url', $image['url'])
            ->assertJsonMissingPath('data.items.0.viewer_interest');

        $this->actingAsCustomer($company);
        $own = $this->getJson('/api/v1/mobile/investments/company/opportunities/'.$id)->assertOk()
            ->assertJsonPath('data.opportunity.expected_return.period', 'annual')
            ->assertJsonCount(3, 'data.opportunity.files');
        $ownImage = $own->collect('data.opportunity.files')->firstWhere('kind', 'image');
        $this->assertSame($ownImage['url'], $own->json('data.opportunity.cover_image_url'));
    }

    public function test_new_fields_default_and_payback_counts_whole_months_only(): void
    {
        [$company] = $this->company();
        $start = now()->addMonths(4)->startOfMonth()->addDays(14);
        $id = $this->publishedWithFiles($company, [
            'investment_starts_on' => $start->toDateString(),
            'funds_return_on' => $start->copy()->addMonths(36)->subDay()->toDateString(),
        ], false);

        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()
            ->assertJsonPath('data.opportunity.investment_starts_precision', 'day')
            ->assertJsonPath('data.opportunity.expected_return.period', null)
            ->assertJsonPath('data.opportunity.expected_return.is_estimated', true)
            ->assertJsonPath('data.opportunity.expected_return.note', 'Annual, after operating costs')
            ->assertJsonPath('data.opportunity.payback_months', 35)
            ->assertJsonPath('data.opportunity.cover_image_url', null)
            ->assertJsonPath('data.opportunity.publisher.verified', true);
    }

    public function test_the_verified_badge_needs_an_active_investment_company_capability(): void
    {
        [$company, $organization] = $this->company();
        $organization->forceFill(['verification_status' => 'verified'])->save();
        $id = $this->publishedOpportunity($company);
        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()->assertJsonPath('data.opportunity.publisher.verified', true);

        OrganizationCapability::query()->where('organization_id', $organization->id)->update(['status' => OrganizationCapability::STATUS_REJECTED]);
        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()->assertJsonPath('data.opportunity.publisher.verified', false);
    }

    public function test_the_new_opportunity_fields_are_validated_and_can_be_changed_on_a_draft(): void
    {
        [$company] = $this->company();
        $this->actingAsCustomer($company);
        $url = '/api/v1/mobile/investments/company/opportunities';

        $this->postJson($url, $this->opportunityPayload(['return_period' => 'monthly', 'return_is_estimated' => 'perhaps', 'investment_starts_precision' => 'quarter']))
            ->assertUnprocessable()->assertJsonValidationErrors(['return_period', 'return_is_estimated', 'investment_starts_precision'], 'error.details');
        $this->assertDatabaseCount('investment_opportunities', 0);

        $id = (string) $this->postJson($url, $this->opportunityPayload(['return_period' => 'total', 'return_is_estimated' => false]))->assertCreated()
            ->assertJsonPath('data.opportunity.expected_return.period', 'total')
            ->assertJsonPath('data.opportunity.expected_return.is_estimated', false)
            ->json('data.opportunity.id');
        $this->patchJson($url.'/'.$id, ['return_period' => null, 'return_is_estimated' => '1', 'investment_starts_precision' => 'month'])->assertOk()
            ->assertJsonPath('data.opportunity.expected_return.period', null)
            ->assertJsonPath('data.opportunity.expected_return.is_estimated', true)
            ->assertJsonPath('data.opportunity.investment_starts_precision', 'month');
        $this->assertTrue(Opportunity::query()->findOrFail($id)->return_is_estimated);
    }

    public function test_an_inside_opportunity_written_by_staff_carries_the_new_fields_and_is_verified(): void
    {
        $this->signInStaff('admin');
        $id = (string) $this->postJson('/api/v1/admin/investments/opportunities', $this->opportunityPayload([
            'kind' => 'deal', 'return_period' => 'total', 'return_is_estimated' => false, 'investment_starts_precision' => 'month',
        ]))->assertCreated()
            ->assertJsonPath('data.opportunity.expected_return.period', 'total')
            ->assertJsonPath('data.opportunity.investment_starts_precision', 'month')
            ->json('data.opportunity.id');
        $this->patchJson('/api/v1/admin/investments/opportunities/'.$id, ['return_period' => 'annual'])->assertOk()
            ->assertJsonPath('data.opportunity.expected_return.period', 'annual');
        $this->postJson('/api/v1/admin/investments/opportunities/'.$id.'/publish')->assertOk();

        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()
            ->assertJsonPath('data.opportunity.publisher.type', 'inside')
            ->assertJsonPath('data.opportunity.publisher.verified', true)
            ->assertJsonPath('data.opportunity.expected_return.period', 'annual')
            ->assertJsonPath('data.opportunity.expected_return.is_estimated', false)
            ->assertJsonPath('data.opportunity.investment_starts_precision', 'month');
    }

    public function test_opportunity_files_download_under_their_uploaded_names_for_every_audience(): void
    {
        [$company] = $this->company();
        $id = $this->publishedWithFiles($company, []);

        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $public = $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk();
        $files = $public->collect('data.opportunity.files');
        $studyId = $files->firstWhere('original_name', self::STUDY_NAME)['id'];

        $this->assertStudyDisposition($this->get($files->firstWhere('id', $studyId)['url'])->assertOk()->assertHeader('Content-Type', 'application/pdf'));
        $this->get($files->firstWhere('kind', 'image')['url'])->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Content-Disposition', 'inline; filename=cover.jpg');

        $this->actingAsCustomer($company);
        $this->assertStudyDisposition($this->get('/api/v1/mobile/investments/company/opportunities/'.$id.'/files/'.$studyId)->assertOk());

        $this->signInStaff('admin');
        $this->assertStudyDisposition($this->get('/api/v1/admin/investments/opportunities/'.$id.'/files/'.$studyId)->assertOk());
    }

    public function test_the_public_detail_tells_a_signed_in_seeker_only_their_own_registration_state(): void
    {
        [$company] = $this->company();
        $id = $this->publishedOpportunity($company);
        $url = '/api/v1/public/investments/opportunities/'.$id;

        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.opportunity.viewer_interest');

        $seeker = User::factory()->create();
        $this->actingAsCustomer($seeker);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.opportunity.viewer_interest.registered', false)
            ->assertJsonPath('data.opportunity.viewer_interest.interest_id', null);
        $interestId = (string) $this->postJson('/api/v1/mobile/investments/opportunities/'.$id.'/interest', [
            'disclaimer_acknowledged' => true, 'disclaimer_version_id' => $this->currentDisclaimerId(), 'expected_amount' => '5000',
        ])->assertCreated()->json('data.interest.id');
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.opportunity.viewer_interest.registered', true)
            ->assertJsonPath('data.opportunity.viewer_interest.interest_id', $interestId);

        $this->actingAsCustomer(User::factory()->create());
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.opportunity.viewer_interest.registered', false)
            ->assertJsonPath('data.opportunity.viewer_interest.interest_id', null);

        $seekerToken = $seeker->createToken('mobile-device', ['customer'])->plainTextToken;
        $suspended = User::factory()->create(['status' => 'suspended']);
        $suspendedToken = $suspended->createToken('mobile-device', ['customer'])->plainTextToken;
        $this->withoutToken();

        $this->app['auth']->forgetGuards();
        $this->getJson($url, ['Authorization' => 'Bearer '.$seekerToken])->assertOk()
            ->assertJsonPath('data.opportunity.viewer_interest.interest_id', $interestId);
        $this->app['auth']->forgetGuards();
        $this->getJson($url, ['Authorization' => 'Bearer 999|not-a-real-token'])->assertOk()->assertJsonMissingPath('data.opportunity.viewer_interest');
        $this->app['auth']->forgetGuards();
        $this->getJson($url, ['Authorization' => 'Bearer '.$suspendedToken])->assertOk()->assertJsonMissingPath('data.opportunity.viewer_interest');

        $this->signInStaff('admin');
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.opportunity.viewer_interest');
    }

    /**
     * Creates, illustrates, submits and approves a company opportunity: a
     * public feasibility study, a public cover image and a review-only
     * contract, unless files are skipped.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function publishedWithFiles(User $company, array $overrides, bool $withFiles = true): string
    {
        $this->actingAsCustomer($company);
        $base = '/api/v1/mobile/investments/company/opportunities';
        $id = (string) $this->postJson($base, $this->opportunityPayload($overrides))->assertCreated()->json('data.opportunity.id');
        if ($withFiles) {
            $study = UploadedFile::fake()->createWithContent(self::STUDY_NAME, self::STUDY_CONTENT);
            $this->post($base.'/'.$id.'/files', ['kind' => 'document', 'is_public' => true, 'file' => $study], ['Accept' => 'application/json'])->assertCreated();
            $this->post($base.'/'.$id.'/files', ['kind' => 'image', 'file' => UploadedFile::fake()->image('cover.png', 800, 600)], ['Accept' => 'application/json'])->assertCreated();
            $this->post($base.'/'.$id.'/files', ['kind' => 'document', 'file' => UploadedFile::fake()->create('contract.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated();
        }
        $this->postJson($base.'/'.$id.'/submit')->assertOk();
        $this->decide($id, 'approve');

        return $id;
    }

    /**
     * The Arabic name travels in `filename*`, with an ASCII-only fallback `filename`.
     *
     * @param  TestResponse<Response>  $response
     */
    private function assertStudyDisposition(TestResponse $response): void
    {
        $header = (string) $response->headers->get('Content-Disposition');
        $this->assertStringStartsWith('inline; filename=', $header);
        $this->assertStringContainsString("filename*=utf-8''".rawurlencode(self::STUDY_NAME), $header);
        $this->assertMatchesRegularExpression('/^[\x20-\x7E]+$/', $header);
    }
}
