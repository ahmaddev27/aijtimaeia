<?php

namespace App\Services\CaseStudies;

use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyEditRepository;
use App\Support\DataVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes several studies at once, all or none: the rows are locked together in id order (so two bulk deletes never
 * wait on each other in a circle), each is checked and deleted by CaseStudyDeletionService under that lock with the
 * same rules as a single delete, and the first refusal of any row rolls the whole batch back. One reason is saved
 * with every disbursed study, one audit entry is written per study and the data version is bumped once.
 */
class BulkCaseStudyDeletionService
{
    /** One request deletes at most this many studies: it bounds the rows one transaction locks and writes. */
    public const MAX_STUDIES = 200;

    public function __construct(
        private readonly CaseStudyEditRepository $studies,
        private readonly CaseStudyDeletionService $deletion,
        private readonly CaseStudyPresenter $presenter,
    ) {}

    /**
     * @param  list<int>  $ids
     * @return int how many studies were deleted
     *
     * @throws ValidationException nothing was deleted: the error names each refused study
     */
    public function delete(array $ids, User $actor, ?string $reason): int
    {
        $ids = array_values(array_unique($ids));

        return DB::transaction(function () use ($ids, $actor, $reason): int {
            $locked = $this->studies->lockByIds($ids);
            $refusals = $this->refusals($ids, $locked, $actor, $reason);

            if ($refusals !== []) {
                throw ValidationException::withMessages($refusals);
            }

            DataVersion::bumpAfterCommit();

            return $locked->count();
        });
    }

    /**
     * Tries every study, so the answer names all the refused ones at once. A refusal comes before any write of its
     * own study, and the caller rolls the rest back.
     *
     * @param  list<int>  $ids
     * @param  Collection<int, CaseStudy>  $locked
     * @return array<string, list<string>> the error messages by field
     */
    private function refusals(array $ids, Collection $locked, User $actor, ?string $reason): array
    {
        $errors = [];

        if ($locked->count() !== count($ids)) {
            $errors['ids'][] = __('case_studies.bulk_delete.missing');
        }

        foreach ($locked as $study) {
            foreach ($this->refusalOf($study, $actor, $reason) as $field => $message) {
                // «اكتب السبب» is one answer for the whole batch; every other refusal names its study.
                $field === 'reason'
                    ? $errors['reason'] = [$message]
                    : $errors['ids'][] = $this->presenter->number($study).': '.$message;
            }
        }

        // Inertia shows one message per field, so the refused studies travel as one message, a line each.
        if (isset($errors['ids'])) {
            $errors['ids'] = [implode("\n", $errors['ids'])];
        }

        return $errors;
    }

    /** @return array<string, string> the refusal as field => message, empty when the study was deleted */
    private function refusalOf(CaseStudy $study, User $actor, ?string $reason): array
    {
        try {
            $this->deletion->deleteLocked($study, $actor, $reason);

            return [];
        } catch (AuthorizationException) {
            return ['ids' => __('case_studies.bulk_delete.not_allowed')];
        } catch (ValidationException $refused) {
            return array_map(fn (array $messages): string => (string) $messages[0], $refused->errors());
        }
    }
}
