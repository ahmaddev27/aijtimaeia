<?php

namespace App\Services\Councils;

use App\Enums\DataReviewType;
use App\Enums\IdStatus;
use App\Models\Person;
use App\Services\Import\LookupResolver;
use App\Services\Import\SourceRecordDraft;
use App\Services\Persons\PersonOtherNamesService;
use App\Support\ArabicNormalizer;

/** The rules for a row that is a person already in the registry: the registry name stays, phones and address fill in. */
final class ExistingPersonPlanner
{
    /** @param  ?int  $governorate  the governorate the row points at, from its column or its block */
    public function plan(CouncilRow $row, Person $person, CouncilsState $state, CouncilsReport $report, string $sheet, ?int $governorate, ?string $resolvedBy = null): RowPlan
    {
        $report->count('existing');
        $changes = $this->phoneChanges($person, $row->phone, $report) + $this->addressChange($person, $row->address, $report);
        $spelling = $this->newSpelling($row, $person, $report);
        $addRole = ! isset($state->roleHolders[$person->id]);
        $reviews = $this->conflicts($row, $person, $state, $report, $governorate);

        $spelling === null || $report->count('names_added');
        $addRole && $report->count('roles_added');

        $known = $state->records[CouncilsState::recordKey($sheet, $row->rowNumber)] ?? null;
        $recordChanged = $known === null || $known[0] !== $row->hash || $known[1] !== $person->id;
        $outcome = $changes !== [] || $spelling !== null || $addRole ? SourceRecordDraft::MERGED : SourceRecordDraft::UNCHANGED;

        return new RowPlan($row, $outcome, $person, $changes, $addRole, $spelling, null, $reviews, $recordChanged, null, IdStatus::Valid, null, $resolvedBy);
    }

    /**
     * A registry governorate that differs from the one the row points at is left alone and handed to staff.
     *
     * @return list<PlannedReview>
     */
    private function conflicts(CouncilRow $row, Person $person, CouncilsState $state, CouncilsReport $report, ?int $governorate): array
    {
        $key = CouncilsState::reviewKey($person->id, DataReviewType::GovernorateConflict->value, 'governorate_id');

        if ($governorate === null || $person->governorate_id === null || (int) $person->governorate_id === $governorate || isset($state->openedReviews[$key])) {
            return [];
        }

        $report->flag('governorate_conflicts', $row);
        $report->count('reviews_governorate_conflict');
        $report->count('reviews_opened');
        $names = fn (int $id): ?string => $state->lookups->name(LookupResolver::GOVERNORATE, $id);

        return [new PlannedReview(DataReviewType::GovernorateConflict, 'governorate_id', $names((int) $person->governorate_id), $names($governorate))];
    }

    /**
     * The file's phone becomes the primary one and the old primary becomes the secondary; a phone that is already the
     * secondary swaps places with the primary, and one that is the primary changes nothing.
     *
     * @return array<string, string|null>
     */
    private function phoneChanges(Person $person, ?string $phone, CouncilsReport $report): array
    {
        if ($phone === null || $phone === $person->phone_primary) {
            return [];
        }

        $report->count('phones_changed');

        if ($phone === $person->phone_secondary) {
            return ['phone_primary' => $phone, 'phone_secondary' => $person->phone_primary];
        }

        $person->phone_primary !== null && $person->phone_secondary !== null && $report->count('phones_lost_secondary');

        return ['phone_primary' => $phone, 'phone_secondary' => $person->phone_primary ?? $person->phone_secondary];
    }

    /** @return array<string, string> */
    private function addressChange(Person $person, ?string $address, CouncilsReport $report): array
    {
        if ($address === null || trim((string) $person->address) !== '') {
            return [];
        }

        $report->count('addresses_filled');

        return ['address' => $address];
    }

    /** The file's spelling, when the approved name stays and the spelling is neither it nor an alternate already kept. */
    private function newSpelling(CouncilRow $row, Person $person, CouncilsReport $report): ?string
    {
        if ($row->nameKey === '' || $row->nameKey === $person->search_name) {
            return null;
        }

        /** @var list<string> $kept the column is cast to an array, which static analysis reads as the raw JSON string */
        $kept = $person->other_names ?? [];

        foreach ($kept as $known) {
            if (ArabicNormalizer::forSearch($known) === $row->nameKey) {
                return null;
            }
        }

        if (count($kept) >= PersonOtherNamesService::MAX_NAMES) {
            $report->count('names_cap_full');

            return null;
        }

        return $row->name;
    }
}
