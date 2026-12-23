<?php

namespace App\Services\CaseStudies;

use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyEditRepository;
use App\Repositories\Contracts\CorrespondenceRepository;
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
 *
 * The letters of the whole batch are read in one statement. A letter all of whose studies are in the batch is deleted
 * with them (once, and it is listed once in the audit, on its lowest study); a letter with studies outside the batch
 * refuses the whole batch and names those studies.
 */
class BulkCaseStudyDeletionService
{
    /** One request deletes at most this many studies: it bounds the rows one transaction locks and writes. */
    public const MAX_STUDIES = 200;

    public function __construct(
        private readonly CaseStudyEditRepository $studies,
        private readonly CaseStudyDeletionService $deletion,
        private readonly CorrespondenceRepository $letters,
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
            $letters = $this->letters->lettersOfStudies($this->idsOf($locked));
            $alive = $this->letters->lockLetters(array_column($letters, 'id'));
            $letters = array_values(array_filter($letters, fn (array $letter): bool => in_array($letter['id'], $alive, true)));
            $refusals = $this->refusals($ids, $locked, $letters, $actor, $reason);

            if ($refusals !== []) {
                throw ValidationException::withMessages($refusals);
            }

            $this->letters->deleteMany(array_column($letters, 'id'));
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
     * @param  list<array{id: int, number: string, date: string, studies: int, study_ids: list<int>}>  $letters
     * @return array<string, list<string>> the error messages by field
     */
    private function refusals(array $ids, Collection $locked, array $letters, User $actor, ?string $reason): array
    {
        $errors = [];

        if ($locked->count() !== count($ids)) {
            $errors['ids'][] = __('case_studies.bulk_delete.missing');
        }

        $errors = $this->partialLetterErrors($errors, $locked, $letters);
        $audited = $this->lettersByStudy($letters);

        foreach ($locked as $study) {
            foreach ($this->refusalOf($study, $actor, $reason, $audited[$study->id] ?? []) as $field => $message) {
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

    /**
     * A letter with studies outside the batch cannot go: it is named with those studies.
     *
     * @param  array<string, list<string>>  $errors
     * @param  Collection<int, CaseStudy>  $locked
     * @param  list<array{id: int, number: string, date: string, studies: int, study_ids: list<int>}>  $letters
     * @return array<string, list<string>>
     */
    private function partialLetterErrors(array $errors, Collection $locked, array $letters): array
    {
        $partial = array_values(array_filter($letters, fn (array $letter): bool => $letter['studies'] > count($letter['study_ids'])));

        if ($partial === []) {
            return $errors;
        }

        $others = $this->letters->otherStudyNumbers(array_column($partial, 'id'), $this->idsOf($locked));

        foreach ($partial as $letter) {
            $errors['ids'][] = __('case_studies.bulk_delete.letter_partial', [
                'number' => $letter['number'],
                'studies' => implode('، ', $others[$letter['id']] ?? []),
            ]);
        }

        return $errors;
    }

    /**
     * Each letter is listed in the audit once, on the lowest study of the batch it holds.
     *
     * @param  list<array{id: int, number: string, date: string, studies: int, study_ids: list<int>}>  $letters
     * @return array<int, list<array{id: int, number: string, date: string, studies: int}>>
     */
    private function lettersByStudy(array $letters): array
    {
        $byStudy = [];

        foreach ($letters as $letter) {
            $byStudy[min($letter['study_ids'])][] = $letter;
        }

        return $byStudy;
    }

    /**
     * @param  list<array{id: int, number: string, date: string, studies: int}>  $letters
     * @return array<string, string> the refusal as field => message, empty when the study was deleted
     */
    private function refusalOf(CaseStudy $study, User $actor, ?string $reason, array $letters): array
    {
        try {
            $this->deletion->deleteLocked($study, $actor, $reason, $letters);

            return [];
        } catch (AuthorizationException) {
            return ['ids' => __('case_studies.bulk_delete.not_allowed')];
        } catch (ValidationException $refused) {
            return array_map(fn (array $messages): string => (string) $messages[0], $refused->errors());
        }
    }

    /**
     * @param  Collection<int, CaseStudy>  $studies
     * @return list<int>
     */
    private function idsOf(Collection $studies): array
    {
        return $studies->map(fn (CaseStudy $study): int => (int) $study->getKey())->values()->all();
    }
}
