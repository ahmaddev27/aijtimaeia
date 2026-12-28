<?php

namespace App\Services\Word;

use App\Services\Pdf\CaseStudyLetterRenderer;
use App\Services\Pdf\LetterheadData;
use App\Services\Pdf\LetterPhraseBuilder;
use App\Services\SettingsService;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\View\Factory as ViewFactory;

/** What every Word letter shares: the paper, the margins, the letterhead and the styles of the PDF letters. */
final class WordDocumentBuilder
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
        private readonly LetterPhraseBuilder $letterPhrases,
        private readonly CaseStudyLetterRenderer $letters,
        private readonly WordTextBuilder $text,
        private readonly WordPackageBuilder $package,
    ) {}

    /** @param  array<string, mixed>  $data  what the letter's own template reads */
    public function build(string $view, array $data): string
    {
        $letterhead = $this->letters->letterhead();
        $document = $this->views->make($view, [...$data, ...$this->page($letterhead)])->render();

        return $this->package->build($document, $this->styles(), $this->picture($letterhead));
    }

    /** @return array<string, mixed> */
    private function page(LetterheadData $letterhead): array
    {
        [$width, $height] = self::PAPER[$this->settings->letter()->paperSize === 'A5' ? 'A5' : 'A4'];

        return [
            'ltr' => $this->letterPhrases,
            'word' => $this->text,
            'pageWidth' => $width,
            'pageHeight' => $height,
            'sideMargin' => self::SIDE_MARGIN,
            'textWidth' => $width - 2 * self::SIDE_MARGIN,
            'letterhead' => $letterhead,
            'letterheadTwips' => (int) round($letterhead->heightMm * self::TWIPS_PER_MM),
            'pictureWidth' => (int) round((float) $letterhead->widthMm * self::EMU_PER_MM),
            'pictureHeight' => (int) round($letterhead->heightMm * self::EMU_PER_MM),
        ];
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
