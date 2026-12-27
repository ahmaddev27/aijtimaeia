<?php

namespace App\Services\SheetCheck;

/** Where a sheet writes names: the column of the listed people and those of others beside them. */
final readonly class SheetNameColumns
{
    /**
     * @param  list<int>  $others  such as the names of the guardians in a list of martyrs
     * @param  list<int>  $strangers  those of the others who are no family of the listed people, such as a clerk
     */
    public function __construct(public int $listed, private array $others = [], private array $strangers = []) {}

    /**
     * Whether a column is about the listed person as far as its place tells: «رقم الهوية» after «اسم ولي الأمر» is the
     * guardian's.
     */
    public function standsWithListed(int $column): bool
    {
        return $this->nearest($column) === $this->listed;
    }

    public function standsWithStranger(int $column): bool
    {
        return in_array($this->nearest($column), $this->strangers, true);
    }

    /** The name a column stands behind; what stands before every name belongs to the first one. */
    private function nearest(int $column): int
    {
        $names = [$this->listed, ...$this->others];
        $before = array_filter($names, fn (int $name): bool => $name < $column);

        return $before === [] ? min($names) : max($before);
    }
}
