<?php

namespace App\Services\CaseStudies;

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\CaseStudyService;
use App\Services\DisbursementService;
use App\Support\BusinessTime;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «صرف جديد» (#337): a new study for the same person that copies the fields of a disbursed one and is disbursed at once.
 * The two steps are the services that already own them (numbering, snapshot, audit and the data-version bump live
 * there), joined in one transaction: if the disbursement fails, the new study and its outgoing number roll back.
 * The source is locked and never changed.
 */
class CaseStudyRepeatService
{
    /** A deadlock with an edit of another study of the same person runs the repeat once more instead of failing it. */
    private const DEADLOCK_ATTEMPTS = 2;

    public function __construct(
        private readonly CaseStudyRepository $studies,
        private readonly PersonRepository $persons,
        private readonly CaseStudyService $creation,
        private readonly DisbursementService $disbursements,
        private readonly RepeatedStudy $fields,
        private readonly StudyMonthGuard $months,
    ) {}

    /**
     * @throws ModelNotFoundException 404 when the study does not exist or is deleted
     * @throws ValidationException 422 when the source is not disbursed, its person is gone, it lacks a field the create form requires, the person was paid again since the dialog opened, or they already have a study this month
     */
    public function repeat(int $sourceId, User $actor, string $amount, string $currency, ?int $budgetFundId, ?int $budgetGovernorateId, int $seenDisbursements): CaseStudy
    {
        return DB::transaction(function () use ($sourceId, $actor, $amount, $currency, $budgetFundId, $budgetGovernorateId, $seenDisbursements): CaseStudy {
            $source = $this->lockedSource($sourceId, $seenDisbursements);
            $copy = $this->creation->createWithFilledBlanks(new NewCaseStudy(
                (int) $source->person_id,
                [],
                $this->fields->study($source) + $this->fields->sender($source),
                $source,
            ));

            return $this->disbursements->approve((int) $copy->getKey(), $actor, $amount, $currency, $budgetFundId, $budgetGovernorateId);
        }, self::DEADLOCK_ATTEMPTS);
    }

    /** The source, then the person, then the person's disbursements: the same lock order as the creation that follows. */
    private function lockedSource(int $id, int $seenDisbursements): CaseStudy
    {
        $source = $this->studies->lockForRepeat($id) ?? throw (new ModelNotFoundException)->setModel(CaseStudy::class, [$id]);

        $source->status === CaseStudyStatus::Disbursed || $this->refuse('not_disbursed');
        $this->personIsLive((int) $source->person_id) || $this->refuse('person_deleted');
        $this->fields->isComplete($source) || $this->refuse('incomplete');
        $this->studies->countDisbursedOfPerson((int) $source->person_id, lock: true) === $seenDisbursements || $this->refuse('stale');
        $this->months->assertFree((int) $source->person_id, BusinessTime::today()->toDateString(), 'repeat');

        return $source;
    }

    private function personIsLive(int $personId): bool
    {
        $person = $this->persons->lockById($personId);

        return ! $person->trashed();
    }

    private function refuse(string $reason): never
    {
        throw ValidationException::withMessages(['repeat' => __("case_study_create.repeat.errors.{$reason}")]);
    }
}
