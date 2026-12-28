<?php

namespace App\Services\Word;

use App\Services\Pdf\CorrespondenceData;
use App\Services\Pdf\CorrespondencePhraseBuilder;
use App\Services\Pdf\CorrespondenceRenderer;

/** The correspondence as a Word file: the words, the letterhead and the paper of the PDF, to be edited before printing. */
final class CorrespondenceWordRenderer
{
    public function __construct(
        private readonly CorrespondencePhraseBuilder $phrases,
        private readonly WordDocumentBuilder $documents,
    ) {}

    public function render(CorrespondenceData $data): string
    {
        return $this->documents->build('word.correspondence', [
            'data' => $data,
            'phrases' => $this->phrases,
            ...CorrespondenceRenderer::facts($data),
        ]);
    }
}
