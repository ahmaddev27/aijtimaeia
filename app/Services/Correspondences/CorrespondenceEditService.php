<?php

namespace App\Services\Correspondences;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\CorrespondenceKind;
use App\Models\Correspondence;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyEditRepository;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Saves what a user changed on a letter before printing it: the same letter under the same number and date. The save
 * also completes every empty role, ID and phone that the study or the registry can fill by now. It never moves
 * `updated_at`: an old letter edited for its text must not become the current letter of a study again (CurrentLetter).
 */
class CorrespondenceEditService
{
    private const DEADLOCK_ATTEMPTS = 2;

    /** The columns of a line that are only named in the log: their values are personal data. */
    private const FILLED_NAMES = ['national_id' => 'national_id', 'phone' => 'phone_primary'];

    public function __construct(
        private readonly CorrespondenceRepository $letters,
        private readonly CaseStudyEditRepository $studies,
        private readonly ExternalCaseRepository $cases,
        private readonly LetterLineDefaultsService $defaults,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws ModelNotFoundException no such letter
     * @throws AuthorizationException the letter of a humanitarian case the user may not view
     * @throws ValidationException a field that does not belong to this letter
     */
    public function save(int $id, EditedCorrespondence $input, User $actor): Correspondence
    {
        // Read before the transaction: only to know which studies to lock first.
        $seen = $this->letters->editableLines($id);
        $seen !== [] || throw $this->gone($id);

        return DB::transaction(function () use ($id, $input, $actor, $seen): Correspondence {
            $this->lockSubjects($seen, $actor);
            $lines = $this->letters->editableLines($id, lock: true);
            $letter = $this->letters->lockById($id) ?? throw $this->gone($id);
            $this->assertFits($letter, $lines, $input);
            $this->write($letter, $lines, $input);

            return $letter;
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * The first lock of the app is the study: an edit, a deletion and a new letter meet the save there.
     *
     * @param  list<EditableLetterLine>  $lines
     */
    private function lockSubjects(array $lines, User $actor): void
    {
        $caseId = $lines[0]->externalCaseId;

        if ($caseId === null) {
            $this->studies->lockByIds(array_values(array_filter(array_map(fn (EditableLetterLine $line): ?int => $line->studyId, $lines))));

            return;
        }

        $case = $this->cases->lockById($caseId) ?? throw (new ModelNotFoundException)->setModel(ExternalCase::class, [$caseId]);
        Gate::forUser($actor)->authorize('view', $case);
    }

    /** @param  list<EditableLetterLine>  $lines */
    private function assertFits(Correspondence $letter, array $lines, EditedCorrespondence $input): void
    {
        $withRole = array_filter($lines, fn (EditableLetterLine $line): bool => $line->studyId !== null);
        $own = array_map(fn (EditableLetterLine $line): int => $line->id, $withRole);

        if (array_diff(array_keys($input->roles), $own) !== []) {
            throw ValidationException::withMessages(['roles' => __('correspondences.errors.foreign_line')]);
        }

        if ($input->hasReason && $letter->kind === CorrespondenceKind::Group) {
            throw ValidationException::withMessages(['reason' => __('correspondences.errors.group_reason')]);
        }
    }

    /** @param  list<EditableLetterLine>  $lines  as they are stored */
    private function write(Correspondence $letter, array $lines, EditedCorrespondence $input): void
    {
        $next = $this->edited($lines, $input);
        $changed = [];

        foreach ($next as $index => $line) {
            if ($line->texts() !== $lines[$index]->texts()) {
                $changed[] = $line->texts();
            }
        }

        $this->letters->updateLineTexts($changed);
        $reason = $input->hasReason ? LetterReason::typed($input->reason) : $letter->reason;

        if ($reason !== $letter->reason) {
            $this->letters->writeReason((int) $letter->getKey(), (string) $reason);
        }

        $this->record($letter, $lines, $next, $reason);
    }

    /**
     * @param  list<EditableLetterLine>  $lines
     * @return list<EditableLetterLine> the lines as they are to be stored, in the same order
     */
    private function edited(array $lines, EditedCorrespondence $input): array
    {
        return array_map(function (EditableLetterLine $line) use ($input): EditableLetterLine {
            if (! array_key_exists($line->id, $input->roles)) {
                return $line;
            }

            return $line->withTask(trim((string) preg_replace('/\s+/u', ' ', (string) $input->roles[$line->id])));
        }, $this->defaults->fill($lines));
    }

    /**
     * One entry per save that changed a printed text. Null and '' print the same, so that is no change.
     *
     * @param  list<EditableLetterLine>  $before
     * @param  list<EditableLetterLine>  $after
     */
    private function record(Correspondence $letter, array $before, array $after, ?string $reason): void
    {
        $filled = $this->filledNames($before, $after);

        if ($letter->kind === CorrespondenceKind::Group) {
            $this->recordGroup($letter, $this->changedRoles($before, $after), $filled);

            return;
        }

        $this->audit->updated(
            AuditLogName::Correspondence,
            $letter,
            ['reason' => (string) $letter->reason, 'task_title' => (string) ($before[0]->task ?? '')],
            ['reason' => (string) $reason, 'task_title' => (string) ($after[0]->task ?? '')],
            personFields: $filled,
        );
    }

    /** @param  list<string>  $filled */
    private function recordGroup(Correspondence $letter, int $roles, array $filled): void
    {
        $facts = array_filter(['roles_changed' => $roles, 'person_fields' => $filled]);

        if ($facts !== []) {
            $this->audit->event(AuditLogName::Correspondence, AuditEvent::Updated, $letter, $facts);
        }
    }

    /**
     * @param  list<EditableLetterLine>  $before
     * @param  list<EditableLetterLine>  $after
     */
    private function changedRoles(array $before, array $after): int
    {
        return count(array_filter(
            array_keys($before),
            fn (int $index): bool => (string) $before[$index]->task !== (string) $after[$index]->task,
        ));
    }

    /**
     * @param  list<EditableLetterLine>  $before
     * @param  list<EditableLetterLine>  $after
     * @return list<string>
     */
    private function filledNames(array $before, array $after): array
    {
        $names = [];

        foreach (self::FILLED_NAMES as $column => $name) {
            foreach ($after as $index => $line) {
                if ((string) $line->texts()[$column] !== (string) $before[$index]->texts()[$column]) {
                    $names[] = $name;
                    break;
                }
            }
        }

        return $names;
    }

    private function gone(int $id): ModelNotFoundException
    {
        return (new ModelNotFoundException)->setModel(Correspondence::class, [$id]);
    }
}
