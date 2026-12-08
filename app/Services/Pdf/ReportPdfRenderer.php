<?php

namespace App\Services\Pdf;

use App\Services\Export\TableStyle;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use RuntimeException;

/**
 * Builds the PDF of a list or a report (FR-EXP-03): the report title and a table with full cell borders whose heading repeats on every page,
 * optional total rows and «صفحة x من y» in the footer. HTML comes from `pdf.report`, mPDF turns it into bytes in memory;
 * nothing but mPDF's font cache touches the disk. The font is the letter's (see CaseStudyLetterRenderer::fontPath()).
 */
final class ReportPdfRenderer
{
    private const FONT_FAMILY = 'reportfont';

    public function __construct(
        private readonly ViewFactory $views,
        private readonly Config $config,
        private readonly CaseStudyLetterRenderer $letter,
        private readonly MpdfFactory $mpdfFactory,
    ) {}

    /**
     * The report HTML before conversion (also what the tests inspect).
     *
     * @param  list<string>  $columns
     * @param  iterable<list<scalar|null>>  $rows
     * @param  list<list<scalar|null>>  $totalRows
     */
    public function html(string $title, array $columns, iterable $rows, array $totalRows = [], ?TableStyle $style = null, ?string $dateLine = null): string
    {
        return $this->views->make('pdf.report', [
            'title' => $title,
            'style' => $style,
            'dateLine' => $dateLine,
            'columns' => $columns,
            'rows' => $rows,
            'totalRows' => $totalRows,
            'fontFamily' => self::FONT_FAMILY,
            'fontSize' => (int) $this->config->get('export.pdf.font_size_pt'),
        ])->render();
    }

    /**
     * The PDF as a binary string; never written to disk.
     *
     * @param  list<string>  $columns
     * @param  iterable<list<scalar|null>>  $rows
     * @param  list<list<scalar|null>>  $totalRows
     */
    public function render(string $title, array $columns, iterable $rows, array $totalRows = [], ?TableStyle $style = null, ?string $dateLine = null): string
    {
        $mpdf = $this->makeMpdf($this->isLandscape(count($columns)));
        $mpdf->SetHTMLFooter($this->footer());
        $mpdf->WriteHTML($this->html($title, $columns, $rows, $totalRows, $style, $dateLine));

        return $mpdf->Output('', 'S');
    }

    public function isLandscape(int $columnCount): bool
    {
        return $columnCount > (int) $this->config->get('export.pdf.landscape_from_columns');
    }

    private function footer(): string
    {
        return '<div style="text-align: center; font-size: 9pt;">'.__('export.page').' {PAGENO} '.__('export.of').' {nbpg}</div>';
    }

    private function makeMpdf(bool $landscape): Mpdf
    {
        $font = $this->letter->fontPath();
        $fontDefaults = (new FontVariables)->getDefaults();
        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];

        return $this->mpdfFactory->make([
            'mode' => 'utf-8',
            'format' => $landscape ? 'A4-L' : 'A4',
            'directionality' => 'rtl',
            'autoScriptToLang' => true,
            'autoLangToFont' => false,
            'autoArabic' => true,
            'useOTL' => 0xFF,
            'simpleTables' => true,
            'packTableData' => true,
            'shrink_tables_to_fit' => 0,
            'tempDir' => $this->tempDir(),
            'fontDir' => [...$fontDirs, dirname($font)],
            'fontdata' => $fontDefaults['fontdata'] + [
                self::FONT_FAMILY => ['R' => basename($font), 'B' => basename($font), 'useOTL' => 0xFF],
            ],
            'default_font' => self::FONT_FAMILY,
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 12, 'margin_bottom' => 14,
        ]);
    }

    /** mPDF's font cache lives in the system temp folder, never under storage/. */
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
