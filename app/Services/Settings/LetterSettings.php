<?php

namespace App\Services\Settings;

use App\Services\SettingsService;

/**
 * The letter settings as the letters and the settings screen read them (header image excluded: it has its own cache key).
 * The recipient belongs to the correspondence (#247); the case-study letter does not print it.
 */
final readonly class LetterSettings
{
    public function __construct(
        public string $signatoryName,
        public string $headerMode,
        public string $paperSize,
        public string $recipientName,
        public string $recipientTitle,
    ) {}

    /** Empty, or still the config default: the recipient was never chosen, so no correspondence can be made. */
    public function recipientIsSet(): bool
    {
        $name = trim($this->recipientName);

        return $name !== '' && $name !== (string) config('letter.recipient_name');
    }

    /** @param  array<string, mixed>  $values */
    public static function fromValues(array $values): self
    {
        return new self(
            (string) $values[SettingsService::SIGNATORY_NAME],
            (string) $values[SettingsService::HEADER_MODE],
            (string) $values[SettingsService::PAPER_SIZE],
            (string) $values[SettingsService::RECIPIENT_NAME],
            (string) $values[SettingsService::RECIPIENT_TITLE],
        );
    }
}
