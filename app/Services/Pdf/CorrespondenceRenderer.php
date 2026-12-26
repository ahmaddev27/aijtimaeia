<?php

namespace App\Services\Pdf;

use App\Enums\CorrespondenceKind;
use App\Support\ArabicDate;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\View\Factory as ViewFactory;

/**
 * Builds the correspondence PDF. The page, the letterhead and the font come from the case-study letter renderer, so
 * both letters share the settings; the HTML comes from the Blade template and mPDF turns it into bytes in memory.
 */
final class CorrespondenceRenderer
{
    private const FONT_FAMILY = 'letterfont';

    public function __construct(
        private readonly ViewFactory $views,
        private readonly Config $config,
        private readonly CorrespondencePhraseBuilder $phrases,
        private readonly LetterPhraseBuilder $letterPhrases,
        private readonly CaseStudyLetterRenderer $letters,
    ) {}

    /** The letter HTML before conversion (also what the tests inspect). */
    public function html(CorrespondenceData $data): string
    {
        return $this->views->make('pdf.correspondence', [
            'data' => $data,
            'phrases' => $this->phrases,
            'ltr' => $this->letterPhrases,
            'date' => ArabicDate::date($data->issuedAt),
            'day' => ArabicDate::dayName($data->issuedAt),
            'isGroup' => $data->kind === CorrespondenceKind::Group,
            'person' => $data->lines[0] ?? null,
            'reason' => trim((string) $data->reason),
            'fontFamily' => self::FONT_FAMILY,
            'fontSize' => (int) $this->config->get('letter.font_size_pt'),
            'letterhead' => $this->letters->letterhead(),
        ])->render();
    }

    /** The PDF as a binary string; never written to disk. */
    public function render(CorrespondenceData $data): string
    {
        $mpdf = $this->letters->makeMpdf();
        $mpdf->WriteHTML($this->html($data));

        return $mpdf->Output('', 'S');
    }
}
