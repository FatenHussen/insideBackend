<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Modules\AccessControl\Application\PermissionCatalog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * Creates the administrator and the built-in team accounts from
 * `config('identity.seed_staff')`, which reads only the server's .env.
 *
 * - An entry is skipped unless both its email and password are set.
 * - An existing account with the same email or username is never changed,
 *   so re-running the seed cannot reset a password or revive a suspension.
 * - The administrator is created only while no active administrator exists.
 * - Passwords must meet the staff policy (12+ characters, mixed case, a
 *   number and a symbol); a weak one stops the seed with an explicit error.
 * - MFA enrollment is still required at first sign-in.
 */
class StaffAccountSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array<string, array{email: string|null, password: string|null, username: string|null, full_name: string|null}> $accounts */
        $accounts = (array) config('identity.seed_staff', []);

        foreach ($accounts as $role => $account) {
            if (! in_array($role, PermissionCatalog::builtInRoles(), true)) {
                continue;
            }
            $email = strtolower(trim((string) ($account['email'] ?? '')));
            $password = (string) ($account['password'] ?? '');
            if ($email === '' || $password === '') {
                continue;
            }

            $username = strtolower(trim((string) ($account['username'] ?? '')));
            if ($username === '') {
                $username = $this->usernameFrom($email);
            }
            $fullName = trim((string) ($account['full_name'] ?? '')) ?: Str::headline($role);

            $this->validate($role, $email, $username, $fullName, $password);
            $this->createAccount($role, $email, $username, $fullName, $password);
        }
    }

    private function createAccount(string $role, string $email, string $username, string $fullName, string $password): void
    {
        DB::transaction(function () use ($role, $email, $username, $fullName, $password): void {
            $exists = StaffUser::query()->whereRaw('lower(email) = ?', [$email])
                ->orWhere('username', $username)->lockForUpdate()->exists();
            if ($exists) {
                $this->command?->line("Staff account for [$role] already exists; left unchanged.");

                return;
            }
            if ($role === 'admin' && StaffUser::query()->where('status', 'active')->role('admin', 'staff')->exists()) {
                $this->command?->line('An active administrator already exists; the seeded administrator was not created.');

                return;
            }

            $staff = new StaffUser;
            $staff->forceFill([
                'username' => $username,
                'full_name' => $fullName,
                'email' => $email,
                'password' => Hash::make($password),
                'status' => 'active',
                'auth_version' => 1,
            ])->save();
            $staff->assignRole($role);

            app(AuditRecorder::class)->record('staff.seeded', null, StaffUser::class, (string) $staff->id,
                ['source' => 'seeder', 'role' => $role], [], ['username' => $staff->username, 'status' => 'active']);
            $this->command?->info("Created [$role] staff account $email (MFA enrollment required at first sign-in).");
        });
    }

    private function validate(string $role, string $email, string $username, string $fullName, string $password): void
    {
        $validator = Validator::make(
            ['email' => $email, 'username' => $username, 'full_name' => $fullName, 'password' => $password],
            [
                'email' => ['required', 'email:rfc', 'max:254'],
                'username' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[a-z0-9_.-]+$/'],
                'full_name' => ['required', 'string', 'max:150'],
                'password' => ['required', 'string', 'max:128', Password::min(12)->mixedCase()->numbers()->symbols()],
            ],
        );

        if ($validator->fails()) {
            throw new \InvalidArgumentException("Seeded staff account [$role] is invalid: ".implode(' ', $validator->errors()->all()));
        }
    }

    /** A username from the email's local part, limited to the allowed characters. */
    private function usernameFrom(string $email): string
    {
        $local = (string) preg_replace('/[^a-z0-9_.-]+/', '', Str::before($email, '@'));

        return strlen($local) >= 3 ? $local : $local.'_staff';
    }
}
