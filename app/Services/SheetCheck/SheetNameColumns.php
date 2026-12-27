<?php

namespace App\Services\SheetCheck;

/** Where a sheet writes names: the column of the listed people and those of others beside them. */
final readonly class SheetNameColumns
{
    /** @param  list<int>  $others  such as the names of the guardians in a list of martyrs */
    public function __construct(public int $listed, private array $others = []) {}

    /**
     * Whether a column is about the listed person as far as its place tells: «رقم الهوية» after «اسم ولي الأمر» is the
     * guardian's. What stands before every name belongs to the first one.
     */
    public function standsWithListed(int $column): bool
    {
        $names = [$this->listed, ...$this->others];
        $before = array_filter($names, fn (int $name): bool => $name < $column);

        return ($before === [] ? min($names) : max($before)) === $this->listed;
    }
}
