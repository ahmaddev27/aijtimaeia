<?php

namespace App\Services\StructureCheck;

use App\Enums\SavedListLinkSource;
use App\Enums\StructureCheckStatus;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\SavedLists\SavedListDiffReader;
use App\Services\SavedLists\SavedListDiffVerdict;
use App\Services\SavedLists\SavedListPlan;
use App\Services\SavedLists\SavedListPlanner;
use App\Services\SavedLists\SavedListVerdict;
use App\Services\SheetCheck\SheetRow;

/**
 * Turns the plan of a saved list, which decides who each row is and where it differs, into the report of the check.
 * Everything is read for all rows at once and nothing is written.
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
        $found = $this->differences->read($linked);
        $looks = $this->looks($plan->verdicts, $user);
        $cards = $this->cards($looks);

        $rows = [];
        foreach ($plan->verdicts as $at => $verdict) {
            $person = $verdict->personId === null ? null : ($people[$verdict->personId] ?? null);
            $rows[] = $this->row($verdict, $person, $found[$at] ?? [], $looks[$at] ?? null, $cards);
        }

        return new StructureCheckResult($plan->fileHash, $plan->file, $this->repeats->mark($rows), $cards);
    }

    /**
     * @param  list<SavedListDiffVerdict>  $differences
     * @param  array<string, mixed>|null  $look
     * @param  array<int, array<string, mixed>>  $cards
     */
    private function row(SavedListVerdict $verdict, ?Person $person, array $differences, ?array $look, array $cards): StructureCheckRowVerdict
    {
        $row = $verdict->row;
        $holder = $this->holder($look);
        $registryName = $person?->full_name ?? ($holder === null ? null : (string) $cards[$holder]['full_name']);
        $registryId = $person === null ? null : ($person->national_id ?? $person->national_id_raw);

        return new StructureCheckRowVerdict(
            row: $row,
            status: StructureCheckStatus::from(SavedListPlan::status($verdict)),
            idState: $this->identity->idState($row, $person !== null, $registryId, $verdict->reason, $holder !== null),
            nameState: $this->identity->nameState($row->name, $registryName),
            fields: $this->fields->read($row, $person, $differences),
            personId: $verdict->personId,
            registryName: $registryName,
            registryId: $registryId,
            reason: $verdict->reason,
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
     * @return array<int, array<string, mixed>> by the position of the rows that need a choice
     */
    private function looks(array $verdicts, User $user): array
    {
        $rows = [];
        foreach ($verdicts as $at => $verdict) {
            if (SavedListPlan::status($verdict) === StructureCheckStatus::NeedsChoice->value) {
                $rows[$at] = $verdict->row;
            }
        }

        return $this->planner->lookAtAll($rows, $user);
    }

    /**
     * @param  array<int, array<string, mixed>>  $looks
     * @return array<int, array<string, mixed>>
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

    /** @param  array<string, mixed>|null  $look */
    private function holder(?array $look): ?int
    {
        $holder = array_find($look['candidates'] ?? [], fn (array $candidate): bool => $candidate['holds_id']);

        return $holder['person_id'] ?? null;
    }
}
