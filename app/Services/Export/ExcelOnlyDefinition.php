<?php

namespace App\Services\Export;

use LogicException;

/** Base of the definitions that have no PDF: the row count is only ever read to apply the PDF limit. */
abstract class ExcelOnlyDefinition implements ExportDefinition
{
    public function supportsPdf(): bool
    {
        return false;
    }

    public function count(ExportCriteria $criteria): int
    {
        throw new LogicException($this->key().' has no PDF, so its rows are never counted ahead of the stream.');
    }
}
