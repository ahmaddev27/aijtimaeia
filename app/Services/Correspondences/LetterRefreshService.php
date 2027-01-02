<?php

namespace App\Services\Correspondences;

use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Enums\CorrespondenceKind;
use App\Enums\Gender;
use App\Models\CaseStudy;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Persons\PersonRoleTitleService;
use App\Support\BusinessTime;
use App\Support\MinorUnits;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Brings the letter of a disbursed study in line with the study after an edit (owner, 2026-12-26): the same letter,
 * under its own number and date, takes the corrected amount, person and reason and is printed again.
 *
 * What to write comes from comparing the study's row on the letter with the study, never from the fields this edit
 * touched: a day that is put back can make a letter current again that still holds the amount of an earlier payment.
 *
 * What a letter holds because somebody typed it stays: its role changes only when this edit changed the study's role or
 * person and the letter still has the one the system put there.
 */
class LetterRefreshService
{
    /** What each kind of letter prints of a study's row. Anything else is stored without asking for a new print. */
    private const PRINTED = [
        CorrespondenceKind::Individual->value => ['amount', 'currency', 'full_name', 'national_id', 'phone', 'gender'],
        CorrespondenceKind::Group->value => ['amount', 'currency', 'full_name', 'national_id', 'phone', 'task'],
    ];

    /** The columns of the row whose values the audit entry keeps, with their names there. */
    private const AUDITED_VALUES = ['amount' => 'amount', 'task' => 'task_title'];

    /** The columns the audit entry only names: a person's name, id number and phone never enter the log. */
    private const AUDITED_NAMES = ['full_name' => 'full_name', 'national_id' => 'national_id', 'phone' => 'phone_primary', 'gender' => 'gender'];

    public function __construct(
        private readonly CorrespondenceRepository $letters,
        private readonly AuditLogger $audit,
        private readonly PersonRoleTitleService $titles,
    ) {}

    /**
     * The letters the study is in, newest first, locked until the transaction ends. The caller holds the study's lock.
     *
     * @return list<StudyCorrespondence>
     */
    public function lock(CaseStudy $study): array
    {
        return $this->letters->lettersWithLine((int) $study->getKey(), lock: true);
    }

    /** @return array{number: string, shared: bool}|null the letter an edit of this study would refresh */
    public function currentOf(CaseStudy $study): ?array
    {
        $letter = $this->currentAt($this->letters->lettersWithLine((int) $study->getKey()), $study->disbursed_at);

        return $letter === null ? null : ['number' => $letter->number, 'shared' => $letter->isShared()];
    }

    /**
     * Called after the study was written, in the same transaction, so a refusal takes the whole edit back.
     *
     * @param  CaseStudy  $before  the study as it was before this edit
     * @param  list<StudyCorrespondence>  $letters  what lock() returned
     * @return string|null the number of the letter to print again, null when nothing it prints has changed
     *
     * @throws ValidationException the new day or currency does not fit a letter that holds other studies too
     */
    public function refresh(CaseStudy $study, CaseStudy $before, array $letters): ?string
    {
        $old = $this->currentAt($letters, $before->disbursed_at);
        $new = $this->currentAt($letters, $study->disbursed_at);
        $this->assertDayKeepsLetter($study, $old);
        $this->assertSharedCurrency($study, $new, $old);

        // With no letter from the new day on, an individual one follows its study there.
        $letter = $new ?? $old;

        return $letter === null ? null : $this->write($letter, $study, $before);
    }

    /**
     * The study went to another person. Every letter it is in names the new one, also those that are not current now: a
     * study that was reverted makes its old letter current again when it is paid on a day before that letter, and it
     * would then mix the two people. Called as refresh() is.
     *
     * @param  list<StudyCorrespondence>  $letters  what lock() returned
     * @return string|null the number of the letter to print again
     *
     * @throws ValidationException an individual letter cannot be worded for a person with no recorded gender
     */
    public function replacePerson(CaseStudy $study, CaseStudy $before, array $letters): ?string
    {
        $this->assertGenderForSentence($study, $letters);
        $current = $study->status === CaseStudyStatus::Disbursed ? $this->currentAt($letters, $study->disbursed_at) : null;

        foreach ($letters as $letter) {
            if ($letter->id !== $current?->id) {
                $this->renameOn($letter, $study, $before);
            }
        }

        return $current === null ? null : $this->refresh($study, $before, $letters);
    }

