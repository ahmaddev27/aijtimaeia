<?php

namespace App\Services\Pdf;

use App\Services\SettingsService;
use App\Support\ArabicDate;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use RuntimeException;

/**
 * Builds the case-study letter. HTML comes from the Blade template, mPDF turns
 * it into PDF bytes in memory: nothing but mPDF's font cache touches the disk.
 */
final class CaseStudyLetterRenderer
{
    private const FONT_FAMILY = 'letterfont';

    private const PAPER_WIDTH_MM = ['A4' => 210, 'A5' => 148];

    private const SIDE_MARGIN_MM = 20;

    public function __construct(
        private readonly ViewFactory $views,
        private readonly Config $config,
        private readonly LetterPhraseBuilder $phrases,
        private readonly SettingsService $settings,
        private readonly MpdfFactory $mpdfFactory,
    ) {}

    /** The letter HTML before conversion (also what the tests inspect). */
    public function html(LetterData $data): string
    {
        return $this->views->make('pdf.case-study-letter', [
            'data' => $data,
            'phrases' => $this->phrases,
            'date' => ArabicDate::date($data->issuedAt),
            'fontFamily' => self::FONT_FAMILY,
            'fontSize' => (int) $this->config->get('letter.font_size_pt'),
            'letterhead' => $this->letterhead(),
        ])->render();
    }

    /** The PDF as a binary string; never written to disk. */
    public function render(LetterData $data): string
    {
        $mpdf = $this->makeMpdf();
        $mpdf->WriteHTML($this->html($data));

        return $mpdf->Output('', 'S');
    }

    /** Path of the TTF to embed: the configured override when it exists, else the bundled one. */
    public function fontPath(): string
    {
        $override = (string) $this->config->get('letter.font_path');

        return $override !== '' && is_file($override)
            ? $override
            : (string) $this->config->get('letter.bundled_font_path');
    }

    /** The top of the page, the same in every letter: the picture in image mode, else the space for pre-printed paper. */
    public function letterhead(): LetterheadData
    {
        $height = (int) $this->config->get('letter.letterhead_height_mm');
        $image = $this->settings->letter()->headerMode === 'image' ? $this->settings->headerImage() : null;

        return $image === null
            ? LetterheadData::blank($height)
            : LetterheadData::picture($image, self::PAPER_WIDTH_MM[$this->paper()] - 2 * self::SIDE_MARGIN_MM, $height);
    }

    /** An mPDF set up for the A4/A5 letter page (RTL, Arabic shaping, the letter font); the batch document shares it. */
    public function makeMpdf(): Mpdf
    {
        $tempDir = $this->tempDir();
        $font = $this->fontPath();
        $fontDefaults = (new FontVariables)->getDefaults();
        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];

        return $this->mpdfFactory->make([
            'mode' => 'utf-8',
            'format' => $this->paper(),
            'directionality' => 'rtl',
            'autoScriptToLang' => true,
            'autoLangToFont' => false,
            'autoArabic' => true,
            'useOTL' => 0xFF,
            'tempDir' => $tempDir,
            'fontDir' => [...$fontDirs, dirname($font)],
            'fontdata' => $fontDefaults['fontdata'] + [
                // The font has no bold file. Left out, mPDF thickens the regular one; named here as its own bold, bold text prints as plain text.
                self::FONT_FAMILY => ['R' => basename($font), 'useOTL' => 0xFF],
            ],
            'default_font' => self::FONT_FAMILY,
            'margin_left' => self::SIDE_MARGIN_MM, 'margin_right' => self::SIDE_MARGIN_MM, 'margin_top' => 15, 'margin_bottom' => 15,
        ]);
    }

    /** @return 'A4'|'A5' */
    private function paper(): string
    {
        return $this->settings->letter()->paperSize === 'A5' ? 'A5' : 'A4';
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'aijtimaeia-mpdf';
        // Two first requests can both see the folder missing; the loser of the mkdir race must not fail with a 500.
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('Cannot create the PDF font cache folder.');
        }

        return $dir;
    }
}
