<?php

use App\Services\Export\ExcelStreamWriter;
use App\Services\Export\ExportManager;
use App\Services\Pdf\CaseStudyLetterRenderer;
use App\Services\Pdf\ReportPdfRenderer;
use Mpdf\Mpdf;

// Every Excel file goes through ExportManager. A legacy exporter that cannot move yet would be named here with a
// one-line reason; none exists, because the case-study list and pending-list exporters do not exist yet, so a later
// PR must add them as export definitions on the manager.
arch('only the export manager uses the shared Excel writer')
    ->expect(ExcelStreamWriter::class)
    ->toOnlyBeUsedIn(ExportManager::class);

arch('only the report renderer and the letter renderer use mPDF')
    ->expect(Mpdf::class)
    ->toOnlyBeUsedIn([ReportPdfRenderer::class, CaseStudyLetterRenderer::class]);

arch('only the export manager uses the report renderer')
    ->expect(ReportPdfRenderer::class)
    ->toOnlyBeUsedIn(ExportManager::class);

arch('export definitions know nothing about the writers')
    ->expect('App\Services\Export\Definitions')
    ->not->toUse([ExcelStreamWriter::class, ReportPdfRenderer::class, Mpdf::class]);

arch('export definitions implement the definition contract')
    ->expect('App\Services\Export\Definitions')
    ->toImplement('App\Services\Export\ExportDefinition');
