<?php

namespace App\Services\Export;

/** A report whose PDF heading depends on its filters, and which keeps a print-time line above it (the monthly budget report). */
interface ProvidesReportHeading
{
    /** The title of the PDF for these filters. */
    public function pdfTitle(ExportCriteria $criteria): string;

    /** The line above the title, or null for none. */
    public function pdfDateLine(): ?string;
}
