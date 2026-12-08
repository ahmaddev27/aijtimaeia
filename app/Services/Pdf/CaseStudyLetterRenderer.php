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
            'letterheadImage' => $this->letterheadImage(),
            'letterheadHeight' => (int) $this->config->get('letter.letterhead_height_mm'),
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

    /** The letterhead picture when the header mode is image; the batch document shares it. */
    public function letterheadImage(): ?string
    {
        if ($this->settings->letter()->headerMode === 'image') {
            return $this->settings->headerImage();
        }

        return null;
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
            'format' => $this->settings->letter()->paperSize === 'A5' ? 'A5' : 'A4',
            'directionality' => 'rtl',
            'autoScriptToLang' => true,
            'autoLangToFont' => false,
            'autoArabic' => true,
            'useOTL' => 0xFF,
            'tempDir' => $tempDir,
            'fontDir' => [...$fontDirs, dirname($font)],
            'fontdata' => $fontDefaults['fontdata'] + [
                self::FONT_FAMILY => ['R' => basename($font), 'B' => basename($font), 'useOTL' => 0xFF],
            ],
            'default_font' => self::FONT_FAMILY,
            'margin_left' => 20, 'margin_right' => 20, 'margin_top' => 15, 'margin_bottom' => 15,
        ]);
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
