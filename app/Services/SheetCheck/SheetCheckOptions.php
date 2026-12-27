<?php

namespace App\Services\SheetCheck;

/** What the user set by hand for one check: the worksheet, the columns, and who is meant by the rows that needed it. */
final readonly class SheetCheckOptions
{
    /** The choice that says: none of the offered people. */
    public const NOBODY = 'none';

    /**
     * @param  int|null  $sheet  zero-based worksheet; null = the first visible one that can be read
     * @param  array<string, int>  $columns  role (SheetColumns::ROLES) => zero-based column, -1 for «none»; only what the user set
     * @param  array<int, array{ref: string, token: string}>  $choices  Excel row => the person the user chose, and the token of the list they chose from
     * @param  string|null  $fileHash  sha256 of the file the choices belong to
     * @param  SheetProfileColumns|null  $profile  which columns to look for; null = those of the sheet check
     */
    public function __construct(
        public ?int $sheet = null,
        public array $columns = [],
        public array $choices = [],
        public ?string $fileHash = null,
        public ?SheetProfileColumns $profile = null,
    ) {}
}
