<?php

namespace Modules\Payments\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * The administration's receiving QR code for each manual transfer method (for
 * Sham Cash, the QR the payer scans in the Sham Cash app). Only the
 * administration sets it, from the dashboard. A manual method is offered only
 * while its QR code is uploaded.
 *
 * Stored as one `payment_settings` row per method; the image lives on the
 * private disk and is served through authenticated routes only.
 */
final class ManualPaymentAccounts
{
    public const DISK = 'local';

    public const DIRECTORY = 'payments/qr';

    /** @return array{qr_path: string|null, qr_mime: string|null, updated_at: string|null} */
    public function for(string $method): array
    {
        $value = DB::table('payment_settings')->where('key', self::key($method))->value('value');
        $stored = is_string($value) ? json_decode($value, true) : null;
        $stored = is_array($stored) ? $stored : [];

        return [
            'qr_path' => is_string($stored['qr_path'] ?? null) ? $stored['qr_path'] : null,
            'qr_mime' => is_string($stored['qr_mime'] ?? null) ? $stored['qr_mime'] : null,
            'updated_at' => is_string($stored['updated_at'] ?? null) ? $stored['updated_at'] : null,
        ];
    }

    public function hasQr(string $method): bool
    {
        $path = $this->for($method)['qr_path'];

        return $path !== null && Storage::disk(self::DISK)->exists($path);
    }

    /**
     * Store a new QR code and drop the previous one once the change is saved.
     *
     * @return array{before: string|null, after: string}
     */
    public function replaceQr(string $method, UploadedFile $image, string $staffId): array
    {
        $path = $image->store(self::DIRECTORY, self::DISK);
        if (! is_string($path)) {
            throw new RuntimeException('The QR code could not be stored.');
        }

        try {
            $previous = DB::transaction(function () use ($method, $image, $path, $staffId): ?string {
                $this->lock($method);
                $previous = $this->for($method)['qr_path'];
                $this->store($method, ['qr_path' => $path, 'qr_mime' => $image->getMimeType(), 'updated_at' => CarbonImmutable::now()->toISOString()], $staffId);

                return $previous;
            });
        } catch (Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);

            throw $exception;
        }

        if ($previous !== null && $previous !== $path) {
            Storage::disk(self::DISK)->delete($previous);
        }

        return ['before' => $previous, 'after' => $path];
    }

    /** Withdraw the QR code, which stops new checkouts by this method. Returns the removed path. */
    public function removeQr(string $method, string $staffId): ?string
    {
        $previous = DB::transaction(function () use ($method, $staffId): ?string {
            $this->lock($method);
            $previous = $this->for($method)['qr_path'];
            $this->store($method, ['qr_path' => null, 'qr_mime' => null, 'updated_at' => CarbonImmutable::now()->toISOString()], $staffId);

            return $previous;
        });

        if ($previous !== null) {
            Storage::disk(self::DISK)->delete($previous);
        }

        return $previous;
    }

    private function lock(string $method): void
    {
        DB::table('payment_settings')->where('key', self::key($method))->lockForUpdate()->first();
    }

    /** @param array{qr_path: string|null, qr_mime: string|null, updated_at: string} $value */
    private function store(string $method, array $value, string $staffId): void
    {
        DB::table('payment_settings')->updateOrInsert(
            ['key' => self::key($method)],
            ['value' => json_encode($value), 'updated_by' => $staffId, 'updated_at' => now(), 'created_at' => now()],
        );
    }

    private static function key(string $method): string
    {
        return 'manual_account.'.$method;
    }
}
