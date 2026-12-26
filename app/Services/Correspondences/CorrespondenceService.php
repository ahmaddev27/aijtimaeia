<?php

namespace App\Services\Correspondences;

use App\Enums\AuditLogName;
use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Enums\Gender;
use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\User;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Repositories\Contracts\CorrespondenceStudyRepository;
use App\Services\Audit\AuditLogger;
use App\Services\CaseStudies\CaseStudyPresenter;
use App\Services\Persons\PersonRoleTitleService;
use App\Support\DecimalAmount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a correspondence (#247). One transaction: the chosen studies are re-read under a row lock (the client's
 * ids are the only thing trusted, never an amount), the rules are checked on what was read, the outgoing number is
 * reserved last so its lock stays short, and the letter keeps the amounts, the recipient and the signatory as
 * they are now (afterwards only the edit of a disbursed study and the letter's own page change it). A group
 * is one currency but may mix governorates (the letter goes to the leadership, not to a governorate; decision of
 * 2026-12-22): amounts are never summed across currencies.
 */
class CorrespondenceService
{
    /** A group is one printed table; this also bounds the rows one transaction writes. */
    public const MAX_STUDIES = 200;

    public const MIN_GROUP_STUDIES = 2;

    public function __construct(
        private readonly CorrespondenceRepository $letters,
        private readonly CorrespondenceStudyRepository $studies,
        private readonly LetterIssueService $issuer,
        private readonly AuditLogger $audit,
        private readonly CaseStudyPresenter $presenter,
        private readonly PersonRoleTitleService $titles,
    ) {}

    /** @throws ValidationException a study is not eligible, the group is mixed, or the number of studies does not fit the kind */
    public function create(NewCorrespondence $input, User $user): Correspondence
    {
        $ids = $input->uniqueIds();
        $this->assertCount($input->kind, $ids);
        $this->assertRecipientSet();

        return DB::transaction(function () use ($input, $ids, $user): Correspondence {
            $studies = $this->studies->lockEligible($ids);
            $studies->count() === count($ids) || throw $this->refused('unavailable');
            $this->assertNoCurrentLetter($studies);

            [$governorateId, $currency] = $this->commonGovernorateAndCurrency($studies, $input);
            if ($input->kind === CorrespondenceKind::Individual) {
                $this->assertGenderKnown($studies->first());
            }

            // Before the number is reserved, so its row lock stays short.
            $rows = $this->pivotRows($studies);
            $letter = $this->issuer->issue(
                $input->kind,
                $governorateId,
                $currency,
                $this->total($studies),
                $studies->count(),
                $this->reasonFor($input, $studies->first()),
                $user,
            );

            $this->letters->addStudies((int) $letter->getKey(), $rows);
            $this->audit->created(AuditLogName::Correspondence, $letter, [
                'kind' => $input->kind->value,
                'outgoing_number' => $letter->outgoing_number,
                'outgoing_year' => $letter->outgoing_year,
                'studies_count' => $letter->studies_count,
                'case_study_ids' => implode(',', $studies->pluck('id')->all()),
            ]);

            return $letter;
        });
    }

    /**
     * One letter per study: a study that already has its current letter is printed again, not lettered again.
     * The studies are locked, and the read locks too, so a request that waited sees the letter the other one made.
     *
     * @param  Collection<int, CaseStudy>  $studies
     */
    private function assertNoCurrentLetter(Collection $studies): void
    {
        $current = $this->letters->currentLetters($studies->pluck('id')->map(fn ($id): int => (int) $id)->all(), lock: true);
        $taken = $studies->first(fn (CaseStudy $study): bool => isset($current[(int) $study->getKey()]));

        if ($taken instanceof CaseStudy) {
            throw ValidationException::withMessages(['study_ids' => __('correspondences.errors.has_letter', [
                'study' => $this->presenter->number($taken),
                'letter' => $current[(int) $taken->getKey()]['number'],
            ])]);
        }
    }

    /** @param list<int> $ids */
    private function assertCount(CorrespondenceKind $kind, array $ids): void
    {
        $count = count($ids);

        match (true) {
            $count === 0 => throw $this->refused('none_selected'),
            $kind === CorrespondenceKind::Individual && $count !== 1 => throw $this->refused('individual_one'),
            $kind === CorrespondenceKind::Group && $count < self::MIN_GROUP_STUDIES => throw $this->refused('group_min'),
            $count > self::MAX_STUDIES => throw $this->refused('too_many'),
            default => null,
        };
    }

    /**
     * The one currency of a letter and its governorate: an individual letter takes its study's own, a group takes the
     * governorate its studies share and none (null) when they come from several. A client-sent currency, or the
     * governorate of an individual letter, must agree with what was read.
     *
     * @param  Collection<int, CaseStudy>  $studies
     * @return array{0: int|null, 1: Currency}
     */
    private function commonGovernorateAndCurrency(Collection $studies, NewCorrespondence $input): array
    {
        $governorates = $studies->pluck('governorate_id')->filter(fn (mixed $id): bool => $id !== null)->unique()->values();
        $currencies = $studies->map(fn (CaseStudy $study): ?Currency => $study->currency)->unique()->values();

        $currency = $currencies->first();
        if ($currencies->count() !== 1 || ! $currency instanceof Currency) {
            throw $this->refused('mixed_currencies');
        }

        $governorateId = $governorates->count() === 1 ? (int) $governorates->first() : null;
        if ($input->kind === CorrespondenceKind::Individual && $input->governorateId !== null && $input->governorateId !== $governorateId) {
            throw $this->refused('mixed_governorates');
        }
        if ($input->currency !== null && $input->currency !== $currency) {
            throw $this->refused('mixed_currencies');
        }

        return [$governorateId, $currency];
    }

    /** The individual sentence is gendered, so a study with no recorded gender is refused instead of guessed. */
    private function assertGenderKnown(?CaseStudy $study): void
    {
        $gender = $study === null ? null : StudyLetterLine::of($study)->gender;

        Gender::tryFrom((string) $gender) !== null || throw $this->refused('gender_missing');
    }

    /** @param Collection<int, CaseStudy> $studies */
    private function total(Collection $studies): string
    {
        return DecimalAmount::sum($studies->map(fn (CaseStudy $study): string => (string) $study->amount)->values()->all());
    }

    /** The letter is addressed to someone: an empty or still-default recipient would print a placeholder. */
    private function assertRecipientSet(): void
    {
        $this->isRecipientSet() || throw $this->refused('recipient_unset');
    }

    /** The one rule the pages use to disable their buttons and the service uses to refuse. */
    public function isRecipientSet(): bool
    {
        return $this->issuer->isRecipientSet();
    }

    /** Kept on the letter, so a reprint reads nothing of the study; a group letter has no reason. */
    private function reasonFor(NewCorrespondence $input, ?CaseStudy $study): ?string
    {
        return $input->kind === CorrespondenceKind::Group ? null : LetterReason::from($study?->case_description);
    }

    /**
     * @param  Collection<int, CaseStudy>  $studies
     * @return list<array{case_study_id: int, amount: string, currency: string, full_name: string, national_id: string, phone: string|null, gender: string|null, task: string|null}>
     */
    private function pivotRows(Collection $studies): array
    {
        $roles = $this->registryRoles($studies);

        return $studies->map(fn (CaseStudy $study): array => [
            'case_study_id' => (int) $study->getKey(),
            ...StudyLetterLine::of($study, $roles[(int) $study->person_id] ?? null)->columns(),
        ])->values()->all();
    }

    /**
     * @param  Collection<int, CaseStudy>  $studies
     * @return array<int, string|null> by person id, only for the studies with no role of their own
     */
    private function registryRoles(Collection $studies): array
    {
        $without = $studies->filter(fn (CaseStudy $study): bool => StudyLetterLine::of($study)->task === null);

        return $this->titles->titlesOf($without->map(fn (CaseStudy $study): int => (int) $study->person_id)->unique()->values()->all());
    }

    private function refused(string $key): ValidationException
    {
        return ValidationException::withMessages(['study_ids' => __('correspondences.errors.'.$key, ['max' => self::MAX_STUDIES])]);
    }
}
