<?php

namespace App\Services\Pdf;

use App\Support\ArabicDate;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\View\Factory as ViewFactory;

/**
 * Builds the PDF of a governorate letter. HTML comes from the Blade template, mPDF turns it into bytes in memory:
 * nothing but mPDF's font cache touches the disk. The page, the font and the letterhead are the case-study letter's.
 */
final class GovernorateLetterRenderer
{
    private const FONT_FAMILY = 'letterfont';

    public function __construct(
        private readonly ViewFactory $views,
        private readonly Config $config,
        private readonly LetterPhraseBuilder $phrases,
        private readonly CaseStudyLetterRenderer $letter,
    ) {}

    /** The document HTML before conversion (also what the tests inspect). */
    public function html(GovernorateLetterDocument $document): string
    {
        return $this->views->make('pdf.governorate-letter', [
            'document' => $document,
            'phrases' => $this->phrases,
            'date' => ArabicDate::date($document->letterDate),
            'fontFamily' => self::FONT_FAMILY,
            'fontSize' => (int) $this->config->get('letter.font_size_pt'),
            'letterheadImage' => $this->letter->letterheadImage(),
            'letterheadHeight' => (int) $this->config->get('letter.letterhead_height_mm'),
        ])->render();
    }

    /** The PDF as a binary string; never written to disk. */
    public function render(GovernorateLetterDocument $document): string
    {
        $mpdf = $this->letter->makeMpdf();
        $mpdf->WriteHTML($this->html($document));

        return $mpdf->Output('', 'S');
    }
}
