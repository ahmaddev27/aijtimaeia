<?php

namespace App\Services\Governorate\Cases;

use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Models\Person;
use App\Services\Lookups\LookupMapCache;

/**
 * Builds the row of a case a governorate adds (#263). The person's data comes from the registry record,
 * which the manual form may have just corrected; only the gender and marital status it lacks come from the form or the file. The case is accepted at
 * once: the governorate itself decided, so it is also the reviewer.
 */
class GovernorateCaseAttributes
{
    private const TASK_TITLE_LIMIT = 255;

    private const STUDY_KEYS = ['task_title', 'family_size', 'housing_type', 'housing_condition', 'rent_amount', 'rent_currency', 'case_description'];

    public function __construct(private readonly LookupMapCache $lookups) {}

    /**
     * The registry fields the request needs that the person lacks and the form did not give.
     *
     * @param  array<string, mixed>  $submitted  gender and marital_status as the form or the file gave them
     * @return list<string>
     */
    public function missing(Person $person, array $submitted): array
    {
        return array_values(array_filter(
            ['gender', 'marital_status'],
            fn (string $key): bool => $this->stored($person, $key) === null && empty($submitted[$key]),
        ));
    }

    /**
     * @param  array<string, mixed>  $submitted  gender and marital_status as the form or the file gave them
     * @param  array<string, mixed>  $study  the case fields
     * @return array<string, mixed> every column of the insert, so many rows can share one statement
     */
    public function row(Person $person, array $submitted, array $study, int $governorateId, int $accountId, MemberRequestSource $source): array
    {
        return [
            'governorate_id' => $governorateId,
            'person_id' => $person->getKey(),
            'active_person_id' => null,
            'ticket_id' => null,
            'status' => MemberRequestStatus::Approved->value,
            'source' => $source->value,
            'full_name' => (string) $person->full_name,
            'gender' => $this->stored($person, 'gender') ?? $submitted['gender'],
            'birth_date' => $this->birthDate($person),
            'marital_status' => $this->stored($person, 'marital_status') ?? $submitted['marital_status'],
            'address' => $this->stored($person, 'address'),
            'phone_primary' => $this->stored($person, 'phone_primary'),
            ...$this->studyColumns($person, $study),
            'reviewed_by' => $accountId,
            'reviewed_at' => now(),
        ];
    }

    /**
     * @param  array<string, mixed>  $study
     * @return array<string, mixed>
     */
    private function studyColumns(Person $person, array $study): array
    {
        $columns = [];
        foreach (self::STUDY_KEYS as $key) {
            $columns[$key] = $study[$key] ?? null;
        }
        $columns['task_title'] ??= $this->taskName($person);

        return $columns;
    }

    private function taskName(Person $person): ?string
    {
        $id = $person->getAttributes()['org_task_id'] ?? null;
        $name = $id === null ? null : ($this->lookups->orgTasks()[(int) $id] ?? null);

        return $name === null ? null : mb_substr((string) $name, 0, self::TASK_TITLE_LIMIT);
    }

    private function birthDate(Person $person): ?string
    {
        $value = $this->stored($person, 'birth_date');

        return $value === null ? null : substr($value, 0, 10);
    }

    private function stored(Person $person, string $key): ?string
    {
        $value = $person->getAttributes()[$key] ?? null;

        return $value === null || $value === '' ? null : (string) $value;
    }
}
