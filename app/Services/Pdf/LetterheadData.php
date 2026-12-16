<?php

namespace App\Services\Pdf;

use Illuminate\Support\Str;

/**
 * The top of every letter: the uploaded picture at its own proportions, or the empty space kept for pre-printed
 * paper. The configured height is the most a picture may take, so a tall logo is never stretched over the page.
 */
final readonly class LetterheadData
{
    private function __construct(
        public ?string $image,
        public ?float $widthMm,
        public float $heightMm,
    ) {}

    public static function blank(int $heightMm): self
    {
        return new self(null, null, $heightMm);
    }

    /** The largest size that fits the text width and the height, with the picture's own ratio. */
    public static function picture(string $dataUri, int $textWidthMm, int $maxHeightMm): self
    {
        $size = @getimagesizefromstring(base64_decode(Str::after($dataUri, ',')));

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return self::blank($maxHeightMm);
        }

        $scale = min($textWidthMm / $size[0], $maxHeightMm / $size[1]);

        return new self($dataUri, round($size[0] * $scale, 2), round($size[1] * $scale, 2));
    }
}
