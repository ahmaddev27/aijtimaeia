<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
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
 * refuses it when the answer is no longer the one the user saw. Neither writes anything to the registry.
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
    public function preview(string $path, SheetCheckOptions $options, User $user): array
    {
        $plan = $this->plan($path, $options, $user);
        $ids = array_filter(array_map(fn (SavedListVerdict $verdict): ?int => $verdict->personId, $this->presenter->linkedSample($plan)));

        return $this->presenter->preview(
            $plan,
            $this->lists->personCards(array_values(array_unique($ids))),
            $this->lists->fileOf($plan->fileHash, $plan->file->sheet)?->savedList,
        );
    }

    /**
     * The list and its audit entry are stored together or not at all. A taken name or sheet is told
     * before a stale token, because a list saved a moment ago changes both and only the first one explains it.
     *
     * @throws ValidationException when the file, the name or the token is refused, or another write is running
     */
    public function save(string $path, string $name, SheetCheckOptions $options, string $token, string $fileName, User $user): SavedList
    {
        return $this->writer->exclusively('save', function () use ($path, $name, $options, $token, $fileName, $user): SavedList {
            $plan = $this->plan($path, $options, $user);
            $this->assertHasRows($plan);
            $key = $this->savedLists->freeNameKey($name);
            $this->assertSheetUnused($plan);
            hash_equals($plan->token, $token) || throw $this->refusal('token', 'stale');

            $list = ['name' => trim($name), 'name_key' => $key, 'created_by' => $user->getKey()];

            return $this->store($plan, $list, $fileName);
        });
    }

    private function plan(string $path, SheetCheckOptions $options, User $user): SavedListPlan
    {
        try {
            return $this->planner->plan($path, $options, $user);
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

    /** @return list<array<string, mixed>> */
    private function rows(SavedListPlan $plan, int $listId, int $fileId): array
    {
        $linked = array_filter(array_map(fn (SavedListVerdict $verdict): ?int => $verdict->personId, $plan->verdicts));
        // Somebody may have been deleted since the plan was worked out.
        $active = array_flip($this->lists->activePersonIds(array_values(array_unique($linked))));

        return array_map(fn (SavedListVerdict $verdict): array => [
            ...$this->planner->cut($verdict->row),
            'saved_list_id' => $listId,
            'saved_list_file_id' => $fileId,
            ...$this->tie($verdict, $active),
        ], $plan->verdicts);
    }

    /**
     * @param  array<int, int>  $active  the linked people who are still there, as keys
     * @return array{person_id: int|null, link_source: string|null, wait_reason: string|null, diff_fields: list<string>|null}
     */
    private function tie(SavedListVerdict $verdict, array $active): array
    {
        if ($verdict->outcome === SavedListVerdict::LINK && isset($active[$verdict->personId])) {
            return [
                'person_id' => $verdict->personId,
                'link_source' => $verdict->source?->value,
                'wait_reason' => null,
                'diff_fields' => $verdict->diff === [] ? null : $verdict->diff,
            ];
        }
        $reason = $verdict->outcome === SavedListVerdict::LINK ? SavedListWaitReason::IdDeleted : $verdict->reason;

        return ['person_id' => null, 'link_source' => null, 'wait_reason' => $reason?->value, 'diff_fields' => null];
    }

    /** Counts only, as they were stored: the audit never holds the name of a person. */
    private function record(SavedList $list, int $ignored): void
    {
        $counts = $this->lists->counts((int) $list->getKey());
        unset($counts['people']);

        $this->audit->event(AuditLogName::Person, AuditEvent::Imported, $list, [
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
