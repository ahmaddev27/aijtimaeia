<?php

namespace App\Services\Councils;

use App\Enums\IdStatus;
use App\Support\NationalIdResult;

/** One data row of the list, cleaned. `raw` keeps the cells under fixed Arabic keys for source_records. */
final readonly class CouncilRow
{
    /** @param  array<string, string>  $raw */
    public function __construct(
        public int $rowNumber,
        public string $serial,
        public string $name,
        public string $nameKey,
        public NationalIdResult $id,
        public ?string $phone,
        public bool $phoneDiscarded,
        public ?string $address,
        public string $governorate,
        public array $raw,
        public string $hash,
    ) {}

    /** The national id when it is a valid one; an id with a wrong check digit is not an id the registry can be asked about. */
    public function validId(): ?string
    {
        return $this->id->status === IdStatus::Valid ? $this->id->normalized : null;
    }

    /** How a problem row is named in the report: its serial when that is a plain number, else its sheet row, so no free text is printed. */
    public function label(): string
    {
        return preg_match('/^\d{1,6}$/', $this->serial) === 1 ? $this->serial : 'سطر '.$this->rowNumber;
    }
}
