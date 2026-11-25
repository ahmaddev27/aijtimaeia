<?php

namespace App\Services\Settings;

use App\Services\SettingsService;

/** The letter settings as the letter and the settings screen read them (header image excluded: it has its own cache key). */
final readonly class LetterSettings
{
    public function __construct(
        public string $recipientName,
        public string $recipientTitle,
        public string $signatoryName,
        public string $headerMode,
        public string $paperSize,
    ) {}

    /** @param  array<string, mixed>  $values */
    public static function fromValues(array $values): self
    {
        return new self(
            (string) $values[SettingsService::RECIPIENT_NAME],
            (string) $values[SettingsService::RECIPIENT_TITLE],
            (string) $values[SettingsService::SIGNATORY_NAME],
            (string) $values[SettingsService::HEADER_MODE],
            (string) $values[SettingsService::PAPER_SIZE],
        );
    }
}
