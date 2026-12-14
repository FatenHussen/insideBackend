<?php

namespace Modules\Listings\Application\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Listings\Domain\Exceptions\ListingException;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;

/**
 * Stores listing images.
 *
 * The original goes to the private `local` disk and is kept for the team
 * (FR-LST-02 AC-1). The publicly served variant is re-encoded from decoded
 * pixels, which also drops embedded metadata such as GPS EXIF, and for owner
 * listings carries the INSIDE watermark. Office listings are shown under the
 * office's own name (FR-LST-03 AC-3) and are not watermarked.
 */
final class ListingImageStore
{
    public const ORIGINAL_DISK = 'local';

    public const DISPLAY_DISK = 'public';

    /** Longest edge of the served variant. */
    private const MAX_EDGE = 2048;

    public function store(Listing $listing, ListingRevision $revision, UploadedFile $file, int $displayOrder): ListingImage
    {
        $bytes = (string) file_get_contents((string) $file->getRealPath());
        $source = @imagecreatefromstring($bytes);
        if (! $source instanceof GdImage) {
            throw ListingException::invalidImage();
        }

        $id = (string) Str::uuid();
        $extension = strtolower($file->guessExtension() ?? 'jpg');
        $directory = 'listings/'.$listing->id;
        $originalPath = $directory.'/originals/'.$id.'.'.$extension;
        $displayPath = $directory.'/display/'.$id.'.jpg';

        Storage::disk(self::ORIGINAL_DISK)->put($originalPath, $bytes);

        $display = $this->resize($source);
        if ($listing->publisher_type === Listing::PUBLISHER_OWNER) {
            $this->watermark($display);
        }
        ob_start();
        imagejpeg($display, null, 85);
        Storage::disk(self::DISPLAY_DISK)->put($displayPath, (string) ob_get_clean());

        $image = new ListingImage;
        $image->forceFill([
            'id' => $id,
            'listing_id' => $listing->id,
            'revision_id' => $revision->id,
            'path' => $originalPath,
            'disk' => self::ORIGINAL_DISK,
            'display_path' => $displayPath,
            'display_disk' => self::DISPLAY_DISK,
            'display_order' => $displayOrder,
            'byte_size' => strlen($bytes),
            'mime_type' => (string) $file->getMimeType(),
            'content_hash' => hash('sha256', $bytes),
        ])->save();

        return $image;
    }

    /** Copies image rows into a new draft revision; files are shared, not duplicated. */
    public function copyToRevision(ListingRevision $from, ListingRevision $to): void
    {
        foreach ($from->images()->get() as $image) {
            $copy = $image->replicate(['id']);
            $copy->forceFill(['id' => (string) Str::uuid(), 'revision_id' => $to->id])->save();
        }
    }

    /** Removes an image row, deleting files only when no other revision still uses them. */
    public function remove(ListingImage $image): void
    {
        $image->delete();

        if (! ListingImage::query()->where('path', $image->path)->exists()) {
            Storage::disk($image->disk)->delete($image->path);
            if ($image->display_path !== null) {
                Storage::disk((string) ($image->display_disk ?? $image->disk))->delete($image->display_path);
            }
        }
    }

    private function resize(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_EDGE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $canvas;
    }

    /**
     * Draws a semi-transparent INSIDE mark in the lower-right corner. The
     * built-in GD font keeps this free of external font files; the text is
     * rendered small and scaled up so it stays legible on large photos.
     */
    private function watermark(GdImage $image): void
    {
        $text = 'INSIDE';
        $font = 5;
        $textWidth = imagefontwidth($font) * strlen($text);
        $textHeight = imagefontheight($font);

        $stamp = imagecreatetruecolor($textWidth + 8, $textHeight + 4);
        imagealphablending($stamp, false);
        imagesavealpha($stamp, true);
        imagefill($stamp, 0, 0, (int) imagecolorallocatealpha($stamp, 0, 0, 0, 127));
        imagestring($stamp, $font, 4, 2, $text, (int) imagecolorallocatealpha($stamp, 255, 255, 255, 40));

        $width = imagesx($image);
        $height = imagesy($image);
        $targetWidth = max(40, (int) round($width * 0.28));
        $targetHeight = (int) round($targetWidth * imagesy($stamp) / imagesx($stamp));
        $margin = (int) round($width * 0.03);

        imagealphablending($image, true);
        imagecopyresampled(
            $image, $stamp,
            max(0, $width - $targetWidth - $margin), max(0, $height - $targetHeight - $margin),
            0, 0, $targetWidth, $targetHeight, imagesx($stamp), imagesy($stamp),
        );
    }
}
