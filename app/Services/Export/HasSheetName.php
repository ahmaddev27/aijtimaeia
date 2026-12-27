<?php

namespace App\Services\Export;

/** A definition whose Excel worksheet says which record the file is about. */
interface HasSheetName
{
    /** A name Excel accepts: 1 to 31 characters, none of `: \ / ? * [ ]`, no apostrophe at either end. */
    public function sheetName(ExportCriteria $criteria): string;
}