    /** @param  list<StudyCorrespondence>  $letters */
    private function assertGenderForSentence(CaseStudy $study, array $letters): void
    {
        $individual = Arr::first($letters, fn (StudyCorrespondence $letter): bool => ! $letter->isShared());

        if ($individual !== null && Gender::tryFrom((string) StudyLetterLine::of($study)->gender) === null) {
            throw ValidationException::withMessages(['person_id' => __('case_study_person.errors.gender', ['letter' => $individual->number])]);
        }
    }

    /** Writes the person alone and leaves the letter unstamped: the stamp would make an old letter current again. */
    private function renameOn(StudyCorrespondence $letter, CaseStudy $study, CaseStudy $before): void
    {
        $person = array_diff_key(StudyLetterLine::of($study)->replacing($letter->line), ['amount' => true, 'currency' => true]);
        $line = [...$person, ...$this->roleChange($letter, $study, $before)];

        if ($line !== []) {
            $this->letters->updateStudyLine($letter->lineId, $line);
            $this->record($letter, $study, $line, []);
        }
    }

    /** @param  list<StudyCorrespondence>  $letters  newest first */
    private function currentAt(array $letters, ?CarbonInterface $paidAt): ?StudyCorrespondence
    {
        return Arr::first($letters, fn (StudyCorrespondence $letter): bool => $letter->covers($paidAt));
    }

    /** A group letter cannot follow one of its studies to a later day, and without it the study would get a second letter. */
    private function assertDayKeepsLetter(CaseStudy $study, ?StudyCorrespondence $old): void
    {
        if ($old === null || ! $old->isShared() || $old->covers($study->disbursed_at)) {
            return;
        }

        throw ValidationException::withMessages(['disbursed_on' => __('case_studies.errors.letter_day', [
            'letter' => $old->number,
            'date' => BusinessTime::fromUtc($old->createdAt)->format('d-m-Y'),
        ])]);
    }

    /** A group letter is one currency, so it cannot hold this study in another one. */
    private function assertSharedCurrency(CaseStudy $study, ?StudyCorrespondence $new, ?StudyCorrespondence $old): void
    {
        if ($new === null || ! $new->isShared() || $new->currency === $study->currency?->value) {
            return;
        }

        throw ValidationException::withMessages($new->id === $old?->id
            ? ['currency' => __('case_studies.errors.letter_currency', ['letter' => $new->number])]
            : ['disbursed_on' => __('case_studies.errors.letter_day_currency', ['letter' => $new->number])]);
    }

    private function write(StudyCorrespondence $letter, CaseStudy $study, CaseStudy $before): ?string
    {
        $mine = StudyLetterLine::of($study);
        $changed = self::replaced($study, $before) ? $mine->replacing($letter->line) : $mine->changesFrom($letter->line);
        $line = [...$changed, ...$this->roleChange($letter, $study, $before)];
        $columns = $this->letterChanges($letter, $line, $study, $before);

        // The letter reads the sender from the study when it is printed, so a new one leaves nothing to write here.
        $sentByAnother = self::sentBy($study) !== self::sentBy($before);

        if ($line === [] && $columns === [] && $letter->covers($study->disbursed_at)) {
            return $sentByAnother ? $letter->number : null;
        }

        if ($line !== []) {
            $this->letters->updateStudyLine($letter->lineId, $line);
        }

        // Also with no column to change: the stamp is what keeps an individual letter current on a day after its own.
        $this->letters->updateLetter($letter->id, $columns);
        $this->record($letter, $study, $line, $columns);

        return $sentByAnother || $this->printsDifferently($letter, $line, $columns) ? $letter->number : null;
    }

