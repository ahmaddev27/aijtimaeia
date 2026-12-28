<?php

namespace App\Services\Word;

use App\Services\Pdf\GovernorateLetterDocument;
use App\Services\Pdf\GovernorateLetterPhraseBuilder;
use App\Support\ArabicDate;

/** The governorate letter as a Word file, with the content of its PDF. */
final class GovernorateLetterWordRenderer
{
    public function __construct(
        private readonly GovernorateLetterPhraseBuilder $phrases,
        private readonly WordDocumentBuilder $documents,
    ) {}

    public function render(GovernorateLetterDocument $document): string
    {
        return $this->documents->build('word.governorate-letter', [
            'document' => $document,
            'request' => $this->phrases->request($document),
            'date' => ArabicDate::date($document->letterDate),
        ]);
    }
}
