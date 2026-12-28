<?php

namespace App\Services\StructureCheck;

use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Enums\StructureCheckStatus;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\SavedLists\SavedListDiffReader;
use App\Services\SavedLists\SavedListDiffVerdict;
use App\Services\SavedLists\SavedListPlan;
use App\Services\SavedLists\SavedListPlanner;
use App\Services\SavedLists\SavedListVerdict;
use App\Services\SheetCheck\SheetCandidateMatcher;
use App\Services\SheetCheck\SheetRow;

/**
 * Turns the plan of a saved list, which decides who each row is and where it differs, into the report of the check.
 * Everything is read for all rows at once and nothing is written.
 *
 * @phpstan-import-type StructureLook from StructureCheckRowVerdict
 * @phpstan-import-type StructureCard from StructureCheckRowVerdict
 */
final class StructureCheckReader
{
    public function __construct(
        private readonly SavedListPlanner $planner,
        private readonly SavedListDiffReader $differences,
        private readonly SavedListRepository $lists,
        private readonly StructureCheckFieldReader $fields,
        private readonly StructureCheckIdentityReader $identity,
        private readonly StructureCheckRepeatReader $repeats,
    ) {}

    public function read(SavedListPlan $plan, User $user): StructureCheckResult
    {
        $linked = $this->linked($plan->verdicts);
        $people = $this->lists->livePeople(array_values(array_unique(array_column($linked, 'person'))));
        $found = $this->differences->read($linked, $people);
        $looks = $this->looks($plan->verdicts, $user);
        $cards = $this->cards($looks);

        $reading = $this->fields->reader();

        $rows = [];
        foreach ($plan->verdicts as $at => $verdict) {
            $person = $verdict->personId === null ? null : ($people[$verdict->personId] ?? null);
            $fields = $reading($verdict->row, $person, $found[$at] ?? []);
            $rows[] = $this->row($verdict, $person, $fields, $looks[$at] ?? null, $cards);
        }

        return new StructureCheckResult($plan->fileHash, $plan->file, $this->repeats->mark($rows), $cards);
    }

    /**
     * @param  list<StructureCheckFieldVerdict>  $fields
     * @param  StructureLook|null  $look
     * @param  array<int, StructureCard>  $cards
     */
    private function row(SavedListVerdict $verdict, ?Person $person, array $fields, ?array $look, array $cards): StructureCheckRowVerdict
    {
        $row = $verdict->row;
        $holder = $this->holder($look);
        $status = StructureCheckStatus::from(SavedListPlan::status($verdict));
        $reason = $verdict->reason;
        // Only a frozen paid record has the ID: saying «registered under another name» would tell of that record.
        if ($reason === SavedListWaitReason::IdOtherName && $holder === null) {
            $reason = null;
            if (($look['candidates'] ?? []) === []) {
                [$status, $look] = [StructureCheckStatus::NotInStructure, null];
            }
        }
        $registryName = $person?->full_name ?? ($holder === null ? null : $cards[$holder]['full_name']);
        $registryId = $person === null ? null : ($person->national_id ?? $person->national_id_raw);

        return new StructureCheckRowVerdict(
            row: $row,
            status: $status,
            idState: $this->identity->idState($row, $person !== null, $registryId, $reason, $holder !== null),
            nameState: $this->identity->nameState($row->name, $registryName),
            fields: $fields,
            personId: $verdict->personId,
            registryName: $registryName,
            registryId: $registryId,
            reason: $reason,
            look: $look,
        );
    }

    /**
     * @param  list<SavedListVerdict>  $verdicts
     * @return array<int, array{row: SheetRow, person: int, source: SavedListLinkSource|null}>
     */
    private function linked(array $verdicts): array
    {
        $linked = [];
        foreach ($verdicts as $at => $verdict) {
            if ($verdict->personId !== null) {
                $linked[$at] = ['row' => $verdict->row, 'person' => $verdict->personId, 'source' => $verdict->source];
            }
        }

        return $linked;
    }

    /**
     * @param  list<SavedListVerdict>  $verdicts
     * @return array<int, StructureLook> by the position of the rows that need a choice
     */
    private function looks(array $verdicts, User $user): array
    {
        $rows = [];
        foreach ($verdicts as $at => $verdict) {
            if (SavedListPlan::status($verdict) === StructureCheckStatus::NeedsChoice->value) {
                $rows[$at] = $verdict->row;
            }
        }

        return array_map($this->capped(...), $this->planner->lookAtAll($rows, $user));
    }

    /**
     * Every paid relative and every namesake is listed by the planner, which thousands of rows cannot carry. The
     * holders of the ID come first there, so they are never the ones left out.
     *
     * @param  StructureLook  $look
     * @return StructureLook
     */
    private function capped(array $look): array
    {
        $limit = SheetCandidateMatcher::UNPAID_LIMIT;
        $left = max(0, count($look['candidates']) - $limit) + max(0, count($look['outside']) - $limit);

        return [
            'candidates' => array_slice($look['candidates'], 0, $limit),
            'outside' => array_slice($look['outside'], 0, $limit),
            'more' => $look['more'] + $left,
        ];
    }

    /**
     * @param  array<int, StructureLook>  $looks
     * @return array<int, StructureCard>
     */
    private function cards(array $looks): array
    {
        $ids = [];
        foreach ($looks as $look) {
            foreach ($look['candidates'] as $candidate) {
                $ids[$candidate['person_id']] = true;
            }
        }

        return $this->lists->personCards(array_keys($ids));
    }

    /**
     * A deleted person is not in the structure, so never the holder a row is compared with.
     *
     * @param  StructureLook|null  $look
     */
    private function holder(?array $look): ?int
    {
        $holder = array_find($look['candidates'] ?? [], fn (array $candidate): bool => $candidate['holds_id'] && ! $candidate['deleted']);

        return $holder['person_id'] ?? null;
    }
}
