<?php

namespace App\Services\Correspondences;

use App\Models\CaseStudy;

/**
 * The row of one study on a letter as the system makes it: its amount and its person as the study's own snapshot has
 * them. A new letter and the refresh of an old one both take it from here, so they can never write different values.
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

    /** @param  string|null  $registryRole  the role the registry has, for a study with none of its own */
    public static function of(CaseStudy $study, ?string $registryRole = null): self
    {
        $person = (array) $study->getAttribute('person_snapshot');

        return new self(
            amount: (string) $study->amount,
            currency: (string) $study->currency?->value,
            fullName: (string) ($person['full_name'] ?? ''),
            nationalId: self::printableId((string) ($person['national_id'] ?? '')),
            phone: self::nullable($person['phone_primary'] ?? null),
            gender: self::nullable($person['gender'] ?? null),
            task: self::nullable($person['task_title'] ?? null) ?? $registryRole,
        );
    }

    public static function printableId(string $nationalId): string
    {
        return mb_strlen($nationalId) > self::MAX_NATIONAL_ID ? '' : $nationalId;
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
     * The columns to write so that the row of `$old` holds this line. A gender, ID or phone the study does not know is
     * left as the letter has it (the individual sentence is gendered and an empty one would print as a man). The role is
     * not compared here: what a letter holds because somebody typed it stays (LetterRefreshService).
     *
     * @return array<string, string|null>
     */
    public function changesFrom(self $old): array
    {
        $unknown = array_filter(
            ['gender' => $this->gender === null, 'national_id' => $this->nationalId === '', 'phone' => $this->phone === null, 'task' => true],
        );

        return array_diff_key(array_diff_assoc($this->columns(), $old->columns()), $unknown);
    }

    /**
     * The same columns when the study now belongs to somebody else: a field the new person lacks is emptied, since what
     * the letter holds is the previous person's. The role is left to LetterRefreshService, as in changesFrom().
     *
     * @return array<string, string|null>
     */
    public function replacing(self $old): array
    {
        return array_diff_key(array_diff_assoc($this->columns(), $old->columns()), ['task' => true]);
    }

    private static function nullable(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
