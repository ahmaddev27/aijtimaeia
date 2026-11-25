<?php

namespace App\Services\Export;

/** A definition whose PDF ends with total rows, one per currency: amounts of two currencies are never added. */
interface ProvidesTotals
{
    /** @return list<list<scalar|null>> rows with as many cells as the columns */
    public function totalRows(ExportCriteria $criteria): array;
}
