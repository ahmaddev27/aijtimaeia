<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\SavedListKind;
use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Models\SavedList;
use App\Models\User;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Audit\AuditLogger;
use App\Services\SavedLists\SavedListPersonWriter;
use App\Services\SavedLists\SavedListPlan;
use App\Services\SavedLists\SavedListPlanner;
use App\Services\SavedLists\SavedListPresenter;
use App\Services\SavedLists\SavedListVerdict;
use App\Services\SheetCheck\SheetCheckException;
use App\Services\SheetCheck\SheetCheckOptions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A file becomes a saved list in two steps: the preview writes nothing, and the save works the same plan out again and
 * refuses it when the answer is no longer the one the user saw.
 */
class SavedListImportService
{
    public function __construct(
        private readonly SavedListPlanner $planner,
        private readonly SavedListRepository $lists,
        private readonly SavedListPersonWriter $writer,
        private readonly SavedListService $savedLists,
        private readonly SavedListPresenter $presenter,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException on `file` when it cannot be read
     */
    public function preview(string $path, SavedListKind $kind, SheetCheckOptions $options, User $user): array
    {
        $plan = $this->plan($path, $kind, $options, $user);
        $ids = array_filter(array_map(fn (SavedListVerdict $verdict): ?int => $verdict->personId, $this->presenter->linkedSample($plan)));

        return $this->presenter->preview(
            $plan,
            $this->lists->personCards(array_values(array_unique($ids))),
            $this->lists->fileOf($plan->fileHash, $plan->file->sheet)?->savedList,
        );
    }

    /**
     * The list, its new people and its audit entry are stored together or not at all. A taken name or sheet is told
     * before a stale token, because a list saved a moment ago changes both and only the first one explains it.
     *
     * @throws ValidationException when the file, the name or the token is refused, or another write is running
     */
    public function save(string $path, string $name, SavedListKind $kind, SheetCheckOptions $options, string $token, string $fileName, User $user): SavedList
    {
        return $this->writer->exclusively('save', function () use ($path, $name, $kind, $options, $token, $fileName, $user): SavedList {
            $plan = $this->plan($path, $kind, $options, $user);
            $this->assertHasRows($plan);
            $key = $this->savedLists->freeNameKey($name);
            $this->assertSheetUnused($plan);
            hash_equals($plan->token, $token) || throw $this->refusal('token', 'stale');

            $list = ['name' => trim($name), 'name_key' => $key, 'kind' => $kind, 'created_by' => $user->getKey()];

            return $this->store($plan, $list, $fileName);
        });
    }

    private function plan(string $path, SavedListKind $kind, SheetCheckOptions $options, User $user): SavedListPlan
    {
        try {
            return $this->planner->plan($path, $kind, $options, $user);
        } catch (SheetCheckException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
    }

    private function assertHasRows(SavedListPlan $plan): void
    {
        $plan->file->columns->usable() || throw $this->refusal('file', 'needs_columns');
        $plan->verdicts !== [] || throw $this->refusal('file', 'no_rows');
    }

    private function assertSheetUnused(SavedListPlan $plan): void
    {
        $saved = $this->lists->fileOf($plan->fileHash, $plan->file->sheet);

        $saved === null || throw $this->refusal('file', 'already_saved', ['name' => (string) $saved->savedList?->name]);
    }

    /** @param  array<string, mixed>  $attributes  of the list */
    private function store(SavedListPlan $plan, array $attributes, string $fileName): SavedList
    {
        try {
            return DB::transaction(function () use ($plan, $attributes, $fileName): SavedList {
                $list = $this->lists->create($attributes);
                $file = $this->lists->addFile($list, [
                    'file_sha256' => $plan->fileHash,
                    'sheet_index' => $plan->file->sheet,
                    'file_name' => mb_substr($fileName, 0, 190),
                    'rows_count' => count($plan->verdicts),
                    'ignored_count' => $plan->file->ignoredCount,
                    'created_by' => $attributes['created_by'],
                ]);
                $this->lists->insertRows($this->rows($plan, (int) $list->getKey(), (int) $file->getKey()));
                $this->record($list, $plan->file->ignoredCount);

                return $list;
            });
        } catch (UniqueConstraintViolationException $e) {
            // A rename does not take the write lock, so the name can be taken between the check and the insert.
            str_contains($e->getMessage(), 'uq_saved_lists_name') && throw $this->refusal('name', 'name_taken');
            if (str_contains($e->getMessage(), 'uq_saved_list_files_sheet')) {
                $this->assertSheetUnused($plan);
            }

            throw $e;
        }
    }

    /**
     * Adds the new people first, so that every row is written once and already tied.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(SavedListPlan $plan, int $listId, int $fileId): array
    {
        $added = $this->addPeople($plan->verdicts);
        $linked = array_filter(array_map(fn (SavedListVerdict $verdict): ?int => $verdict->outcome === SavedListVerdict::LINK ? $verdict->personId : null, $plan->verdicts));
        // Somebody may have been deleted since the plan was worked out.
        $active = array_flip($this->lists->activePersonIds(array_values(array_unique($linked))));

        return array_map(fn (SavedListVerdict $verdict): array => [
            ...$this->planner->cut($verdict->row),
            'saved_list_id' => $listId,
            'saved_list_file_id' => $fileId,
            ...$this->tie($verdict, $added, $active),
        ], $plan->verdicts);
    }

    /**
     * A person the registry refuses leaves only its own row waiting: PersonService::create() rolls back to its own
     * savepoint, and the refusal of a deleted person's ID is a ValidationException too.
     *
     * @param  list<SavedListVerdict>  $verdicts
     * @return array<int, int|null> Excel row => the new person, null when it could not be added
     */
    private function addPeople(array $verdicts): array
    {
        $new = array_filter($verdicts, fn (SavedListVerdict $verdict): bool => $verdict->outcome === SavedListVerdict::ADD);
        $tasks = $this->writer->orgTaskIds(array_values(array_map(fn (SavedListVerdict $verdict): ?string => $verdict->row->taskText, $new)));

        $added = [];
        foreach ($new as $verdict) {
            $row = $verdict->row;
            try {
                $added[$row->row] = (int) $this->writer->add($row, $row->governorateId, $tasks[(string) $row->taskText] ?? null, true)->getKey();
            } catch (ValidationException) {
                $added[$row->row] = null;
            }
        }

        return $added;
    }

    /**
     * @param  array<int, int|null>  $added
     * @param  array<int, int>  $active  the linked people who are still there, as keys
     * @return array{person_id: int|null, link_source: string|null, wait_reason: string|null}
     */
    private function tie(SavedListVerdict $verdict, array $added, array $active): array
    {
        [$personId, $source, $reason] = match ($verdict->outcome) {
            SavedListVerdict::LINK => isset($active[$verdict->personId])
                ? [$verdict->personId, $verdict->source, null]
                : [null, null, SavedListWaitReason::IdDeleted],
            SavedListVerdict::ADD => isset($added[$verdict->row->row])
                ? [$added[$verdict->row->row], SavedListLinkSource::Added, null]
                : [null, null, SavedListWaitReason::AddFailed],
            SavedListVerdict::SAME => isset($added[$verdict->sameAsRow])
                ? [$added[$verdict->sameAsRow], SavedListLinkSource::Id, null]
                : [null, null, SavedListWaitReason::RepeatedInFile],
            default => [null, null, $verdict->reason],
        };

        return ['person_id' => $personId, 'link_source' => $source?->value, 'wait_reason' => $reason?->value];
    }

    /** Counts only, as they were stored: the audit never holds the name of a person. */
    private function record(SavedList $list, int $ignored): void
    {
        $counts = $this->lists->counts((int) $list->getKey());
        unset($counts['people']);

        $this->audit->event(AuditLogName::Person, AuditEvent::Imported, $list, [
            'kind' => $list->kind->label(),
            ...$counts,
            'ignored' => $ignored,
        ]);
    }

    /** @param  array<string, string>  $replace */
    private function refusal(string $field, string $error, array $replace = []): ValidationException
    {
        return ValidationException::withMessages([$field => __("saved_lists.errors.{$error}", $replace)]);
    }
}
