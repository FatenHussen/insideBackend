<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Domain\Exceptions\InvestmentException;
use Modules\Organizations\Application\Services\CapabilityVerification;
use Modules\Organizations\Domain\Exceptions\OrganizationException;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Shared caller resolution, pagination and private file streaming for Investments controllers. */
trait ResolvesInvestmentActors
{
    protected function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);

        return $user;
    }

    /**
     * The organization through which the caller acts as a developer or an
     * investment company. A suspended organization is told so (403
     * ORGANIZATION_SUSPENDED, the code the Organizations module uses) before
     * any capability check; otherwise a missing or inactive capability is 403
     * CAPABILITY_NOT_ACTIVE.
     */
    protected function organizationActingAs(Request $request, string $capability): Organization
    {
        $userId = $this->customer($request)->id;
        $organization = app(CapabilityVerification::class)->activeOrganizationFor($userId, $capability);
        if ($organization instanceof Organization) {
            return $organization;
        }
        if (Organization::query()->where('owner_user_id', $userId)->where('account_status', 'suspended')->exists()) {
            throw OrganizationException::suspended();
        }

        throw InvestmentException::capabilityNotActive($capability);
    }

    protected function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array{current_page: int, per_page: int, total: int, last_page: int}
     */
    protected function pagination(LengthAwarePaginator $page): array
    {
        return ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()];
    }

    /**
     * Streams a private file inline. Given the name it was uploaded under, a
     * client saves it under that name rather than the storage UUID.
     */
    protected function streamFile(string $disk, string $path, string $cacheControl, ?string $originalName = null): StreamedResponse
    {
        abort_unless(Storage::disk($disk)->exists($path), 404);
        $headers = ['Cache-Control' => $cacheControl, 'X-Content-Type-Options' => 'nosniff'];
        if ($originalName !== null) {
            $headers['Content-Disposition'] = $this->contentDisposition($originalName, $path);
        }

        return Storage::disk($disk)->response($path, null, $headers);
    }

    /**
     * The upload name with the extension of what is actually stored (images
     * are re-encoded to JPEG), stripped of control characters and path
     * separators, plus an ASCII fallback for clients that ignore `filename*`.
     * A name with nothing left falls back to the stored file name.
     */
    private function contentDisposition(string $originalName, string $storedPath): string
    {
        $storedName = basename($storedPath);
        $extension = pathinfo($storedName, PATHINFO_EXTENSION);
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', $originalName));
        $dot = mb_strrpos($name, '.');
        $base = trim($dot === false ? $name : mb_substr($name, 0, $dot));
        if ($base === '') {
            return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $storedName);
        }

        $filename = $extension === '' ? $base : $base.'.'.$extension;
        $asciiBase = trim((string) preg_replace('/[^\x20-\x7E]|["%\/\\\\]/', '', Str::ascii($base)));
        $fallback = $asciiBase === '' ? $storedName : ($extension === '' ? $asciiBase : $asciiBase.'.'.$extension);

        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $filename, $fallback);
    }
}
