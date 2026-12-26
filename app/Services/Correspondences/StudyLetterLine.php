<?php

namespace App\Services\Correspondences;

use App\Models\CaseStudy;

/**
 * The row of one study on a letter: its amount and its person as the study's own snapshot has them. A new letter and
 * the refresh of an old one both take it from here, so they can never write different values.
 */
final readonly class StudyLetterLine
{
    /** The width of the column. A longer raw value is not an id anyone could read, so it prints empty instead of failing the save. */
    private const MAX_NATIONAL_ID = 20;

    public function __construct(
        public string $amount,
        public string $currency,
        public string $fullName,
        public string $nationalId,
        public ?string $phone,
        public ?string $gender,
        public ?string $task,
    ) {}

    public static function of(CaseStudy $study): self
    {
        $person = (array) $study->getAttribute('person_snapshot');
        $nationalId = (string) ($person['national_id'] ?? '');

        return new self(
            amount: (string) $study->amount,
            currency: (string) $study->currency?->value,
            fullName: (string) ($person['full_name'] ?? ''),
            nationalId: mb_strlen($nationalId) > self::MAX_NATIONAL_ID ? '' : $nationalId,
            phone: self::nullable($person['phone_primary'] ?? null),
            gender: self::nullable($person['gender'] ?? null),
            task: self::nullable($person['task_title'] ?? null),
        );
    }

    /** @return array{amount: string, currency: string, full_name: string, national_id: string, phone: string|null, gender: string|null, task: string|null} the columns of the pivot row */
    public function columns(): array
    {
        return [
            'amount' => $this->amount,
            'currency' => $this->currency,
            'full_name' => $this->fullName,
            'national_id' => $this->nationalId,
            'phone' => $this->phone,
            'gender' => $this->gender,
            'task' => $this->task,
        ];
    }

    /**
     * The columns to write so that the row of `$old` holds this line. A gender the study does not know is left as the
     * letter has it: the individual sentence is gendered and an empty one would print as a man.
     *
     * @return array<string, string|null>
     */
    public function changesFrom(self $old): array
    {
        $changes = array_diff_assoc($this->columns(), $old->columns());

        return $this->gender === null ? array_diff_key($changes, ['gender' => null]) : $changes;
    }

    private static function nullable(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
