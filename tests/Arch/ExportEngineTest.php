<?php

use App\Services\Export\ExcelStreamWriter;
use App\Services\Export\ExportManager;
use App\Services\Pdf\CaseStudyLetterRenderer;
use App\Services\Pdf\MpdfFactory;
use App\Services\Pdf\ReportPdfRenderer;
use App\Services\Pdf\StyleKeepingMpdf;
use Mpdf\Mpdf;

// Every Excel file goes through ExportManager. A legacy exporter that cannot move yet would be named here with a
// one-line reason; none exists. A new export, such as the pending list, is an export definition run by the manager.
arch('only the export manager uses the shared Excel writer')
    ->expect(ExcelStreamWriter::class)
    ->toOnlyBeUsedIn(ExportManager::class);

arch('only the two renderers and the offline factory use mPDF')
    ->expect(Mpdf::class)
    ->toOnlyBeUsedIn([MpdfFactory::class, StyleKeepingMpdf::class, ReportPdfRenderer::class, CaseStudyLetterRenderer::class]);

arch('only the export manager uses the report renderer')
    ->expect(ReportPdfRenderer::class)
    ->toOnlyBeUsedIn(ExportManager::class);

arch('export definitions know nothing about the writers')
    ->expect('App\Services\Export\Definitions')
    ->not->toUse([ExcelStreamWriter::class, ReportPdfRenderer::class, Mpdf::class]);

arch('export definitions implement the definition contract')
    ->expect('App\Services\Export\Definitions')
    ->toImplement('App\Services\Export\ExportDefinition');
