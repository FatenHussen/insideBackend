<?php

namespace Modules\Notifications\Tests\Feature;

use App\Shared\Contracts\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Notifications\Application\Services\NotificationTemplates;
use Modules\Notifications\Domain\NotificationActions;
use Tests\TestCase;

/**
 * The notification centre screen: inline answers on the availability
 * question, the unread badge, and list data that is deep-link only.
 */
class NotificationActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        app(NotificationTemplates::class)->register(['test.digest' => [
            'category' => 'operational', 'screen' => 'my_requests',
            'title_ar' => 'جديد', 'title_en' => 'New', 'body_ar' => ':count جديد', 'body_en' => ':count new',
        ]]);
    }

    public function test_the_availability_question_offers_inline_answers_and_other_types_none(): void
    {
        $user = User::factory()->create();
        $dispatcher = app(NotificationDispatcher::class);
        $dispatcher->toCustomer($user->id, 'listing.availability_question', [
            'listing_id' => '01a27000-0000-7000-8000-000000000001', 'reference' => 'LST-1', 'check_id' => '01a27000-0000-7000-8000-000000000002',
        ], 'availability-1');
        $dispatcher->toCustomer($user->id, 'test.digest', ['count' => 2], 'digest-1');

        Sanctum::actingAs($user, ['customer']);
        $items = array_column($this->getJson('/api/v1/mobile/notifications')->assertOk()->json('data.items'), null, 'type');

        $this->assertSame([
            ['key' => 'available', 'label_ar' => 'متاح', 'label_en' => 'Available'],
            ['key' => 'sold', 'label_ar' => 'بيع', 'label_en' => 'Sold'],
            ['key' => 'rented', 'label_ar' => 'أُجّر', 'label_en' => 'Rented'],
        ], $items['listing.availability_question']['actions']);
        $this->assertSame([], $items['test.digest']['actions']);
        $this->assertSame(['yes', 'found', 'close'], array_column(NotificationActions::for('request.continuation_question'), 'key'));
        $this->assertSame(['إي، لسا عم دوّر', 'لقيت عقار', 'ما عاد بدي، سكّر الطلب'], array_column(NotificationActions::for('request.continuation_question'), 'label_ar'));

        $id = $items['listing.availability_question']['id'];
        $this->postJson('/api/v1/mobile/notifications/'.$id.'/read')->assertOk()
            ->assertJsonPath('data.notification.actions.0.key', 'available');
    }

    public function test_unread_count_is_the_callers_own_badge(): void
    {
        $user = User::factory()->create();
        $someoneElse = User::factory()->create();
        $dispatcher = app(NotificationDispatcher::class);
        $dispatcher->toCustomer($user->id, 'test.digest', ['count' => 1], 'digest-a');
        $dispatcher->toCustomer($user->id, 'test.digest', ['count' => 2], 'digest-b');
        $dispatcher->toCustomer($someoneElse->id, 'test.digest', ['count' => 3], 'digest-c');

        $this->getJson('/api/v1/mobile/notifications/unread-count')->assertUnauthorized();

        Sanctum::actingAs($user, ['customer']);
        $badge = $this->getJson('/api/v1/mobile/notifications/unread-count')->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.unread_count', 2);
        $this->assertSame(['unread_count'], array_keys($badge->json('data')));

        $id = $this->getJson('/api/v1/mobile/notifications')->assertOk()->json('data.items.0.id');
        $this->postJson('/api/v1/mobile/notifications/'.$id.'/read')->assertOk();
        $this->getJson('/api/v1/mobile/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 1);

        $this->postJson('/api/v1/mobile/notifications/read-all')->assertOk();
        $this->getJson('/api/v1/mobile/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 0);
    }

    public function test_list_values_are_kept_as_data_and_never_rendered(): void
    {
        $user = User::factory()->create();
        $ids = ['01a27000-0000-7000-8000-00000000000a', '01a27000-0000-7000-8000-00000000000b'];
        app(NotificationDispatcher::class)->toCustomer($user->id, 'test.digest', ['count' => 2, 'request_ids' => $ids], 'digest-list');

        Sanctum::actingAs($user, ['customer']);
        $this->getJson('/api/v1/mobile/notifications')->assertOk()
            ->assertJsonPath('data.items.0.body.en', '2 new')
            ->assertJsonPath('data.items.0.data.request_ids', $ids);
    }
}
