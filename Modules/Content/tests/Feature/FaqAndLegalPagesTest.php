<?php

namespace Modules\Content\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Tests\TestCase;

/**
 * «المساعدة والدعم» questions (Figma 1:7327) and «الشروط والخصوصية» texts
 * (1:7444): written in the dashboard, read in the app and on the website.
 */
class FaqAndLegalPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_questions_are_managed_in_the_dashboard_and_searched_in_the_app(): void
    {
        $this->signInAs('admin');
        $first = $this->postJson('/api/v1/admin/faqs', [
            'question_ar' => 'كيف بيشتغل طلب العقار؟', 'answer_ar' => 'بترسل مواصفات العقار وفريق Inside بيدوّرلك.', 'display_order' => 2,
        ])->assertCreated()->assertJsonPath('data.faq.is_active', true)->json('data.faq.id');
        $second = $this->postJson('/api/v1/admin/faqs', [
            'question_ar' => 'كيف بحذف حسابي؟', 'question_en' => 'How do I delete my account?', 'answer_ar' => 'من الإعدادات، حذف الحساب.', 'display_order' => 1,
        ])->assertCreated()->json('data.faq.id');
        $hidden = $this->postJson('/api/v1/admin/faqs', [
            'question_ar' => 'سؤال مخفي عن الحساب', 'answer_ar' => 'جواب مخفي', 'is_active' => false,
        ])->assertCreated()->json('data.faq.id');
        $this->postJson('/api/v1/admin/faqs', ['question_ar' => 'x'])->assertUnprocessable()
            ->assertJsonValidationErrors(['question_ar', 'answer_ar'], 'error.details');
        $this->patchJson('/api/v1/admin/faqs/'.$first, ['answer_en' => 'Send what you need and the team searches for you.'])->assertOk()
            ->assertJsonPath('data.faq.answer_en', 'Send what you need and the team searches for you.');
        $this->getJson('/api/v1/admin/faqs')->assertOk()->assertJsonCount(3, 'data.items');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'content.faq_updated', 'target_id' => $first]);

        $this->app['auth']->forgetGuards();
        $this->withoutToken();
        $this->getJson('/api/v1/public/faqs')->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $second)
            ->assertJsonPath('data.items.1.id', $first)
            ->assertJsonMissingPath('data.items.0.is_active');
        // Search covers questions and answers in both languages; hidden ones never match.
        $this->getJson('/api/v1/public/faqs?q='.urlencode('الحساب'))->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $second);
        $this->getJson('/api/v1/public/faqs?q=searches')->assertOk()->assertJsonPath('data.items.0.id', $first);
        $this->getJson('/api/v1/public/faqs?q=%25')->assertOk()->assertJsonCount(0, 'data.items');

        $this->signInAs('admin');
        $this->deleteJson('/api/v1/admin/faqs/'.$hidden)->assertOk();
        $this->assertDatabaseMissing('content_faqs', ['id' => $hidden]);
    }

    public function test_only_content_managers_change_questions(): void
    {
        $this->signInAs('support');
        $this->getJson('/api/v1/admin/faqs')->assertForbidden();
        $this->postJson('/api/v1/admin/faqs', ['question_ar' => 'سؤال', 'answer_ar' => 'جواب طويل'])->assertForbidden();
    }

    public function test_a_published_version_is_what_the_app_and_the_website_show_and_it_is_frozen(): void
    {
        $this->get('/terms')->assertNotFound();
        $this->getJson('/api/v1/public/legal-documents/terms')->assertNotFound();

        $this->signInAs('admin');
        $draft = $this->postJson('/api/v1/admin/legal-pages', [
            'type' => 'terms', 'version' => '2026-12-01', 'title_ar' => 'شروط الاستخدام',
            'body_ar' => "1. عن Inside\nInside منصة عقارية سورية.\n\n2. حسابك\nبتسجّل برقم هاتفك <b>ورمز</b> تحقق.",
        ])->assertCreated()->assertJsonPath('data.document.status', 'draft')->json('data.document.id');
        // A draft is not public yet.
        $this->getJson('/api/v1/public/legal-documents/terms')->assertNotFound();
        $this->patchJson('/api/v1/admin/legal-pages/'.$draft, ['title_en' => 'Terms of use'])->assertOk();
        $this->postJson('/api/v1/admin/legal-pages/'.$draft.'/publish')->assertOk()->assertJsonPath('data.document.status', 'published');

        $this->patchJson('/api/v1/admin/legal-pages/'.$draft, ['title_ar' => 'تغيير'])->assertConflict()->assertJsonPath('error.code', 'LEGAL_PAGE_PUBLISHED');
        $this->deleteJson('/api/v1/admin/legal-pages/'.$draft)->assertConflict();
        $this->postJson('/api/v1/admin/legal-pages', [
            'type' => 'terms', 'version' => '2026-12-01', 'title_ar' => 'شروط', 'body_ar' => str_repeat('نص ', 10),
        ])->assertUnprocessable()->assertJsonValidationErrors(['version'], 'error.details');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'content.legal_page_published', 'target_id' => $draft]);

        $this->app['auth']->forgetGuards();
        $this->withoutToken();
        $this->getJson('/api/v1/public/legal-documents/terms')->assertOk()
            ->assertJsonPath('data.document.version', '2026-12-01')
            ->assertJsonPath('data.document.title_en', 'Terms of use')
            ->assertJsonPath('data.document.format', 'text')
            ->assertJsonMissingPath('data.document.id');
        $this->assertNotNull($this->getJson('/api/v1/public/legal-documents/terms')->json('data.document.updated_at'));
        $this->getJson('/api/v1/public/legal-documents/privacy')->assertNotFound();
        $this->getJson('/api/v1/public/legal-documents/brokerage')->assertNotFound();

        // The website escapes the text: markup typed in the dashboard is shown, never run.
        $this->get('/terms')->assertOk()
            ->assertSee('شروط الاستخدام')
            ->assertSee('آخر تحديث', false)
            ->assertSee('&lt;b&gt;ورمز&lt;/b&gt;', false)
            ->assertDontSee('<b>ورمز</b>', false);
    }

    public function test_the_landing_page_shows_the_welcome_copy_and_only_configured_links(): void
    {
        config(['inside.apps.android_store_url' => 'https://play.google.com/store/apps/details?id=sy.inside.app', 'inside.apps.ios_store_url' => null]);

        $this->get('/')->assertOk()
            ->assertSee('بيتك القادم، من زاوية مختلفة')
            ->assertSee('Google Play')
            ->assertDontSee('App Store');
    }

    private function signInAs(string $role): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($staff);

        return $staff;
    }
}
