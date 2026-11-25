<?php

namespace App\Services\CaseStudies;

/** Who the letter is addressed to and who signs it; a study freezes these when it is created (FR-LTR-09). */
interface LetterPartiesProvider
{
    public function recipientName(): string;

    public function recipientTitle(): string;

    public function signatoryName(): string;
}
