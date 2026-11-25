<?php

namespace App\Providers;

use App\Services\Export\Definitions\AuditLogExport;
use App\Services\Export\Definitions\CaseStudiesExport;
use App\Services\Export\Definitions\DataReviewsExport;
use App\Services\Export\Definitions\PersonsExport;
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
        DataReviewsExport::class,
        PersonsExport::class,
    ];

    public function register(): void
    {
        $this->app->singleton(ExportRegistry::class, fn (Application $app): ExportRegistry => new ExportRegistry($app, self::DEFINITIONS));
    }
}
