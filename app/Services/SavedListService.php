<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\Permission;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Models\User;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Export\Definitions\SavedListExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Services\Export\PreparedExport;
use App\Services\SavedLists\SavedListAidReader;
use App\Services\SavedLists\SavedListPresenter;
use App\Support\ArabicNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The saved lists as a whole: the pages that read them, their names, their removal and their download. */
class SavedListService
{
    /** The size of the `name_key` column; normalising can make a name longer. */
    private const NAME_KEY_LENGTH = 150;

    public function __construct(
        private readonly SavedListRepository $lists,
        private readonly SavedListPresenter $presenter,
        private readonly SavedListAidReader $aid,
        private readonly ExportManager $exports,
        private readonly SavedListExport $definition,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int} */
    public function index(int $perPage): array
    {
        $page = $this->lists->paginate($perPage);

        return $this->shape($page, array_map(fn (SavedList $list): array => $this->presenter->listItem($list, [
            'rows' => (int) $list->rows_count,
            'people' => (int) $list->people_count,
            'differs' => (int) $list->differs_count,
            'missing' => (int) $list->missing_count,
            'choose' => (int) $list->choose_count,
        ]), $page->items()));
    }

    /**
     * @param  array{q: string|null, status: string|null, aid: string|null, per_page: int}  $filters  aid only from a user who may see it
     * @return array<string, mixed> the props of the list's page
     */
    public function show(int $id, array $filters, User $user): array
    {
        $list = $this->lists->find($id);
        $counts = $this->lists->counts($id);

        return [
            'list' => [
                ...$this->presenter->listItem($list, $counts),
                'ignored_count' => (int) $list->files->sum('ignored_count'),
            ],
            'counts' => $counts,
            'filters' => $filters,
            'rows' => $this->rows($id, $filters, $user),
            'can' => $this->abilities($user),
        ];
    }

    public function rename(int $id, string $name): void
    {
        $list = $this->lists->find($id);
        $old = $list->name;
        $name = trim($name);
        $key = $this->freeNameKey($name, $id);

        try {
            DB::transaction(function () use ($list, $old, $name, $key): void {
                $this->lists->rename($list, $name, $key);
                $this->audit->updated(AuditLogName::Person, $list, ['name' => $old], ['name' => $name]);
            });
        } catch (UniqueConstraintViolationException $e) {
            str_contains($e->getMessage(), 'uq_saved_lists_name') || throw $e;

            throw $this->nameError('name_taken');
        }
    }

    /**
     * Two names that differ only in spelling are one name.
     *
     * @return string the value of `name_key`
     *
     * @throws ValidationException on `name` when it is empty or another list has it
     */
    public function freeNameKey(string $name, ?int $exceptId = null): string
    {
        $key = mb_substr(ArabicNormalizer::forSearch($name), 0, self::NAME_KEY_LENGTH);
        $key !== '' || throw $this->nameError('name_invalid');
        $this->lists->nameTaken($key, $exceptId) && throw $this->nameError('name_taken');

        return $key;
    }

    /** The list and its rows go; the people added from it stay, with their own audit entries. */
    public function delete(int $id): void
    {
        $list = $this->lists->find($id);

        DB::transaction(function () use ($list, $id): void {
            $counts = $this->lists->counts($id);
            unset($counts['people']);
            $this->lists->delete($list);
            $this->audit->event(AuditLogName::Person, AuditEvent::Deleted, $list, $counts);
        });
    }

    /** Every row of the list, whatever the screen is filtered by; the export writes its own audit entry. */
    public function export(int $id, User $user): PreparedExport
    {
        $this->lists->find($id);

        return $this->exports->prepare($this->definition, ExportFormat::Xlsx, SavedListExport::forList($id), ExportActor::fromUser($user));
    }

    /**
     * @param  array{q: string|null, status: string|null, aid: string|null, per_page: int}  $filters
     * @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int}
     */
    private function rows(int $id, array $filters, User $user): array
    {
        $only = $this->aidRowIds($id, $filters['aid'], $user);
        $page = $this->lists->paginateRows($id, $filters['q'], $filters['status'], $only, $filters['per_page']);
        $aid = $this->pageAid($page->items(), $user);

        return $this->shape($page, array_map(
            fn (SavedListRow $row): array => $this->presenter->row($row, $aid[$row->person_id ?? 0] ?? null),
            $page->items(),
        ));
    }

    /**
     * @param  LengthAwarePaginator<int, covariant Model>  $page
     * @param  array<int, array<string, mixed>>  $items
     * @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int}
     */
    private function shape(LengthAwarePaginator $page, array $items): array
    {
        return [
            'data' => array_values($items),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }

    /**
     * @param  array<int, SavedListRow>  $rows
     * @return array<int, array{count: int, last_date: string|null, hidden: bool}> nothing for a user who may not see aid
     */
    private function pageAid(array $rows, User $user): array
    {
        if (! $user->can(Permission::CaseStudiesView->value)) {
            return [];
        }

        $people = array_filter(array_map(fn (SavedListRow $row): ?int => $row->person_id, $rows));

        return $this->aid->summaries(array_values(array_unique($people)), $user);
    }

    /**
     * The aid is not a column of the rows, so the filter works out who received and keeps their rows. A payment the
     * user may not see still counts as received.
     *
     * @return list<int>|null null without the filter
     */
    private function aidRowIds(int $id, ?string $filter, User $user): ?array
    {
        if ($filter === null) {
            return null;
        }

        $linked = $this->lists->linkedPeople($id);
        $aid = $this->aid->summaries(array_values(array_unique($linked)), $user);
        $received = $filter === 'received';

        return array_keys(array_filter(
            $linked,
            fn (int $person): bool => ($aid[$person]['count'] > 0 || $aid[$person]['hidden']) === $received,
        ));
    }

    /** @return array{manage: bool, remove: bool, export: bool, aid: bool} */
    private function abilities(User $user): array
    {
        $manages = $user->can(Permission::SavedListsManage->value);

        return [
            'manage' => $manages && $user->can(Permission::PersonsCreate->value) && $user->can(Permission::PersonsUpdate->value),
            'remove' => $manages && $user->can(Permission::PersonsDelete->value),
            'export' => $user->can(Permission::PersonsExport->value),
            'aid' => $user->can(Permission::CaseStudiesView->value),
        ];
    }

    private function nameError(string $error): ValidationException
    {
        return ValidationException::withMessages(['name' => __("saved_lists.errors.{$error}")]);
    }
}
