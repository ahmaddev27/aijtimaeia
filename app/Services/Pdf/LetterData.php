<?php

namespace App\Services\Pdf;

use App\Enums\Gender;
use App\Enums\MaritalStatus;
use Carbon\CarbonInterface;

/**
 * Everything the letter prints, taken from the frozen study snapshot. It holds
 * no amount of the current study on purpose (FR-LTR-07).
 */
final readonly class LetterData
{
    /**
     * @param  list<PreviousLetterRow>  $previousLetters
     */
    public function __construct(
        public string $outgoingNumber,
        public CarbonInterface $issuedAt,
        public string $recipientName,
        public string $recipientTitle,
        public string $signatoryName,
        public string $personName,
        public string $nationalId,
        public Gender $gender,
        public MaritalStatus $maritalStatus,
        public int $familySize,
        public string $housingLabel,
        public ?string $housingCondition,
        public ?string $rentWithCurrency,
        public string $description,
        public string $task,
        public array $previousLetters,
        public ?string $birthDate = null,
        public ?string $governorate = null,
        public ?string $sector = null,
    ) {}
}
