<?php

namespace Modules\Investments\Application\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Investments\Domain\Exceptions\InvestmentException;

/**
 * Stores project and opportunity files on the private `local` disk; they are
 * served only through controllers that check who may see them. Images are
 * re-encoded from decoded pixels, which drops embedded metadata such as GPS
 * EXIF; PDFs are kept as uploaded.
 */
final class InvestmentMediaStore
{
    public const DISK = 'local';

    /** Longest edge of a stored image. */
    private const MAX_EDGE = 2560;

    /**
     * @return array{disk: string, path: string, original_name: string, mime_type: string, size_bytes: int, sha256: string}
     */
    public function store(UploadedFile $file, string $directory): array
    {
        $bytes = (string) file_get_contents((string) $file->getRealPath());
        $mime = (string) $file->getMimeType();

        if ($mime !== 'application/pdf') {
            $bytes = $this->reencode($bytes);
            $mime = 'image/jpeg';
        }

        $extension = $mime === 'application/pdf' ? 'pdf' : 'jpg';
        $path = trim($directory, '/').'/'.Str::uuid().'.'.$extension;
        Storage::disk(self::DISK)->put($path, $bytes);

        return [
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $mime,
            'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
        ];
    }

    public function delete(string $disk, string $path): void
    {
        Storage::disk($disk)->delete($path);
    }

    private function reencode(string $bytes): string
    {
        $source = @imagecreatefromstring($bytes);
        if (! $source instanceof GdImage) {
            throw InvestmentException::invalidMedia();
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_EDGE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 85);

        return (string) ob_get_clean();
    }
}
