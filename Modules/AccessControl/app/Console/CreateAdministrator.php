<?php

namespace Modules\AccessControl\Console;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Modules\AccessControl\Application\Services\SecurityAdministration;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

final class CreateAdministrator extends Command
{
    protected $signature = 'inside:staff:create-admin';

    protected $description = 'Interactively bootstrap the first active administrator; MFA enrollment is required.';

    public function handle(SecurityAdministration $security, AuditRecorder $audit): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Run this command interactively. Credentials cannot be supplied through arguments or environment variables.');

            return self::FAILURE;
        }

        $username = strtolower(trim((string) $this->ask('Username')));
        $fullName = trim((string) $this->ask('Full name'));
        $emailInput = trim((string) $this->ask('Email (optional)'));
        $password = $this->secret('Password (12+ characters, mixed case, a number and a symbol)');
        $confirmation = $this->secret('Confirm password');
        $data = [
            'username' => $username, 'full_name' => $fullName,
            'email' => $emailInput === '' ? null : strtolower($emailInput),
            'password' => $password, 'password_confirmation' => $confirmation,
        ];
        $validator = Validator::make($data, [
            'username' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[a-z0-9_.-]+$/', 'unique:staff_users,username'],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email:rfc', 'max:254', 'unique:staff_users,email'],
            'password' => ['required', 'string', 'max:128', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        return $security->run(function () use ($data, $audit): int {
            (new AccessControlDatabaseSeeder)->run();

            if (StaffUser::query()->where('status', 'active')->role('admin', 'staff')->exists()) {
                $this->error('An active administrator already exists. Create subsequent staff through the authorized Admin API.');

                return self::FAILURE;
            }

            $staff = new StaffUser;
            $staff->forceFill([
                'username' => $data['username'], 'full_name' => $data['full_name'], 'email' => $data['email'],
                'password' => Hash::make((string) $data['password']), 'status' => 'active', 'auth_version' => 1,
            ])->save();
            $staff->assignRole('admin');
            $audit->record('staff.bootstrap_created', null, StaffUser::class, (string) $staff->id,
                ['source' => 'interactive_console'], [], ['username' => $staff->username, 'status' => 'active']);
            $this->info('Administrator created. Sign in and enroll MFA before accessing administrative resources.');

            return self::SUCCESS;
        });
    }
}
