<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Models\SavedListRow;
use App\Models\User;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Import\CaseStudies\CaseImportLookups;
use App\Services\SavedLists\SavedListPersonWriter;
use App\Services\SavedLists\SavedListPlanner;
use App\Services\SavedLists\SavedListPresenter;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQueryClassifier;
use App\Services\SheetCheck\SheetNameMatcher;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One row of a saved list, settled by hand. Every change locks its row, and none of them writes on a person who is
 * already in the registry.
 */
class SavedListRowService
{
    private const SEARCH_PER_PAGE = 25;

    /** A person is added only under a name of at least two words. */
    private const MIN_NAME_WORDS = 2;

    public function __construct(
        private readonly SavedListRepository $lists,
        private readonly SavedListPersonWriter $writer,
        private readonly SavedListPlanner $planner,
        private readonly SavedListPresenter $presenter,
        private readonly PersonSearchService $people,
        private readonly SearchQueryClassifier $classifier,
        private readonly CaseImportLookups $lookups,
        private readonly SheetNameMatcher $names,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array<string, mixed> who the row may mean, and how it may be added */
    public function candidates(int $list, int $row, User $user): array
    {
        $stored = $this->lists->findRow($list, $row);
        $look = $this->planner->lookAt($this->planner->storedRow($stored), $user);
        $cards = $this->lists->personCards(array_column($look['candidates'], 'person_id'));

        return [
            ...$this->presenter->candidates($look, $cards),
            'add' => $this->addChoices($stored, $look, $cards),
        ];
    }

    /** @return array{results: list<array<string, mixed>>, hint: string|null} */
    public function search(int $list, int $row, string $q): array
    {
        $this->lists->findRow($list, $row);
        $query = $this->classifier->classify($q);
        // The search itself would list the whole registry for a text it cannot read.
        if ($query->type->isRejected()) {
            return ['results' => [], 'hint' => (string) __("persons.errors.{$query->type->value}")];
        }

        $found = $this->people->search(new PersonSearchCriteria(
            $query,
            new PersonSearchFilters,
            perPage: self::SEARCH_PER_PAGE,
        ));
        $ids = array_map(intval(...), array_column($found->items, 'id'));
        $cards = $this->lists->personCards($ids);

        return [
            'results' => array_map(fn (int $id): array => $this->presenter->card($cards[$id]), $ids),
            'hint' => $found->hint ?? $this->moreHint(count($ids), $found->total),
        ];
    }

    /** Somebody who is not told of the other matches takes the person for absent and adds a duplicate. */
    private function moreHint(int $shown, int $total): ?string
    {
        return $total > $shown
            ? (string) __('saved_lists.search.more', ['shown' => $shown, 'total' => number_format($total)])
            : null;
    }

    /** @throws ValidationException when the row is already tied or the person is gone */
    public function link(int $list, int $row, int $personId): void
    {
        $this->onRow($list, $row, function (SavedListRow $locked) use ($personId): void {
            $locked->wait_reason !== null || throw $this->refusal('row', 'row_linked');
            $this->lists->activePersonIds([$personId]) !== [] || throw $this->refusal('person_id', 'person_gone');

            $this->tie($locked, $personId, SavedListLinkSource::User);
            $this->record($locked, 'link', $personId);
        });
    }

    /**
     * @param  bool  $withId  false adds the person without the ID of the file, because somebody holds it
     *
     * @throws ValidationException when the row cannot be added this way, or another write is running
     */
    public function addPerson(int $list, int $row, bool $withId, bool $confirmed, User $user): void
    {
        $this->writer->exclusively('row', function () use ($list, $row, $withId, $confirmed, $user): void {
            $stored = $this->lists->findRow($list, $row);
            // Read outside the transaction: the finder passes over the whole registry and must not hold the row.
            $look = $this->planner->lookAt($this->planner->storedRow($stored), $user);

            $this->onRow($list, $row, function (SavedListRow $locked) use ($look, $withId, $confirmed): void {
                $blocked = $this->blocked($locked);
                $blocked === null || throw $this->refusal('row', $blocked);
                $this->assertIdChoice($look, $withId, $confirmed);

                $personId = $this->add($locked, $withId);
                $this->tie($locked, $personId, SavedListLinkSource::Added);
                $this->record($locked, 'add', $personId);
            });
        });
    }

    public function unlink(int $list, int $row): void
    {
        $this->onRow($list, $row, function (SavedListRow $locked): void {
            $personId = $locked->person_id;
            if ($personId === null) {
                return;
            }

            $this->lists->updateRow($locked, ['person_id' => null, 'link_source' => null, 'wait_reason' => SavedListWaitReason::Unlinked]);
            $this->record($locked, 'unlink', $personId);
        });
    }

    public function changeDate(int $list, int $row, ?string $date): void
    {
        $this->onRow($list, $row, function (SavedListRow $locked) use ($date): void {
            if ($locked->event_date?->format('Y-m-d') === $date) {
                return;
            }

            // A text without a date reads as «could not be read», so an emptied date takes the cell as written with it.
            $values = $date === null ? ['event_date' => null, 'event_date_text' => null] : ['event_date' => $date];
            $this->lists->updateRow($locked, $values);
            $this->record($locked, 'date', $locked->person_id);
        });
    }

    public function remove(int $list, int $row): void
    {
        $this->onRow($list, $row, function (SavedListRow $locked): void {
            $this->lists->deleteRow($locked);
            $this->record($locked, 'remove', $locked->person_id);
        });
    }

    /** @param  Closure(SavedListRow): void  $change */
    private function onRow(int $list, int $row, Closure $change): void
    {
        DB::transaction(fn () => $change($this->lists->lockRow($list, $row)));
    }

    private function tie(SavedListRow $row, int $personId, SavedListLinkSource $source): void
    {
        $this->lists->updateRow($row, ['person_id' => $personId, 'link_source' => $source, 'wait_reason' => null]);
    }

    /** @return string|null the error key when nobody can be added from this row */
    private function blocked(SavedListRow $row): ?string
    {
        return match (true) {
            $row->wait_reason === null => 'row_linked',
            count($this->names->words($row->search_name)) < self::MIN_NAME_WORDS,
            in_array('name', $row->cut_fields ?? [], true) => 'not_addable',
            default => null,
        };
    }

    /**
     * @param  array{candidates: list<array{person_id: int, holds_id: bool}>, outside: list<array{name: string|null, holds_id: bool}>}  $look
     * @param  array<int, array{full_name: string}>  $cards
     * @return array{with_id: bool, without_id: bool, holder: string|null, blocked: string|null}
     */
    private function addChoices(SavedListRow $row, array $look, array $cards): array
    {
        $blocked = $this->blocked($row);
        $registry = $this->holder($look['candidates']);
        $outside = $this->holder($look['outside']);

        return [
            'with_id' => $blocked === null && $registry === null,
            'without_id' => $blocked === null && ($registry !== null || $outside !== null),
            'holder' => $registry === null ? ($outside['name'] ?? null) : ($cards[$registry['person_id']]['full_name'] ?? null),
            'blocked' => $blocked === null ? null : (string) __("saved_lists.errors.{$blocked}"),
        ];
    }

    /**
     * An ID stays with whoever holds it in the registry, deleted or not. A new person goes without it only when
     * somebody holds it and the user has said so.
     *
     * @param  array{candidates: list<array{holds_id: bool}>, outside: list<array{holds_id: bool}>}  $look
     */
    private function assertIdChoice(array $look, bool $withId, bool $confirmed): void
    {
        $inRegistry = $this->holder($look['candidates']) !== null;

        if ($withId) {
            $inRegistry && throw $this->refusal('row', 'id_held');

            return;
        }

        // Nobody holds the ID any more: what the user was shown is out of date.
        $inRegistry || $this->holder($look['outside']) !== null || throw $this->refusal('row', 'row_stale');
        $confirmed || throw $this->refusal('row', 'confirm');
    }

    /**
     * @template T of array{holds_id: bool}
     *
     * @param  list<T>  $people
     * @return T|null the first who holds the ID of the row
     */
    private function holder(array $people): ?array
    {
        return array_find($people, fn (array $person): bool => $person['holds_id']);
    }

    private function add(SavedListRow $row, bool $withId): int
    {
        $governorateId = $this->lookups->resolve($row->governorate_text, null, null)['governorate_id'];
        $taskId = $this->writer->orgTaskIds([$row->task_text])[(string) $row->task_text] ?? null;

        try {
            return (int) $this->writer->add($row, $governorateId, $taskId, $withId)->getKey();
        } catch (ValidationException $e) {
            // The page shows the errors of the row, not those of the person form's fields.
            throw ValidationException::withMessages(['row' => $e->validator->errors()->first()]);
        }
    }

    /** Ids and the row number only: the audit never holds the name of a person. */
    private function record(SavedListRow $row, string $action, ?int $personId): void
    {
        $this->audit->event(AuditLogName::Person, AuditEvent::Updated, $this->lists->find($row->saved_list_id), [
            'action' => $action,
            'row' => $row->row_number,
            'person_id' => $personId,
        ]);
    }

    private function refusal(string $field, string $error): ValidationException
    {
        return ValidationException::withMessages([$field => __("saved_lists.errors.{$error}")]);
    }
}
