<?php

namespace App\Services\Governorate;

use App\Enums\DataReviewType;
use App\Enums\RoleSource;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\Import\ReviewDraft;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * The differences between the requests of a sent letter and the registry (#211). The registry value always stays: a
 * difference in the name, the phone or the gender opens an item in «مراجعة البيانات», the same place the registry
 * import and the governorate's Excel import send theirs, for a person of the committee to decide. The key of an item
 * holds the request id, so writing the same difference twice leaves one item.
 */
class LetterRequestReviews
{
    private const TYPES = [
        'full_name' => DataReviewType::NameConflict,
        'phone_primary' => DataReviewType::PhoneConflict,
        'gender' => DataReviewType::GenderConflict,
    ];

    private const COMPARED = ['full_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary'];

    private const SHEET = 'governorate_letter';

    public function __construct(private readonly FilledFieldGuard $guard) {}

    /**
     * @param  Collection<int, MemberRequest>  $requests
     * @param  Collection<int, Person>  $people  keyed by id
     * @return list<array<string, mixed>> rows of `data_reviews`, one per recorded difference
     */
    public function rows(Collection $requests, Collection $people): array
    {
        $items = [];

        foreach ($requests as $request) {
            $person = $people->get($request->person_id);
            if ($person === null) {
                continue;
            }
            $submitted = Arr::only($request->getAttributes(), self::COMPARED);
            foreach ($this->guard->compare($person, $submitted)['differing'] as $field) {
                if (isset(self::TYPES[$field])) {
                    $items[] = $this->item(self::TYPES[$field], $request, $person, $field, (string) $submitted[$field]);
                }
            }
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function item(DataReviewType $type, MemberRequest $request, Person $person, string $field, string $incoming): array
    {
        $clipped = ReviewDraft::clip($incoming);

        return [
            'type' => $type->value,
            'person_id' => $person->getKey(),
            'field' => $field,
            'existing_value' => ReviewDraft::clip((string) ($person->getAttributes()[$field] ?? '')),
            'incoming_value' => $clipped,
            'existing_source' => null,
            'incoming_source' => RoleSource::Manual->value,
            'review_key' => sha1(implode('|', [$type->value, $person->getKey(), RoleSource::Manual->value, self::SHEET, $request->getKey(), $field, $clipped ?? ''])),
        ];
    }
}
