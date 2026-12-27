<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Models\User;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Audit\AuditLogger;
use App\Services\SavedLists\SavedListDiffReader;
use App\Services\SavedLists\SavedListPersonWriter;
use App\Services\SavedLists\SavedListPlanner;
use App\Services\SavedLists\SavedListRepeatMatcher;
use App\Services\SheetCheck\SheetRow;
use Illuminate\Validation\ValidationException;

/**
 * Adds to the registry everybody of a list it lacks, in one go. The rows are matched again first, because the registry
 * may have changed since the save, and two rows of one new person add them once.
 */
class SavedListMissingService
{
    public function __construct(
        private readonly SavedListRepository $lists,
        private readonly SavedListPersonWriter $writer,
        private readonly SavedListPlanner $planner,
        private readonly SavedListRepeatMatcher $repeats,
        private readonly SavedListDiffReader $differences,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{added: int, linked: int, left: int} people added, rows tied to somebody already there, rows left
     *
     * @throws ValidationException while another write runs
     */
    public function addMissing(int $listId, User $user): array
    {
        $list = $this->lists->find($listId);

        return $this->writer->exclusively('list', fn (): array => $this->addRows($list, $user));
    }

    /** @return array{added: int, linked: int, left: int} */
    private function addRows(SavedList $list, User $user): array
    {
        $rows = $this->lists->rowsWaiting((int) $list->getKey(), SavedListWaitReason::NotInStructure)->values()->all();
        $read = array_map($this->planner->storedRow(...), $rows);
        $ties = [];
        $waits = [];
        $missing = [];

        foreach ($this->planner->match($read, $user) as $at => $verdict) {
            if ($verdict->personId !== null) {
                $ties[$at] = [$verdict->personId, $verdict->source];
            } elseif ($verdict->reason === SavedListWaitReason::NotInStructure) {
                $missing[$at] = $read[$at];
            } else {
                $waits[$at] = $verdict->reason;
            }
        }
        $found = count($ties);
        $added = $this->add($missing, $ties, $waits);

        $this->tie($rows, $read, $ties);
        $this->leave($rows, $waits);

        return $this->record($list, ['added' => $added, 'linked' => $found, 'left' => count($rows) - count($ties)]);
    }

    /**
     * @param  array<int, SheetRow>  $missing
     * @param  array<int, array{int, SavedListLinkSource|null}>  $ties
     * @param  array<int, SavedListWaitReason|null>  $waits
     * @return int the people that were added
     */
    private function add(array $missing, array &$ties, array &$waits): int
    {
        $tasks = $this->writer->orgTaskIds(array_values(array_map(fn (SheetRow $row): ?string => $row->taskText, $missing)));
        $added = [];

        foreach ($this->repeats->group($missing) as $at => $first) {
            if ($first === null) {
                $waits[$at] = SavedListWaitReason::RepeatedInFile;

                continue;
            }
            if ($first === $at) {
                $added[$at] = $this->addPerson($missing[$at], $tasks[(string) $missing[$at]->taskText] ?? null);
            }
            if ($added[$first] === null) {
                $waits[$at] = SavedListWaitReason::AddFailed;
            } else {
                $ties[$at] = [$added[$first], SavedListLinkSource::Added];
            }
        }

        return count(array_filter($added));
    }

    /** A person the registry refuses leaves only its own rows waiting. */
    private function addPerson(SheetRow $row, ?int $taskId): ?int
    {
        try {
            return (int) $this->writer->add($row, $taskId, true)->getKey();
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * One write for the rows of a person.
     *
     * @param  list<SavedListRow>  $rows
     * @param  list<SheetRow>  $read
     * @param  array<int, array{int, SavedListLinkSource|null}>  $ties
     */
    private function tie(array $rows, array $read, array $ties): void
    {
        $linked = [];
        foreach ($ties as $at => [$personId, $source]) {
            $linked[$at] = ['row' => $read[$at], 'person' => $personId, 'source' => $source];
        }

        $same = [];
        foreach ($this->differences->read($linked) as $at => $found) {
            [$personId, $source] = $ties[$at];
            $fields = array_column($found, 'field');
            $values = [
                'person_id' => $personId, 'link_source' => $source?->value, 'wait_reason' => null,
                'diff_fields' => $fields === [] ? null : $fields,
            ];
            $key = (string) json_encode($values);
            $same[$key] ??= [$values, []];
            $same[$key][1][] = (int) $rows[$at]->getKey();
        }
        foreach ($same as [$values, $ids]) {
            $this->lists->tieRows($ids, $values);
        }
    }

    /**
     * @param  list<SavedListRow>  $rows
     * @param  array<int, SavedListWaitReason|null>  $waits
     */
    private function leave(array $rows, array $waits): void
    {
        $same = [];
        foreach ($waits as $at => $reason) {
            $same[(string) $reason?->value][] = (int) $rows[$at]->getKey();
        }
        foreach ($same as $reason => $ids) {
            $this->lists->tieRows($ids, ['wait_reason' => $reason]);
        }
    }

    /**
     * Counts only: the audit never holds the name of a person.
     *
     * @param  array{added: int, linked: int, left: int}  $counts
     * @return array{added: int, linked: int, left: int}
     */
    private function record(SavedList $list, array $counts): array
    {
        $this->audit->event(AuditLogName::Person, AuditEvent::Updated, $list, ['action' => 'add_missing', ...$counts]);

        return $counts;
    }
}
