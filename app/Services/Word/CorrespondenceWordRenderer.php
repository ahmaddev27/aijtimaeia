<?php

namespace App\Services\Word;

use App\Services\Pdf\CaseStudyLetterRenderer;
use App\Services\Pdf\CorrespondenceData;
use App\Services\Pdf\CorrespondencePhraseBuilder;
use App\Services\Pdf\CorrespondenceRenderer;
use App\Services\Pdf\LetterheadData;
use App\Services\Pdf\LetterPhraseBuilder;
use App\Services\SettingsService;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\View\Factory as ViewFactory;

/** The correspondence as a Word file: the words, the letterhead and the paper of the PDF, to be edited before printing. */
final class CorrespondenceWordRenderer
{
    /** Twips; the margins are the PDF's (20 mm at the sides, 15 mm above and below). */
    private const PAPER = ['A4' => [11906, 16838], 'A5' => [8391, 11906]];

    private const SIDE_MARGIN = 1134;

    private const TWIPS_PER_MM = 56.7;

    private const EMU_PER_MM = 36000;

    public function __construct(
        private readonly ViewFactory $views,
        private readonly Config $config,
        private readonly SettingsService $settings,
        private readonly CorrespondencePhraseBuilder $phrases,
        private readonly LetterPhraseBuilder $letterPhrases,
        private readonly CaseStudyLetterRenderer $letters,
        private readonly WordTextBuilder $text,
        private readonly WordPackageBuilder $package,
    ) {}

    public function render(CorrespondenceData $data): string
    {
        $letterhead = $this->letters->letterhead();

        return $this->package->build($this->document($data, $letterhead), $this->styles(), $this->picture($letterhead));
    }

    private function document(CorrespondenceData $data, LetterheadData $letterhead): string
    {
        [$width, $height] = self::PAPER[$this->settings->letter()->paperSize === 'A5' ? 'A5' : 'A4'];

        return $this->views->make('word.correspondence', [
            'data' => $data,
            'phrases' => $this->phrases,
            'ltr' => $this->letterPhrases,
            'word' => $this->text,
            ...CorrespondenceRenderer::facts($data),
            'pageWidth' => $width,
            'pageHeight' => $height,
            'sideMargin' => self::SIDE_MARGIN,
            'textWidth' => $width - 2 * self::SIDE_MARGIN,
            'letterhead' => $letterhead,
            'letterheadTwips' => (int) round($letterhead->heightMm * self::TWIPS_PER_MM),
            'pictureWidth' => (int) round((float) $letterhead->widthMm * self::EMU_PER_MM),
            'pictureHeight' => (int) round($letterhead->heightMm * self::EMU_PER_MM),
        ])->render();
    }

    private function styles(): string
    {
        return $this->views->make('word.styles', [
            'font' => (string) $this->config->get('letter.word_font'),
            'fontSize' => (int) $this->config->get('letter.word_font_size_pt'),
        ])->render();
    }

    /** @return array{extension: string, bytes: string}|null */
    private function picture(LetterheadData $letterhead): ?array
    {
        if ($letterhead->image === null || preg_match('#^data:image/(png|jpeg);base64,(.+)$#s', $letterhead->image, $parts) !== 1) {
            return null;
        }

        return ['extension' => $parts[1], 'bytes' => (string) base64_decode($parts[2])];
    }
}
