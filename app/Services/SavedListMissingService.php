<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Models\Person;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Models\User;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Audit\AuditLogger;
use App\Services\SavedLists\SavedListDiffReader;
use App\Services\SavedLists\SavedListDiffVerdict;
use App\Services\SavedLists\SavedListPersonWriter;
use App\Services\SavedLists\SavedListPlanner;
use App\Services\SavedLists\SavedListRepeatMatcher;
use App\Services\SheetCheck\SheetRow;
use Closure;
use Illuminate\Support\Facades\DB;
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

    /**
     * The audit is written even when the work stops half way: what was committed until then stays.
     *
     * @return array{added: int, linked: int, left: int}
     */
    private function addRows(SavedList $list, User $user): array
    {
        $rows = $this->lists->rowsWaiting((int) $list->getKey(), SavedListWaitReason::NotInStructure)->values()->all();
        $done = ['added' => 0, 'linked' => 0, 'left' => count($rows)];

        try {
            $this->settle($rows, $user, $done);
        } finally {
            $this->record($list, $done);
        }

        return $done;
    }

    /**
     * Rows that now mean somebody are tied at once, then the others are added person by person.
     *
     * @param  list<SavedListRow>  $rows
     * @param  array{added: int, linked: int, left: int}  $done
     */
    private function settle(array $rows, User $user, array &$done): void
    {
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
        $this->tie($rows, $read, $ties);
        $this->leave($rows, $waits);
        $done['linked'] = count($ties);
        $done['left'] -= count($ties);
        $this->add($rows, $missing, $done);
    }

    /**
     * @param  list<SavedListRow>  $rows
     * @param  array<int, SheetRow>  $missing
     * @param  array{added: int, linked: int, left: int}  $done
     */
    private function add(array $rows, array $missing, array &$done): void
    {
        $tasks = $this->writer->orgTaskIds(array_values(array_map(fn (SheetRow $row): ?string => $row->taskText, $missing)));
        $compare = $this->differences->comparer($tasks);
        $people = [];
        $waits = [];

        foreach ($this->repeats->group($missing) as $at => $first) {
            if ($first === null) {
                $waits[$at] = SavedListWaitReason::RepeatedInFile;
            } else {
                $people[$first][$at] = $missing[$at];
            }
        }
        foreach ($people as $first => $same) {
            if ($this->addPerson($rows, $same, $tasks[(string) $missing[$first]->taskText] ?? null, $compare)) {
                $done['added']++;
                $done['left'] -= count($same);
            } else {
                $waits += array_fill_keys(array_keys($same), SavedListWaitReason::AddFailed);
            }
        }
        $this->leave($rows, $waits);
    }

    /**
     * The person and their rows are stored together. A person the registry refuses leaves only their own rows waiting.
     *
     * @param  list<SavedListRow>  $rows
     * @param  non-empty-array<int, SheetRow>  $same  the rows of one new person, the first of them first
     * @param  Closure(SheetRow, Person, SavedListLinkSource|null): list<SavedListDiffVerdict>  $compare
     */
    private function addPerson(array $rows, array $same, ?int $taskId, Closure $compare): bool
    {
        try {
            DB::transaction(function () use ($rows, $same, $taskId, $compare): void {
                $person = $this->writer->add($same[array_key_first($same)], $taskId, true);
                $found = [];
                foreach ($same as $at => $row) {
                    $source = SavedListLinkSource::Added;
                    $found[$at] = [(int) $person->getKey(), $source, $compare($row, $person, $source)];
                }
                $this->store($rows, $found);
            });

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    /**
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

        $found = [];
        foreach ($this->differences->read($linked) as $at => $differences) {
            $found[$at] = [...$ties[$at], $differences];
        }
        $this->store($rows, $found);
    }

    /**
     * One write for the rows that get the same values.
     *
     * @param  list<SavedListRow>  $rows
     * @param  array<int, array{int, SavedListLinkSource|null, list<SavedListDiffVerdict>}>  $found
     */
    private function store(array $rows, array $found): void
    {
        $same = [];
        foreach ($found as $at => [$personId, $source, $differences]) {
            $fields = array_column($differences, 'field');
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
     */
    private function record(SavedList $list, array $counts): void
    {
        $this->audit->event(AuditLogName::Person, AuditEvent::Updated, $list, ['action' => 'add_missing', ...$counts]);
    }
}
