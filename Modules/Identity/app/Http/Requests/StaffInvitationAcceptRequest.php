<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * UC-48 invitation acceptance. Public: the emailed token is the credential.
 * The password follows the same strength rules as every staff password.
 */
class StaffInvitationAcceptRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string|Password>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:128', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }
}
