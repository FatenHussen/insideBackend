<?php

namespace Modules\Search\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Tests\Feature\ListingTestHelpers;
use Tests\TestCase;

/**
 * FR-SRCH-08: a shared /p/… or /offices/… link opens a short web page when
 * the app is not installed, and the /.well-known files hand it to the app
 * once the apps are configured.
 */
class SharePagesTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_a_shared_listing_opens_a_summary_page_while_it_is_public(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner);
        $reference = Listing::query()->findOrFail($id)->reference;

        // Not public before approval.
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->get('/p/'.$reference)->assertNotFound()->assertSee('هذا العقار لم يعد متاحاً.');

        $this->approve($id);
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->get('/p/'.strtolower($reference))->assertOk()
            ->assertSee('شقة واسعة في المزة')
            ->assertSee('120,000 USD')
            ->assertSee('og:title', false)
            ->assertSee($reference);
        $this->get('/p/IN-99999')->assertNotFound();
        // The page opens no session.
        $this->get('/p/'.$reference)->assertCookieMissing(config('session.cookie'));
    }

    public function test_a_shared_office_opens_its_page_and_a_suspended_one_does_not(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);
        $this->withoutToken();
        $this->app['auth']->forgetGuards();

        $this->get('/offices/'.$organization->slug)->assertOk()->assertSee('مكتب الاختبار')->assertSee('1 عقار منشور');

        $organization->forceFill(['account_status' => 'suspended'])->save();
        $this->get('/offices/'.$organization->slug)->assertNotFound()->assertSee('هذا المكتب غير متاح حالياً.');
    }

    public function test_the_app_link_files_list_no_app_until_configured(): void
    {
        $this->getJson('/.well-known/assetlinks.json')->assertOk()->assertExactJson([]);
        $this->getJson('/.well-known/apple-app-site-association')->assertOk()->assertExactJson(['applinks' => ['apps' => [], 'details' => []]]);

        config([
            'inside.apps.android_package' => 'sy.inside.app',
            'inside.apps.android_sha256_fingerprints' => 'AA:BB, CC:DD',
            'inside.apps.ios_app_ids' => 'TEAM123.sy.inside.app',
            // The investment paths join only with their gate (InvestmentSharePagesTest).
            'inside.features.investments' => false,
        ]);
        $this->getJson('/.well-known/assetlinks.json')->assertOk()
            ->assertJsonPath('0.target.package_name', 'sy.inside.app')
            ->assertJsonPath('0.target.sha256_cert_fingerprints', ['AA:BB', 'CC:DD']);
        $this->getJson('/.well-known/apple-app-site-association')->assertOk()
            ->assertJsonPath('applinks.details.0.appIDs', ['TEAM123.sy.inside.app'])
            ->assertJsonPath('applinks.details.0.paths', ['/p/*', '/offices/*']);
    }
}
