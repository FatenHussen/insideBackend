<?php

namespace Modules\Investments\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;
use Tests\TestCase;

/**
 * FR-INV-04/05/06 and FR-ADM-14: opportunities with the mandatory
 * disclaimer, interest registration without any payment path, and INSIDE-only
 * follow-up with logged export and reveal.
 */
class OpportunityInterestTest extends TestCase
{
    use InvestmentTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvestmentWorld();
    }

    public function test_an_opportunity_is_reviewed_before_publication_and_always_shows_the_disclaimer(): void
    {
        [$company] = $this->company();
        $id = $this->submittedOpportunity($company);
        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertNotFound();

        $this->actingAsCustomer($company);
        $this->post('/api/v1/mobile/investments/company/opportunities/'.$id.'/files', ['kind' => 'document', 'file' => UploadedFile::fake()->create('study.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertConflict()->assertJsonPath('error.code', 'OPPORTUNITY_NOT_EDITABLE');

        $this->decide($id, 'approve');
        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()
            ->assertJsonPath('data.opportunity.kind', 'collective_fund')
            ->assertJsonPath('data.opportunity.minimum_participation.amount', '5000.5000')
            ->assertJsonPath('data.opportunity.minimum_participation.currency', 'USD')
            ->assertJsonPath('data.opportunity.publisher.name', 'Inside Capital')
            ->assertJsonPath('data.opportunity.disclaimer.id', $this->currentDisclaimerId())
            ->assertJsonPath('data.opportunity.disclaimer.version_number', 1)
            ->assertJsonMissingPath('data.opportunity.interest_count');
        $this->getJson('/api/v1/public/investments/opportunities?kind=deal')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson('/api/v1/public/investments/opportunities?kind=collective_fund')->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->assertDatabaseHas('analytics_events', ['event_type' => 'investment.opportunity_published', 'subject_id' => $id]);

        $admin = $this->signInStaff('admin');
        $this->postJson('/api/v1/admin/investments/disclaimers', ['body_ar' => 'نص التنبيه المحدّث للمستثمرين', 'body_en' => 'Updated investor disclaimer text'])
            ->assertCreated()->assertJsonPath('data.disclaimer.version_number', 2);
        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()
            ->assertJsonPath('data.opportunity.disclaimer.version_number', 2)
            ->assertJsonPath('data.opportunity.disclaimer.body.en', 'Updated investor disclaimer text');
        $this->assertDatabaseCount('investment_disclaimer_versions', 2);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.disclaimer_published', 'actor_id' => $admin->id]);

        $this->signInStaff('reviewer');
        $this->postJson('/api/v1/admin/investments/disclaimers', ['body_ar' => 'محاولة تعديل التنبيه', 'body_en' => 'Attempted change'])->assertForbidden();
        $this->actingAsCustomer($company);
        $this->patchJson('/api/v1/mobile/investments/company/opportunities/'.$id, ['disclaimer' => 'none'])->assertUnprocessable();
    }

    public function test_opportunity_dates_and_figures_are_validated(): void
    {
        [$company] = $this->company();
        $this->actingAsCustomer($company);
        $url = '/api/v1/mobile/investments/company/opportunities';

        $this->postJson($url, $this->opportunityPayload(['funds_return_on' => now()->addMonth()->toDateString()]))
            ->assertUnprocessable()->assertJsonPath('error.code', 'FUNDS_RETURN_BEFORE_INVESTMENT_START');
        $this->postJson($url, $this->opportunityPayload(['minimum_participation_amount' => '600000']))
            ->assertUnprocessable()->assertJsonPath('error.code', 'MINIMUM_PARTICIPATION_EXCEEDS_COST');
        $this->postJson($url, $this->opportunityPayload(['iban' => 'SY12', 'wallet_address' => '0xabc']))
            ->assertUnprocessable()->assertJsonValidationErrors(['iban', 'wallet_address'], 'error.details');
        $this->assertDatabaseCount('investment_opportunities', 0);
    }

    public function test_registering_interest_requires_login_and_the_current_disclaimer_and_is_idempotent(): void
    {
        [$company] = $this->company();
        $id = $this->publishedOpportunity($company);
        $url = '/api/v1/mobile/investments/opportunities/'.$id.'/interest';
        $disclaimerId = $this->currentDisclaimerId();

        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->postJson($url, ['disclaimer_acknowledged' => true, 'disclaimer_version_id' => $disclaimerId])->assertUnauthorized();

        $seeker = User::factory()->create();
        $this->actingAsCustomer($seeker);
        $this->postJson($url, ['expected_amount' => '10000'])->assertUnprocessable()->assertJsonValidationErrors(['disclaimer_acknowledged', 'disclaimer_version_id'], 'error.details');
        $this->postJson($url, ['disclaimer_acknowledged' => false, 'disclaimer_version_id' => $disclaimerId])->assertUnprocessable();
        $this->postJson($url, ['disclaimer_acknowledged' => true, 'disclaimer_version_id' => $disclaimerId, 'payment_method' => 'card', 'card_number' => '4111111111111111', 'paid_amount' => '100'])
            ->assertUnprocessable()->assertJsonValidationErrors(['payment_method', 'card_number', 'paid_amount'], 'error.details');

        $this->signInStaff('admin');
        $this->postJson('/api/v1/admin/investments/disclaimers', ['body_ar' => 'نسخة جديدة من التنبيه', 'body_en' => 'A newer disclaimer version'])->assertCreated();
        $this->actingAsCustomer($seeker);
        $this->postJson($url, ['disclaimer_acknowledged' => true, 'disclaimer_version_id' => $disclaimerId])
            ->assertUnprocessable()->assertJsonPath('error.code', 'DISCLAIMER_VERSION_MISMATCH');

        $current = $this->currentDisclaimerId();
        $this->postJson($url, ['disclaimer_acknowledged' => true, 'disclaimer_version_id' => $current, 'expected_amount' => '10000.5'])
            ->assertCreated()->assertJsonPath('data.created', true)->assertJsonPath('data.interest.expected_amount.amount', '10000.5000')
            ->assertJsonPath('data.interest.expected_amount.currency', 'USD');
        $this->postJson($url, ['disclaimer_acknowledged' => true, 'disclaimer_version_id' => $current, 'expected_amount' => '25000'])
            ->assertOk()->assertJsonPath('data.created', false)->assertJsonPath('data.interest.expected_amount.amount', '25000.0000');
        $this->getJson($url)->assertOk()->assertJsonPath('data.interest.expected_amount.amount', '25000.0000');

        $this->assertSame(1, Interest::query()->where('opportunity_id', $id)->count());
        $this->assertSame(1, DB::table('analytics_events')->where('event_type', 'investment.interest_registered')->count());
        $this->assertDatabaseHas('notifications_inbox', ['type' => 'investment.interest_registered', 'recipient_type' => 'staff']);
        foreach (['wallet', 'payment', 'collection', 'transaction'] as $fragment) {
            $this->assertSame([], array_filter(Schema::getColumnListing('investment_interests'), fn (string $column): bool => str_contains($column, $fragment)));
        }
    }

    /** The company sees how many registered («9 مهتم»), never who. */
    public function test_the_company_can_never_see_who_registered_interest(): void
    {
        [$company] = $this->company();
        $id = $this->publishedOpportunity($company);
        $seeker = User::factory()->create(['display_name' => 'Interested Seeker']);
        $this->actingAsCustomer($seeker);
        $this->postJson('/api/v1/mobile/investments/opportunities/'.$id.'/interest', ['disclaimer_acknowledged' => true, 'disclaimer_version_id' => $this->currentDisclaimerId()])->assertCreated();

        $this->actingAsCustomer($company);
        $own = $this->getJson('/api/v1/mobile/investments/company/opportunities/'.$id)->assertOk()
            ->assertJsonPath('data.opportunity.interest_count', 1)
            ->assertJsonMissingPath('data.opportunity.interests');
        $list = $this->getJson('/api/v1/mobile/investments/company/opportunities')->assertOk();
        foreach ([$own, $list] as $response) {
            $this->assertStringNotContainsString('Interested Seeker', (string) $response->getContent());
            $this->assertStringNotContainsString($seeker->phone, (string) $response->getContent());
        }
        $this->getJson('/api/v1/mobile/investments/company/opportunities/'.$id.'/interests')->assertNotFound();
        $this->getJson('/api/v1/admin/investments/interests?opportunity_id='.$id)->assertUnauthorized();
    }

    public function test_staff_list_masked_numbers_and_every_export_and_reveal_is_logged_while_a_reviewer_is_refused(): void
    {
        [$company] = $this->company();
        $id = $this->publishedOpportunity($company);
        $seeker = User::factory()->create(['display_name' => '=HYPERLINK("x")']);
        $this->actingAsCustomer($seeker);
        $interestId = (string) $this->postJson('/api/v1/mobile/investments/opportunities/'.$id.'/interest', ['disclaimer_acknowledged' => true, 'disclaimer_version_id' => $this->currentDisclaimerId(), 'expected_amount' => '7000'])
            ->assertCreated()->json('data.interest.id');

        $this->signInStaff('reviewer');
        $this->getJson('/api/v1/admin/investments/interests')->assertForbidden();
        $this->get('/api/v1/admin/investments/interests/export?opportunity_id='.$id.'&purpose=follow+up', ['Accept' => 'application/json'])->assertForbidden();
        $this->postJson('/api/v1/admin/investments/interests/'.$interestId.'/reveal-phone', ['purpose' => 'follow up'])->assertForbidden();
        $this->assertDatabaseCount('sensitive_access_logs', 0);

        $admin = $this->signInStaff('admin');
        $list = $this->getJson('/api/v1/admin/investments/interests?opportunity_id='.$id)->assertOk()
            ->assertJsonPath('data.items.0.id', $interestId)
            ->assertJsonPath('data.items.0.seeker.phone_masked', substr($seeker->phone, 0, 4).str_repeat('*', strlen($seeker->phone) - 6).substr($seeker->phone, -2));
        $this->assertStringNotContainsString($seeker->phone, (string) $list->getContent());
        $this->getJson('/api/v1/admin/investments/opportunities/'.$id)->assertOk()->assertJsonPath('data.opportunity.interest_count', 1);

        $this->postJson('/api/v1/admin/investments/interests/'.$interestId.'/reveal-phone', ['purpose' => 'Call to confirm interest'])
            ->assertOk()->assertJsonPath('data.phone', $seeker->phone);
        $this->assertDatabaseHas('sensitive_access_logs', ['actor_id' => $admin->id, 'target_type' => 'investment_interest', 'target_id' => $interestId, 'field' => 'phone', 'purpose' => 'Call to confirm interest']);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.interest_phone_revealed', 'actor_id' => $admin->id, 'target_id' => $interestId]);

        $export = $this->get('/api/v1/admin/investments/interests/export?opportunity_id='.$id.'&purpose=Monthly+follow-up');
        $export->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('X-Export-Row-Count', '1')->assertHeader('X-Export-Truncated', 'false');
        $csv = $export->streamedContent();
        $this->assertStringContainsString('seeker_phone', $csv);
        $this->assertStringContainsString($seeker->phone, $csv);
        $this->assertStringContainsString('7000.0000', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame(2, DB::table('sensitive_access_logs')->where('target_id', $interestId)->count());
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.interests_exported', 'actor_id' => $admin->id, 'target_id' => $id]);
    }

    public function test_admin_publishes_an_opportunity_as_inside(): void
    {
        $this->signInStaff('reviewer');
        $this->postJson('/api/v1/admin/investments/opportunities', $this->opportunityPayload())->assertForbidden();

        $admin = $this->signInStaff('admin');
        $id = (string) $this->postJson('/api/v1/admin/investments/opportunities', $this->opportunityPayload(['kind' => 'deal']))->assertCreated()->json('data.opportunity.id');
        $this->post('/api/v1/admin/investments/opportunities/'.$id.'/files', ['kind' => 'document', 'is_public' => true, 'file' => UploadedFile::fake()->create('brochure.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated();
        $this->post('/api/v1/admin/investments/opportunities/'.$id.'/files', ['kind' => 'document', 'file' => UploadedFile::fake()->create('contract.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated();
        $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertNotFound();
        $this->postJson('/api/v1/admin/investments/opportunities/'.$id.'/publish')->assertOk()->assertJsonPath('data.opportunity.status', 'published');

        $public = $this->getJson('/api/v1/public/investments/opportunities/'.$id)->assertOk()
            ->assertJsonPath('data.opportunity.publisher.type', 'inside')
            ->assertJsonCount(1, 'data.opportunity.files')
            ->assertJsonPath('data.opportunity.files.0.original_name', 'brochure.pdf');
        $this->get($public->json('data.opportunity.files.0.url'))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'investment.opportunity_published_as_inside', 'actor_id' => $admin->id, 'target_id' => $id]);
    }
}
