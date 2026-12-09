<?php

namespace App\Services\Governorate\Cases;

use App\Enums\DataReviewType;
use App\Enums\RoleSource;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\Import\CaseStudies\CaseImportPlanRow;
use App\Services\Import\ReviewDraft;

/**
 * The differences between a governorate's Excel file and the registry (#263). The registry value always stays; a
 * difference in the name, the phone or the gender opens an item in «مراجعة البيانات», the same place the registry
 * import sends its conflicts, for a person of the committee to decide. Other differences are shown as warnings only.
 */
class GovernorateCaseReviews
{
    private const TYPES = [
        'full_name' => DataReviewType::NameConflict,
        'phone_primary' => DataReviewType::PhoneConflict,
        'gender' => DataReviewType::GenderConflict,
    ];

    private const SHEET = 'governorate_cases';

    public function __construct(private readonly FilledFieldGuard $guard) {}

    /** Whether a difference in this field is recorded for review. */
    public function records(string $field): bool
    {
        return isset(self::TYPES[$field]);
    }

    /**
     * @param  list<CaseImportPlanRow>  $rows
     * @return list<array<string, mixed>> rows of `data_reviews`, one per recorded difference
     */
    public function rows(array $rows): array
    {
        $items = [];

        foreach ($rows as $planned) {
            $person = $planned->person;
            // A person who takes the file's values is updated by the import itself: nothing is left to review.
            if ($person === null || $planned->useFile) {
                continue;
            }
            foreach ($this->guard->compare($person, $planned->row->person)['differing'] as $field) {
                $items[] = $this->item($planned, (int) $person->getKey(), $field, (string) ($person->getAttributes()[$field] ?? ''));
            }
        }

        return array_values(array_filter($items));
    }

    /** @return array<string, mixed>|null null for a field that is not recorded */
    private function item(CaseImportPlanRow $planned, int $personId, string $field, string $existing): ?array
    {
        $type = self::TYPES[$field] ?? null;
        $incoming = ReviewDraft::clip((string) ($planned->row->person[$field] ?? ''));

        return $type === null ? null : [
            'type' => $type->value,
            'person_id' => $personId,
            'field' => $field,
            'existing_value' => ReviewDraft::clip($existing),
            'incoming_value' => $incoming,
            'existing_source' => null,
            'incoming_source' => RoleSource::Manual->value,
            'review_key' => sha1(implode('|', [$type->value, $personId, RoleSource::Manual->value, self::SHEET, $planned->row->number, $field, $incoming ?? ''])),
        ];
    }
}
