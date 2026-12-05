<?php

namespace App\Services\Export;

/**
 * An Excel-only export made of several sheets. The single-sheet methods of ExportDefinition describe its first sheet
 * (the audit screen reads their headings); the manager writes every sheet from `sheets()`.
 */
interface WorkbookDefinition extends ExportDefinition
{
    /** @return list<ExportSheet> in tab order; each one's rows are read lazily while the file streams */
    public function sheets(ExportCriteria $criteria): array;

    /**
     * What the audit entry keeps besides the table: the format and the row counts, never a value.
     *
     * @param  array<string, int>  $counts  data rows written, by sheet key
     * @return array<string, scalar>
     */
    public function auditDetails(array $counts): array;
}
