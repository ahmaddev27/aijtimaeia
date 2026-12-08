<?php

namespace App\Services\Export;

/**
 * An export that is coloured on purpose (the monthly budget report matches the committee's sheet). Colours are allowed
 * only through this definition-level option; every other export keeps the one shared look.
 */
interface HasTableStyle
{
    public function tableStyle(ExportCriteria $criteria): TableStyle;
}
