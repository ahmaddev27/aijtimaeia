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
    ) {}

    /** Without a name and without an ID there is nobody to look for. */
    public function usable(): bool
    {
        return $this->name !== null || $this->id !== null;
    }

    /** @return array{name: int|null, id: int|null, governorate: int|null, amount: int|null, currency: int|null, date: int|null} */
    public function chosen(): array
    {
        return [
            'name' => $this->name,
            'id' => $this->id,
            'governorate' => $this->governorate,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'date' => $this->date,
        ];
    }
}
