<?php

namespace App\Services\CaseStudies;

use App\Services\SettingsService;

/**
 * Recipient and signatory of a new letter, read from the admin settings.
 *
 * The create flow copies these into the study when it is saved, so changing a setting never touches an old letter.
 */
class SettingsLetterPartiesProvider implements LetterPartiesProvider
{
    public function __construct(private readonly SettingsService $settings) {}

    public function recipientName(): string
    {
        return $this->settings->letter()->recipientName;
    }

    public function recipientTitle(): string
    {
        return $this->settings->letter()->recipientTitle;
    }

    public function signatoryName(): string
    {
        return $this->settings->letter()->signatoryName;
    }
}
