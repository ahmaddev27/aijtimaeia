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
use App\Services\SavedLists\SavedListDiffReader;
use App\Services\SavedLists\SavedListPersonWriter;
use App\Services\SavedLists\SavedListPlan;
use App\Services\SavedLists\SavedListPlanner;
use App\Services\SavedLists\SavedListPresenter;
use App\Services\SavedLists\SavedListVerdict;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQueryClassifier;
use App\Services\SheetCheck\SheetCellParser;
use App\Services\SheetCheck\SheetNameMatcher;
use App\Services\SheetCheck\SheetRow;
use App\Support\ArabicNormalizer;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One row of a saved list, worked on by hand. Every change locks its row, and none of them writes on a person who is
 * already in the registry: SavedListDifferenceService does that.
 */
class SavedListRowService
{
    private const SEARCH_PER_PAGE = 25;

    /** A person is added only under a name of at least two words. */
    private const MIN_NAME_WORDS = 2;

    /** The values of a row that the file wrote as text and the user may correct. */
    private const TEXTS = [
        'name', 'national_id_text', 'phone_text', 'phone_secondary_text', 'governorate_text', 'sector_text',
        'region_text', 'task_text', 'gender_text',
    ];

    public function __construct(
        private readonly SavedListRepository $lists,
        private readonly SavedListPersonWriter $writer,
        private readonly SavedListPlanner $planner,
        private readonly SavedListPresenter $presenter,
        private readonly PersonSearchService $people,
        private readonly SearchQueryClassifier $classifier,
        private readonly SavedListDiffReader $differences,
        private readonly SheetCellParser $cells,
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

            $this->lists->updateRow($locked, [
                'person_id' => null, 'link_source' => null, 'wait_reason' => SavedListWaitReason::Unlinked, 'diff_fields' => null,
            ]);
            $this->record($locked, 'unlink', $personId);
        });
    }

    /**
     * Corrects what the file wrote. A row that waits is matched again, except one the user unlinked by hand. So is one
     * whose name changes while only the name or the phone tied it. Any other linked one is compared with its person.
     *
     * @param  array<string, string|null>  $values  the texts of TEXTS and event_date, null for empty
     */
    public function edit(int $list, int $row, array $values, User $user): void
    {
        $stored = $this->lists->findRow($list, $row);
        $changes = $this->changes($stored, $values);
        if ($changes === []) {
            return;
        }

        $read = $this->planner->storedRow((clone $stored)->fill($changes));
        // Read outside the transaction, like the candidates of a row.
        $renamed = array_key_exists('name', $changes);
        $matched = $this->needsMatch($stored, $renamed) ? $this->planner->match([$read], $user)[0] : null;

        $this->onRow($list, $row, function (SavedListRow $locked) use ($changes, $read, $matched, $renamed): void {
            $found = $matched !== null && $this->needsMatch($locked, $renamed) ? $matched : null;
            $this->lists->updateRow($locked, $changes + $this->outcome($locked, $read, $found));
            $this->record($locked, 'edit', $locked->person_id);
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
        $read = $this->planner->storedRow($row);
        $this->lists->updateRow($row, [
            'person_id' => $personId,
            'link_source' => $source,
            'wait_reason' => null,
            'diff_fields' => $this->differing($read, $personId, $source),
        ]);
    }

    /** @return list<string>|null */
    private function differing(SheetRow $read, int $personId, ?SavedListLinkSource $source): ?array
    {
        $fields = array_column($this->differences->ofRow($read, $personId, $source), 'field');

        return $fields === [] ? null : $fields;
    }

    private function needsMatch(SavedListRow $row, bool $renamed): bool
    {
        if ($row->person_id === null) {
            return $row->wait_reason !== SavedListWaitReason::Unlinked;
        }

        return $renamed && in_array($row->link_source, [SavedListLinkSource::Name, SavedListLinkSource::Phone], true);
    }

    /**
     * What the corrected values change about the row's place. Without a new match a linked row keeps its person: what
     * the user did while the registry was read stands.
     *
     * @return array<string, mixed>
     */
    private function outcome(SavedListRow $locked, SheetRow $read, ?SavedListVerdict $matched): array
    {
        if ($matched === null) {
            return $locked->person_id === null
                ? []
                : ['diff_fields' => $this->differing($read, $locked->person_id, $locked->link_source)];
        }
        if ($matched->personId === null) {
            return ['person_id' => null, 'link_source' => null, 'wait_reason' => $matched->reason, 'diff_fields' => null];
        }

        return [
            'person_id' => $matched->personId,
            'link_source' => $matched->source,
            'wait_reason' => null,
            'diff_fields' => $this->differing($read, $matched->personId, $matched->source),
        ];
    }

    /**
     * The columns that really change, with those that are worked out from them.
     *
     * @param  array<string, string|null>  $values
     * @return array<string, mixed>
     */
    private function changes(SavedListRow $row, array $values): array
    {
        $changes = [];
        foreach (self::TEXTS as $column) {
            if ($values[$column] !== $row->getAttribute($column)) {
                $changes[$column] = $values[$column];
            }
        }
        if (array_key_exists('name', $changes)) {
            $changes['search_name'] = mb_substr(ArabicNormalizer::forSearch($changes['name']), 0, SavedListPlan::LENGTHS['search_name']);
        }
        if (array_key_exists('national_id_text', $changes)) {
            $changes['national_id'] = $this->cells->id($changes['national_id_text'])['id'];
        }

        return $changes + $this->dateChange($row, $values['event_date']) + $this->cutChange($row, $changes);
    }

    /**
     * A text without a date reads as «could not be read», so an emptied date takes the cell as written with it.
     *
     * @return array<string, string|null>
     */
    private function dateChange(SavedListRow $row, ?string $date): array
    {
        if ($row->event_date?->format('Y-m-d') === $date) {
            return [];
        }

        return $date === null ? ['event_date' => null, 'event_date_text' => null] : ['event_date' => $date];
    }

    /**
     * A corrected value is whole again.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, list<string>|null>
     */
    private function cutChange(SavedListRow $row, array $changes): array
    {
        $cut = $row->cut_fields ?? [];
        $left = array_values(array_diff($cut, array_keys($changes)));

        return $left === $cut ? [] : ['cut_fields' => $left === [] ? null : $left];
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
        $taskId = $this->writer->orgTaskIds([$row->task_text])[(string) $row->task_text] ?? null;

        try {
            return (int) $this->writer->add($this->planner->storedRow($row), $taskId, $withId)->getKey();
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
