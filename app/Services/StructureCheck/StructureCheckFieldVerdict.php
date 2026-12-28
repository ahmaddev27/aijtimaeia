<?php

namespace App\Services\StructureCheck;

use App\Enums\StructureCheckFieldState;

/** One value of a row beside the value the structure holds. */
final readonly class StructureCheckFieldVerdict
{
    /**
     * @param  string  $field  a key of saved_lists.fields
     * @param  string|null  $file  as the file wrote it, null when it does not say
     * @param  string|null  $registry  null when the structure holds nothing or the row has no person
     */
    public function __construct(
        public string $field,
        public StructureCheckFieldState $state,
        public ?string $file,
        public ?string $registry,
    ) {}
}
