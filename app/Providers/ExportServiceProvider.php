<?php

namespace App\Providers;

use App\Services\Export\Definitions\AuditLogExport;
use App\Services\Export\Definitions\BudgetReportExport;
use App\Services\Export\Definitions\CaseStudiesExport;
use App\Services\Export\Definitions\CaseStudyContactSheetExport;
use App\Services\Export\Definitions\CaseStudyImportTemplateExport;
use App\Services\Export\Definitions\CaseStudyReportExport;
use App\Services\Export\Definitions\DataCopyExport;
use App\Services\Export\Definitions\DataQualityReportExport;
use App\Services\Export\Definitions\DataReviewsExport;
use App\Services\Export\Definitions\DisbursementReportExport;
use App\Services\Export\Definitions\ExternalCaseBatchExport;
use App\Services\Export\Definitions\ExternalCasesExport;
use App\Services\Export\Definitions\GovernorateCaseImportTemplateExport;
use App\Services\Export\Definitions\IntakeTicketLogExport;
use App\Services\Export\Definitions\IntakeTicketsExport;
use App\Services\Export\Definitions\ListReportExport;
use App\Services\Export\Definitions\MartyrsExport;
use App\Services\Export\Definitions\PendingCaseStudiesExport;
use App\Services\Export\Definitions\PersonsExport;
use App\Services\Export\Definitions\SavedListExport;
use App\Services\Export\Definitions\SheetCheckResultExport;
use App\Services\Export\Definitions\StructureCheckExport;
use App\Services\Export\Definitions\StructureReportExport;
use App\Services\Export\Definitions\TaskReportExport;
use App\Services\Export\ExportDefinition;
use App\Services\Export\ExportRegistry;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** Registers the exportable tables. A new export is one definition class and one line in DEFINITIONS. */
class ExportServiceProvider extends ServiceProvider
{
    /** @var list<class-string<ExportDefinition>> */
    public const DEFINITIONS = [
        AuditLogExport::class,
        CaseStudiesExport::class,
        CaseStudyContactSheetExport::class,
        DataReviewsExport::class,
        PersonsExport::class,
        StructureReportExport::class,
        TaskReportExport::class,
        ListReportExport::class,
        DataQualityReportExport::class,
        CaseStudyReportExport::class,
        DisbursementReportExport::class,
        PendingCaseStudiesExport::class,
        DataCopyExport::class,
        CaseStudyImportTemplateExport::class,
        GovernorateCaseImportTemplateExport::class,
        ExternalCaseBatchExport::class,
        ExternalCasesExport::class,
        IntakeTicketsExport::class,
        IntakeTicketLogExport::class,
        BudgetReportExport::class,
        SheetCheckResultExport::class,
        SavedListExport::class,
        StructureCheckExport::class,
        MartyrsExport::class,
    ];

    public function register(): void
    {
        $this->app->singleton(ExportRegistry::class, fn (Application $app): ExportRegistry => new ExportRegistry($app, self::DEFINITIONS));
    }
}
