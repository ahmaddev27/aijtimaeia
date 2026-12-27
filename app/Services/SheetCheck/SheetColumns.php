<?php

namespace App\Services\SheetCheck;

/** Which column of the worksheet holds what. The serial column is found by itself and is never asked for. */
final readonly class SheetColumns
{
    /** The roles a user may set by hand, as the request names them (`<role>_column`). */
    public const ROLES = ['name', 'id', 'governorate', 'amount', 'currency', 'date'];

    /** The value of a role that the user switched off. */
    public const NONE = -1;

    /**
     * @param  int|null  $headerRow  Excel row number of the header, null when the sheet has none
     * @param  list<array{index: int, letter: string, header: string|null, samples: list<string>}>  $list  every column that holds something, for the user to choose from
     * @param  array<string, int|null>  $extra  role => column, for the roles only some profiles have (phone, task)
     */
    public function __construct(
        public ?int $headerRow,
        public ?int $name,
        public ?int $id,
        public ?int $serial,
        public ?int $governorate,
        public ?int $amount,
        public ?int $currency,
        public ?int $date,
        public array $list,
        public array $extra = [],
    ) {}

    /** Without a name and without an ID there is nobody to look for. */
    public function usable(): bool
    {
        return $this->name !== null || $this->id !== null;
    }

    /** @return array<string, int|null> role => column: the six of ROLES, then the extra ones */
    public function chosen(): array
    {
        return [
            'name' => $this->name,
            'id' => $this->id,
            'governorate' => $this->governorate,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'date' => $this->date,
        ] + $this->extra;
    }

    public function column(string $role): ?int
    {
        return $this->chosen()[$role] ?? null;
    }
}
