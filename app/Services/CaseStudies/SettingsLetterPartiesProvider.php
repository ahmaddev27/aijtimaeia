<?php

namespace App\Services\CaseStudies;

use App\Services\SettingsService;

/**
 * Recipient and signatory of a new letter, read from the admin settings.
 *
 * The create flow copies these into the study when it is saved, so changing a setting never touches an old letter.
 * It is not bound yet: run A's LetterPartiesProvider interface is not on main, and A binds this class when it merges.
 */
class SettingsLetterPartiesProvider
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
