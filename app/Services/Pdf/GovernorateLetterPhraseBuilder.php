<?php

namespace App\Services\Pdf;

use Illuminate\Support\HtmlString;

/** The sentences of the governorate letter that its PDF and its Word file share. */
final class GovernorateLetterPhraseBuilder
{
    public function __construct(private readonly LetterPhraseBuilder $phrases) {}

    /** What the letter asks for, under its subject; the amount is the one of the total line. */
    public function request(GovernorateLetterDocument $document): HtmlString
    {
        $total = $document->totalLine();
        $count = '<strong>'.$this->phrases->ltr((string) count($document->rows)).'</strong>';

        return new HtmlString($total === null
            ? __('governorate_letters.pdf.request_without_amount', ['count' => $count])
            : __('governorate_letters.pdf.request', ['total' => '<strong>'.e($total).'</strong>', 'count' => $count]));
    }
}
