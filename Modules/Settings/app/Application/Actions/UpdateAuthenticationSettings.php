<?php

namespace Modules\Settings\Application\Actions;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Settings\Application\Services\AuthenticationSettingsService;
use Modules\Settings\Domain\Rules\AuthenticationSettingSchema;
use Modules\Settings\Infrastructure\Persistence\Models\AuthenticationConfiguration;

final class UpdateAuthenticationSettings
{
    public function __construct(
        private readonly AuthenticationSettingsService $settings,
        private readonly AuditRecorder $audit,
    ) {}

    /** @param array<string, mixed> $input
     * @return array<string, int|array<int, string>>
     */
    public function execute(array $input, Authenticatable $actor): array
    {
        $unknown = array_diff(array_keys($input), array_keys(AuthenticationSettingSchema::DEFAULTS));

        if ($unknown !== []) {
            throw ValidationException::withMessages(['settings' => ['Unsupported authentication setting.']]);
        }

        $validated = Validator::make($input, AuthenticationSettingSchema::rules())->validate();

        DB::transaction(function () use ($validated, $actor): void {
            $configuration = AuthenticationConfiguration::query()->lockForUpdate()->findOrFail(AuthenticationConfiguration::SINGLETON_ID);
            $before = $configuration->only(array_keys(AuthenticationSettingSchema::DEFAULTS));
            $after = array_replace($before, $validated);

            if ($after['otp_daily_limit'] < $after['otp_hourly_limit']) {
                throw ValidationException::withMessages(['otp_daily_limit' => ['Daily limit must be at least the hourly limit.']]);
            }

            if ($before === $after) {
                return;
            }

            $configuration->fill($validated);
            $configuration->setAttribute('updated_by', $actor->getAuthIdentifier());
            $configuration->save();

            $this->audit->record(
                'settings.authentication.updated',
                $actor,
                'authentication_configuration',
                AuthenticationConfiguration::SINGLETON_ID,
                ['changed_fields' => array_keys($validated)],
                $before,
                $after,
            );

            DB::afterCommit(fn () => $this->settings->invalidate());
        });

        $this->settings->invalidate();

        return $this->settings->all();
    }
}
