<?php

namespace App\Services\Settings;

/**
 * Judges a letterhead image by its real bytes (PNG or JPEG, at most 1 MB, sane dimensions), never by the
 * extension or the MIME type the browser sent. SVG and everything else is refused.
 */
class HeaderImageValidator
{
    public const MAX_BYTES = 1_048_576;

    private const MAX_SIDE = 6000;

    private const MAX_PIXELS = 8_000_000;

    private const TYPES = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg'];

    /** The Arabic reason the bytes are refused, or null when they are an acceptable image. */
    public function problem(string $bytes): ?string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return __('letter_settings.image.too_large');
        }

        return match (true) {
            $this->mime($bytes) === null => __('letter_settings.image.not_an_image'),
            ! $this->withinPixelBudget($bytes) => __('letter_settings.image.too_many_pixels'),
            default => null,
        };
    }

    /** The MIME type of a valid PNG or JPEG, null for anything else. */
    public function mime(string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);

        if ($info === false || ! isset(self::TYPES[$info[2]])) {
            return null;
        }

        $withinBounds = $info[0] > 0 && $info[1] > 0 && $info[0] <= self::MAX_SIDE && $info[1] <= self::MAX_SIDE;

        return $withinBounds ? self::TYPES[$info[2]] : null;
    }

    /** A small file can decode into a huge bitmap, so the pixel count is capped as well as each side. */
    private function withinPixelBudget(string $bytes): bool
    {
        $info = @getimagesizefromstring($bytes);

        return $info !== false && $info[0] * $info[1] <= self::MAX_PIXELS;
    }

    public function toDataUri(string $bytes): string
    {
        return 'data:'.$this->mime($bytes).';base64,'.base64_encode($bytes);
    }
}