    /** Whether this edit gave the study to another person. */
    private static function replaced(CaseStudy $study, CaseStudy $before): bool
    {
        return (int) $study->person_id !== (int) $before->person_id;
    }

    /** What a letter names as the sending party: the sender, or without one the governorate of the study. */
    private static function sentBy(CaseStudy $study): string|int|null
    {
        $sender = trim((string) $study->sender_name);

        return $sender === '' ? $study->governorate_id : $sender;
    }

    /** @return array{task?: string|null} the role to write, when the one on the letter is still the system's */
    private function roleChange(StudyCorrespondence $letter, CaseStudy $study, CaseStudy $before): array
    {
        $own = StudyLetterLine::of($before)->task;
        $now = StudyLetterLine::of($study)->task;
        $held = $letter->line->task;

        // Two people without a role of their own in the study may still differ in the registry.
        if ($own === $now && ! self::replaced($study, $before)) {
            return [];
        }

        $systems = $held === null || $held === $own || ($own === null && $held === $this->registryRole($before));
        $task = $now ?? $this->registryRole($study);

        return $systems && $task !== $held ? ['task' => $task] : [];
    }

    private function registryRole(CaseStudy $study): ?string
    {
        $id = (int) $study->person_id;

        return $this->titles->titlesOf([$id])[$id] ?? null;
    }

    /**
     * The columns of the letter itself. The total moves by the difference of this study's row, so the rows of the other
     * studies are neither read nor locked.
     *
     * @param  array<string, string|null>  $line  the changed columns of the study's row
     * @return array<string, string>
     */
    private function letterChanges(StudyCorrespondence $letter, array $line, CaseStudy $study, CaseStudy $before): array
    {
        $changes = isset($line['amount']) ? ['total_amount' => $this->totalWith($letter, $line['amount'])] : [];

        if ($letter->isShared()) {
            return $changes;
        }

        if (isset($line['currency'])) {
            $changes['currency'] = $line['currency'];
        }

        $reason = LetterReason::from($study->case_description);

        // A reason that is not the text made from the old description was written by hand, and stays.
        if ($reason !== $letter->reason && LetterReason::stored($letter->reason) === LetterReason::from($before->case_description)) {
            $changes['reason'] = $reason;
        }

        return $changes;
    }

    private function totalWith(StudyCorrespondence $letter, string $amount): string
    {
        return MinorUnits::toDecimal(
            MinorUnits::fromDecimal($letter->totalAmount) - MinorUnits::fromDecimal($letter->line->amount) + MinorUnits::fromDecimal($amount),
        );
    }

    /**
     * @param  array<string, string|null>  $line
     * @param  array<string, string>  $columns
     */
    private function printsDifferently(StudyCorrespondence $letter, array $line, array $columns): bool
    {
        return isset($columns['reason']) || array_intersect(self::PRINTED[$letter->kind->value], array_keys($line)) !== [];
    }

    /**
     * @param  array<string, string|null>  $line
     * @param  array<string, string>  $columns
     */
    private function record(StudyCorrespondence $letter, CaseStudy $study, array $line, array $columns): void
    {
        $subject = $this->letters->find($letter->id);

        if ($subject === null) {
            return;
        }

        $old = [
            ...$this->audited($letter->line->columns()),
            'total_amount' => $letter->totalAmount,
            'currency' => $letter->currency,
            'reason' => $letter->reason,
        ];

        $this->audit->updated(
            AuditLogName::Correspondence,
            $subject,
            $old,
            [...$old, ...$this->audited($line), ...$columns],
            personFields: array_values(array_intersect_key(self::AUDITED_NAMES, $line)),
            properties: ['case_study_id' => (int) $study->getKey()],
        );
    }

    /**
     * @param  array<string, string|null>  $line  columns of a study's row
     * @return array<string, string|null> the ones the audit entry keeps, by their name there
     */
    private function audited(array $line): array
    {
        $values = [];

        foreach (array_intersect_key(self::AUDITED_VALUES, $line) as $column => $name) {
            $values[$name] = $line[$column];
        }

        return $values;
    }
}
