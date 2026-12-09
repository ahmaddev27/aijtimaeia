<?php

namespace App\Services\Governorate;

use App\Enums\DataReviewType;
use App\Enums\RoleSource;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\Import\ReviewDraft;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * The differences between the requests of a sent letter and the registry (#211). The registry value always stays: a
 * difference in the name, the phone or the gender opens an item in «مراجعة البيانات», the same place the registry
 * import and the governorate's Excel import send theirs, for a person of the committee to decide. A person who now
 * sits in another governorate than the one whose letter vouched for the request opens a governorate item too. The key
 * of an item holds the request id, so writing the same difference twice leaves one item.
 */
class LetterReviewBuilder
{
    private const TYPES = [
        'full_name' => DataReviewType::NameConflict,
        'phone_primary' => DataReviewType::PhoneConflict,
        'gender' => DataReviewType::GenderConflict,
    ];

    private const COMPARED = ['full_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary'];

    private const SHEET = 'governorate_letter';

    public function __construct(
        private readonly FilledFieldGuard $guard,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * @param  Collection<int, MemberRequest>  $requests
     * @param  Collection<int, Person>  $people  keyed by id
     * @return list<array<string, mixed>> rows of `data_reviews`, one per recorded difference
     */
    public function rows(GovernorateLetter $letter, Collection $requests, Collection $people): array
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
            if ($this->movedGovernorate($letter, $person)) {
                $items[] = $this->governorateItem($letter, $request, $person);
            }
        }

        return $items;
    }

    private function movedGovernorate(GovernorateLetter $letter, Person $person): bool
    {
        return $person->governorate_id !== null && (int) $person->governorate_id !== (int) $letter->governorate_id;
    }

    /** @return array<string, mixed> the registry governorate against the one that sent the letter, both by name like the import */
    private function governorateItem(GovernorateLetter $letter, MemberRequest $request, Person $person): array
    {
        $existing = $this->lookups->governorates()[(int) $person->governorate_id] ?? '#'.$person->governorate_id;

        return $this->item(DataReviewType::GovernorateConflict, $request, $person, 'governorate', $letter->governorate_name, $existing);
    }

    /** @return array<string, mixed> */
    private function item(DataReviewType $type, MemberRequest $request, Person $person, string $field, string $incoming, ?string $existing = null): array
    {
        $clipped = ReviewDraft::clip($incoming);

        return [
            'type' => $type->value,
            'person_id' => $person->getKey(),
            'field' => $field,
            'existing_value' => ReviewDraft::clip($existing ?? (string) ($person->getAttributes()[$field] ?? '')),
            'incoming_value' => $clipped,
            'existing_source' => null,
            'incoming_source' => RoleSource::Manual->value,
            'review_key' => sha1(implode('|', [$type->value, $person->getKey(), RoleSource::Manual->value, self::SHEET, $request->getKey(), $field, $clipped ?? ''])),
        ];
    }
}
