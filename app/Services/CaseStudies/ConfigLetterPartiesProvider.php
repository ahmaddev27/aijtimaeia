<?php

namespace App\Services\CaseStudies;

/** Reads the parties from config/letter.php until the settings screen (M5-06) takes over. */
class ConfigLetterPartiesProvider implements LetterPartiesProvider
{
    public function recipientName(): string
    {
        return (string) config('letter.recipient_name');
    }

    public function recipientTitle(): string
    {
        return (string) config('letter.recipient_title');
    }

    public function signatoryName(): string
    {
        return (string) config('letter.signatory_name');
    }
}
