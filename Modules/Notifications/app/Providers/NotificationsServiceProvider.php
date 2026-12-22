<?php

namespace Modules\Notifications\Providers;

use App\Shared\Contracts\NotificationDispatcher;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Modules\Notifications\Application\Services\DatabaseNotificationDispatcher;
use Modules\Notifications\Application\Services\NotificationTemplates;
use Modules\Notifications\Console\DispatchDueCampaigns;
use Modules\Notifications\Domain\Contracts\PushGateway;
use Modules\Notifications\Infrastructure\Integrations\DeregisterDevicesOnDeletion;
use Modules\Notifications\Infrastructure\Integrations\FcmCredentials;
use Modules\Notifications\Infrastructure\Integrations\FcmPushGateway;
use Modules\Notifications\Infrastructure\Integrations\UnavailablePushGateway;

class NotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->singleton(NotificationTemplates::class);
        $this->app->bind(NotificationDispatcher::class, DatabaseNotificationDispatcher::class);

        /** FCM only when selected and its credentials parse; otherwise nothing pretends to deliver. */
        $this->app->bind(PushGateway::class, function (Application $app): PushGateway {
            $credentials = config('notifications.push.driver') === 'fcm'
                ? FcmCredentials::fromConfiguration((string) config('notifications.push.fcm.credentials'), (string) config('notifications.push.fcm.project_id'))
                : null;

            return $credentials === null
                ? new UnavailablePushGateway
                : $app->make(FcmPushGateway::class, ['credentials' => $credentials]);
        });
        $this->app->tag([DeregisterDevicesOnDeletion::class], 'inside.customer_deletion_participants');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Notifications', 'database/migrations'));
        $this->commands([DispatchDueCampaigns::class]);

        $this->app->make(NotificationTemplates::class)->register([
            'campaign' => [
                'category' => 'marketing', 'screen' => 'notifications',
                'title_ar' => 'إشعار من Inside', 'title_en' => 'A message from INSIDE',
                'body_ar' => '', 'body_en' => '',
            ],
        ]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('notifications:dispatch-campaigns')->everyMinute()->withoutOverlapping();
        });
    }
}
