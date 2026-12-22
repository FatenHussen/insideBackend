<?php

namespace Modules\Identity\Application\Services;

use Illuminate\Validation\ValidationException;

/**
 * Demo customer accounts for the app team and store review
 * (`config('identity.demo_accounts')`, off by default).
 *
 * While enabled with a six-digit code, each configured phone logs in with
 * that fixed code and receives no SMS. Any other phone is unaffected.
 */
final class DemoAccounts
{
    /** @var list<string> */
    public const ROLES = ['seeker', 'owner', 'office', 'developer', 'investment_company'];

    public function __construct(private PhoneNormalizer $normalizer) {}

    /** Enabled in config and holding a usable code. */
    public function enabled(): bool
    {
        return (bool) config('identity.demo_accounts.enabled') && $this->code() !== null;
    }

    /** The shared six-digit login code, or null when unset or malformed. */
    public function code(): ?string
    {
        $code = config('identity.demo_accounts.code');

        return is_string($code) && preg_match('/^\d{6}$/', $code) === 1 ? $code : null;
    }

    /**
     * The configured demo phones in E.164, by role. Empty and invalid entries
     * are left out; {@see invalidPhones()} lists the invalid ones.
     *
     * @return array<string, string>
     */
    public function phones(): array
    {
        $phones = [];
        foreach ($this->configuredPhones() as $role => $phone) {
            $normalized = $this->normalized($phone);
            if ($normalized !== null) {
                $phones[$role] = $normalized;
            }
        }

        return $phones;
    }

    /**
     * Configured phones that are not valid numbers, by role.
     *
     * @return array<string, string>
     */
    public function invalidPhones(): array
    {
        return array_filter($this->configuredPhones(), fn (string $phone): bool => $this->normalized($phone) === null);
    }

    /** The fixed code for a demo phone while demo accounts are enabled; null for every other phone. */
    public function fixedCodeFor(string $phone): ?string
    {
        if (! $this->enabled() || ! in_array($phone, $this->phones(), true)) {
            return null;
        }

        return $this->code();
    }

    /** @return array<string, string> */
    private function configuredPhones(): array
    {
        $phones = [];
        foreach ((array) config('identity.demo_accounts.phones', []) as $role => $phone) {
            if (in_array($role, self::ROLES, true) && is_string($phone) && trim($phone) !== '') {
                $phones[(string) $role] = trim($phone);
            }
        }

        return $phones;
    }

    private function normalized(string $phone): ?string
    {
        try {
            return $this->normalizer->normalize($phone);
        } catch (ValidationException) {
            return null;
        }
    }
}
