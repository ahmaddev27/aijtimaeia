<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\SavedListLinkSource;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Audit\AuditLogger;
use App\Services\SavedLists\SavedListDiffReader;
use App\Services\SavedLists\SavedListDiffVerdict;
use App\Services\SavedLists\SavedListPersonWriter;
use App\Services\SavedLists\SavedListPlanner;
use App\Services\SavedLists\SavedListPresenter;
use App\Services\SheetCheck\SheetRow;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Settles where a list and the registry differ: the file's value is adopted through PersonService, one person at a
 * time, or the registry's is kept. A settled row differs no longer.
 */
class SavedListDifferenceService
{
    public function __construct(
        private readonly SavedListRepository $lists,
        private readonly SavedListPersonWriter $writer,
        private readonly SavedListPlanner $planner,
        private readonly SavedListDiffReader $reader,
        private readonly SavedListPresenter $presenter,
        private readonly PersonService $people,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{fields: list<array<string, string|bool|null>>} as the person is now */
    public function differences(int $list, int $row): array
    {
        return $this->presenter->differences(...$this->live($this->lists->findRow($list, $row)));
    }

    /**
     * @param  list<string>  $apply  the fields to adopt from the file; none keeps the registry's values
     *
     * @throws ValidationException when the row is not linked or a field can no longer be adopted
     */
    public function settle(int $list, int $row, array $apply): void
    {
        DB::transaction(function () use ($list, $row, $apply): void {
            $locked = $this->lists->lockRow($list, $row);
            $personId = $locked->person_id ?? throw $this->refusal('row_not_linked');
            if ($apply !== []) {
                $this->adopt($personId, $this->chosen($this->live($locked), $apply));
            }

            $this->lists->updateRow($locked, ['diff_fields' => null]);
            $this->record($this->lists->find($list), [
                'action' => $apply === [] ? 'keep' : 'apply', 'row' => $locked->row_number, 'person_id' => $personId,
            ]);
        });
    }

    /**
     * Keeps the registry's values on every row.
     *
     * @return array{count: int} the rows that no longer differ
     */
    public function keepAll(int $listId): array
    {
        $list = $this->lists->find($listId);

        return $this->writer->exclusively('list', fn (): array => DB::transaction(function () use ($list, $listId): array {
            $count = $this->lists->clearDifferences($listId);
            $this->record($list, ['action' => 'keep_all', 'rows' => $count]);

            return ['count' => $count];
        }));
    }

    /**
     * Takes from the file only what the registry lacks.
     *
     * @return array{changed: int, left: int} the people that were completed and the rows that still differ
     */
    public function fillAll(int $listId): array
    {
        $list = $this->lists->find($listId);

        return $this->writer->exclusively('list', function () use ($list, $listId): array {
            $rows = $this->lists->differingRows($listId);
            $read = $rows->map(fn (SavedListRow $row): SheetRow => $this->planner->storedRow($row))->all();
            $done = ['changed' => $this->fill($rows, $read), 'left' => $this->compareAgain($rows, $read)];
            $this->record($list, ['action' => 'fill', 'completed' => $done['changed'], 'left' => $done['left']]);

            return $done;
        });
    }

    /** @return list<SavedListDiffVerdict> none for a row without a person */
    private function live(SavedListRow $row): array
    {
        return $row->person_id === null
            ? []
            : $this->reader->ofRow($this->planner->storedRow($row), $row->person_id, $row->link_source);
    }

    /**
     * @param  list<SavedListDiffVerdict>  $found
     * @param  list<string>  $apply
     * @return array<string, mixed>
     */
    private function chosen(array $found, array $apply): array
    {
        $chosen = array_filter($found, fn (SavedListDiffVerdict $one): bool => $one->canApply() && in_array($one->field, $apply, true));
        // The person or the row changed since the user was shown the differences.
        count($chosen) === count($apply) || throw $this->refusal('row_stale');

        return array_merge(...array_values(array_map(fn (SavedListDiffVerdict $one): array => $one->attributes, $chosen)));
    }

    /** @param  array<string, mixed>  $attributes */
    private function adopt(int $personId, array $attributes): void
    {
        try {
            $this->people->update($this->people->find($personId), $attributes);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['row' => $e->validator->errors()->first()]);
        }
    }

    /**
     * @param  Collection<int, SavedListRow>  $rows
     * @param  array<int, SheetRow>  $read
     * @return int the people that were completed
     */
    private function fill(Collection $rows, array $read): int
    {
        $wanted = [];
        foreach ($this->reader->read($this->linked($rows, $read)) as $at => $found) {
            $personId = (int) $rows[$at]->person_id;
            foreach ($found as $one) {
                if ($one->structure === null && $one->canApply()) {
                    $wanted[$personId] = ($wanted[$personId] ?? []) + $one->attributes;
                }
            }
        }
        $filled = array_filter(array_map($this->complete(...), array_keys($wanted), $wanted));

        return count($filled);
    }

    /**
     * A value the registry refuses leaves only itself out.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function complete(int $personId, array $attributes): bool
    {
        try {
            $this->people->update($this->people->find($personId), $attributes);

            return true;
        } catch (ValidationException $e) {
            $refused = array_keys($e->errors());
            // The hierarchy is refused under the governorate, whichever level does not fit.
            in_array('governorate_id', $refused, true) && array_push($refused, 'sector_id', 'region_id');
            $rest = array_diff_key($attributes, array_flip($refused));

            return count($rest) < count($attributes) && $rest !== [] && $this->complete($personId, $rest);
        }
    }

    /**
     * @param  Collection<int, SavedListRow>  $rows
     * @param  array<int, SheetRow>  $read
     * @return int the rows that still differ
     */
    private function compareAgain(Collection $rows, array $read): int
    {
        $same = [];
        foreach ($this->reader->read($this->linked($rows, $read)) as $at => $found) {
            $same[implode(',', array_column($found, 'field'))][] = (int) $rows[$at]->getKey();
        }
        foreach ($same as $fields => $ids) {
            $this->lists->setDifferences($ids, $fields === '' ? null : explode(',', (string) $fields));
        }

        return $rows->count() - count($same[''] ?? []);
    }

    /**
     * @param  Collection<int, SavedListRow>  $rows
     * @param  array<int, SheetRow>  $read
     * @return array<int, array{row: SheetRow, person: int, source: SavedListLinkSource|null}>
     */
    private function linked(Collection $rows, array $read): array
    {
        $linked = [];
        foreach ($rows as $at => $row) {
            if ($row->person_id !== null) {
                $linked[$at] = ['row' => $read[$at], 'person' => $row->person_id, 'source' => $row->link_source];
            }
        }

        return $linked;
    }

    /**
     * Counts, ids and row numbers only: the audit never holds the name or the data of a person.
     *
     * @param  array<string, int|string>  $properties
     */
    private function record(SavedList $list, array $properties): void
    {
        $this->audit->event(AuditLogName::Person, AuditEvent::Updated, $list, $properties);
    }

    private function refusal(string $error): ValidationException
    {
        return ValidationException::withMessages(['row' => __("saved_lists.errors.{$error}")]);
    }
}
