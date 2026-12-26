<?php

namespace App\Services\Correspondences;

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\Permission;
use App\Models\Correspondence;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\CaseStudies\CaseStudyPresenter;
use App\Services\Lookups\LookupMapCache;
use App\Services\Pdf\CorrespondencePhraseBuilder;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;

/** What the page that edits a letter before printing it shows. */
class CorrespondenceFormService
{
    public function __construct(
        private readonly CorrespondenceRepository $letters,
        private readonly ExternalCaseRepository $cases,
        private readonly LetterLineDefaultsService $defaults,
        private readonly CorrespondencePhraseBuilder $phrases,
        private readonly CaseStudyPresenter $presenter,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * @return array<string, mixed> the letter, the words around its text, its lines and the links to their sources
     *
     * @throws ModelNotFoundException no such letter
     * @throws AuthorizationException the letter of a humanitarian case the user may not view
     */
    public function page(int $id, User $actor): array
    {
        $letter = $this->letters->find($id) ?? throw $this->gone($id);
        $stored = $this->letters->editableLines($id);
        $stored !== [] || throw $this->gone($id);
        $this->authorizeCase($stored[0], $actor);
        $lines = $this->defaults->fill($stored);
        $single = $letter->kind === CorrespondenceKind::Individual ? $lines[0] : null;

        return [
            'letter' => $this->letter($letter, $lines),
            'sentence' => $single === null ? null : $this->sentence($single),
            'lines' => $this->lines($lines),
            'source' => $single === null ? null : $this->source($single, $actor),
            'person' => $single === null ? null : $this->person($single, $actor),
        ];
    }

    private function authorizeCase(EditableLetterLine $line, User $actor): void
    {
        if ($line->externalCaseId === null) {
            return;
        }

        $case = $this->cases->find($line->externalCaseId)
            ?? throw (new ModelNotFoundException)->setModel(ExternalCase::class, [$line->externalCaseId]);

        Gate::forUser($actor)->authorize('view', $case);
    }

    /**
     * @param  list<EditableLetterLine>  $lines
     * @return array<string, mixed>
     */
    private function letter(Correspondence $letter, array $lines): array
    {
        $single = $letter->kind === CorrespondenceKind::Individual;

        return [
            'id' => $letter->id,
            'number' => $letter->outgoing_number.'/'.$letter->outgoing_year,
            'date' => $this->presenter->date($letter->letter_date),
            'kind' => $letter->kind->value,
            'kind_label' => $letter->kind->label(),
            'total_text' => Money::exact($letter->total_amount, $letter->currency),
            'amount_words' => $single ? $this->phrases->amountInWords($lines[0]->amount, Currency::from($lines[0]->currency)) : null,
            'reason' => $single ? (string) $letter->reason : null,
            'has_roles' => $lines[0]->studyId !== null,
        ];
    }

    /** @return array{before: string, after: string} */
    private function sentence(EditableLetterLine $line): array
    {
        // The letter is printed the same way when no gender is stored.
        $gender = Gender::tryFrom((string) $line->gender) ?? Gender::Male;

        return ['before' => $this->phrases->situationIntro($gender), 'after' => $this->phrases->situationOutro($gender)];
    }

    /**
     * @param  list<EditableLetterLine>  $lines
     * @return list<array<string, mixed>>
     */
    private function lines(array $lines): array
    {
        $governorates = $this->lookups->governorates();

        return array_map(fn (EditableLetterLine $line): array => [
            'id' => $line->id,
            'name' => $line->fullName,
            'national_id' => $line->nationalId,
            'phone' => (string) $line->phone,
            'governorate' => $line->governorateId === null ? null : ($governorates[$line->governorateId] ?? null),
            'amount_text' => Money::exact($line->amount, Currency::from($line->currency)),
            'role' => (string) $line->task,
        ], $lines);
    }

    /** @return array{url: string, label: string}|null the study or case of an individual letter, when the user may open it */
    private function source(EditableLetterLine $line, User $actor): ?array
    {
        if ($line->externalCaseId !== null) {
            return ['url' => route('external-cases.show', $line->externalCaseId, false), 'label' => __('correspondences.open_case')];
        }

        if ($line->studyId === null || $line->studyDeleted || ! $actor->can(Permission::CaseStudiesView->value)) {
            return null;
        }

        return ['url' => route('case-studies.show', $line->studyId, false), 'label' => __('correspondences.open_study')];
    }

    /** @return array{url: string}|null where the missing ID or phone of a study's person can be completed */
    private function person(EditableLetterLine $line, User $actor): ?array
    {
        $missing = $line->nationalId === '' || $line->phone === null || $line->phone === '';

        if (! $missing || $line->studyId === null || $line->personId === null || $line->personDeleted || ! $actor->can(Permission::PersonsUpdate->value)) {
            return null;
        }

        return ['url' => route('persons.edit', $line->personId, false)];
    }

    private function gone(int $id): ModelNotFoundException
    {
        return (new ModelNotFoundException)->setModel(Correspondence::class, [$id]);
    }
}
