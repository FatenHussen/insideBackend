<?php

namespace Modules\Settings\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\SupportContact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Settings\Infrastructure\Persistence\Models\SupportContactSettings;

/**
 * The support channels the app shows under «المساعدة والدعم» (Figma 1:7327),
 * edited from the dashboard. `stored` is what the team saved; `effective` is
 * what the app receives, with configuration filling the empty fields.
 */
final class SupportContactSettingsController extends Controller
{
    public function __construct(private AuditRecorder $audit) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success($request, $this->payload());
    }

    public function update(Request $request): JsonResponse
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);
        $data = $request->validate([
            'phone' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^\+?[0-9 ()-]{6,40}$/'],
            'whatsapp' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^\+?[0-9 ()-]{6,40}$/'],
            'email' => ['sometimes', 'nullable', 'email', 'max:160'],
            'hours_ar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'hours_en' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        $data = array_map(fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? trim($value) : null, $data);

        $settings = SupportContactSettings::query()->find(SupportContactSettings::SINGLETON_ID)
            ?? (new SupportContactSettings)->forceFill(['id' => SupportContactSettings::SINGLETON_ID]);
        $before = $settings->exists ? $settings->only(SupportContactSettings::FIELDS) : [];
        $settings->forceFill($data + ['updated_by' => $staff->id])->save();
        $this->audit->record('settings.support_contact_updated', $staff, 'support_contact_settings', $settings->id, ['fields' => array_keys($data)], $before, $settings->only(SupportContactSettings::FIELDS));

        return ApiResponse::success($request, $this->payload());
    }

    /** @return array{stored: array<string, string|null>, effective: array<string, string|null>, updated_at: string|null} */
    private function payload(): array
    {
        $settings = SupportContactSettings::query()->find(SupportContactSettings::SINGLETON_ID);

        return [
            'stored' => array_combine(SupportContactSettings::FIELDS, array_map(fn (string $field): ?string => $settings?->getAttribute($field), SupportContactSettings::FIELDS)),
            'effective' => SupportContact::toArray(),
            'updated_at' => $settings?->updated_at?->toISOString(),
        ];
    }
}
