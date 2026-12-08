<?php

namespace App\Services\Intake;

use App\Services\SettingsService;

/**
 * The letterhead image of the letter settings, as the public pages show it (FR-INT-12): read only, never copied.
 * Whether one is set is a small cached flag, so a page never loads the image itself; only the image route does.
 */
class PublicLetterheadService
{
    private const DATA_URI = '#^data:(image/(?:png|jpeg|webp));base64,([A-Za-z0-9+/=]+)$#D';

    public function __construct(private readonly SettingsService $settings) {}

    public function exists(): bool
    {
        return $this->settings->hasHeaderImage();
    }

    /** @return array{mime: string, bytes: string}|null null when no image is set or the stored value is not an image */
    public function image(): ?array
    {
        $parts = $this->parts();
        $bytes = $parts === null ? false : base64_decode($parts[1], true);

        return $parts === null || $bytes === false ? null : ['mime' => $parts[0], 'bytes' => $bytes];
    }

    /** @return array{0: string, 1: string}|null */
    private function parts(): ?array
    {
        $image = $this->settings->headerImage();

        return $image !== null && preg_match(self::DATA_URI, $image, $matches) === 1 ? [$matches[1], $matches[2]] : null;
    }
}
