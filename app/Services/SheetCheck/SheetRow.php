<?php

namespace App\Services\SheetCheck;

/** One person of the sheet, as the sheet writes them. */
final readonly class SheetRow
{
    /** The states of the ID cell. */
    public const ID_NONE = 'none';

    public const ID_VALID = 'valid';

    /** Nine digits whose check digit does not fit: still looked for, because the registry may hold it the same way. */
    public const ID_BAD_CHECK = 'bad_check';

    /** Seven or eight digits that fit the check digit once the lost zeros are back. */
    public const ID_PADDED = 'padded';

    public const ID_UNUSABLE = 'unusable';

    /**
     * @param  int  $row  the Excel row number
     * @param  string|null  $serial  the sheet's own serial, when it has one
     * @param  string  $key  the name through ArabicNormalizer::forSearch, '' without a name
     * @param  string|null  $id  nine digits that can be looked for, else null
     * @param  string|null  $idText  the ID cell as written
     * @param  string|null  $amount  a decimal string
     * @param  string|null  $currency  a value of App\Enums\Currency
     * @param  string|null  $date  Y-m-d
     * @param  string|null  $phoneText  the phone cell as written
     * @param  string|null  $taskText  the task cell as written
     * @param  string|null  $dateText  the date cell as written, also when it could not be read
     * @param  string|null  $governorateText  the governorate cell as written, also when no governorate has that name
     * @param  string|null  $phoneSecondaryText  the second phone cell as written
     * @param  string|null  $sectorText  the sector cell as written
     * @param  string|null  $regionText  the region cell as written
     * @param  string|null  $genderText  the gender cell as written
     */
    public function __construct(
        public int $row,
        public ?string $serial,
        public ?string $name,
        public string $key,
        public ?string $id,
        public ?string $idText,
        public string $idState,
        public ?int $governorateId = null,
        public ?string $amount = null,
        public ?string $currency = null,
        public ?string $date = null,
        public ?string $phoneText = null,
        public ?string $taskText = null,
        public ?string $dateText = null,
        public ?string $governorateText = null,
        public ?string $phoneSecondaryText = null,
        public ?string $sectorText = null,
        public ?string $regionText = null,
        public ?string $genderText = null,
        /** The name is only the start of what the file wrote. */
        public bool $nameCut = false,
    ) {}
}
