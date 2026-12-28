<?php

namespace App\Repositories\Eloquent;

use App\Enums\CorrespondenceKind;
use App\Models\Correspondence;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Services\Correspondences\EditableLetterLine;
use App\Services\Correspondences\StudyCorrespondence;
use App\Services\Correspondences\StudyLetterLine;
use App\Support\BulkUpdateByKey;
use App\Support\CurrentLetter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

class EloquentCorrespondenceRepository implements CorrespondenceRepository
{
    /** The columns of a row and of a letter: everything the table holds but the unused second signatory. */
    private const COLUMNS = [
        'id', 'kind', 'outgoing_number', 'outgoing_year', 'letter_date', 'governorate_id', 'governorate_name', 'currency', 'total_amount',
        'studies_count', 'reason', 'recipient_name', 'recipient_title', 'signatory_name', 'signatory_title',
        'created_by', 'created_at',
    ];

    private const EXTERNAL_PIVOT = 'correspondence_external_cases';

    private bool $externalTableFound = false;

    public function __construct(private readonly BulkUpdateByKey $bulk) {}

    public function create(array $attributes): Correspondence
    {
        return Correspondence::query()->create($attributes);
    }

    public function addStudies(int $correspondenceId, array $studies): void
    {
        DB::table('correspondence_case_studies')->insert(array_map(
            fn (array $study): array => ['correspondence_id' => $correspondenceId] + $study,
            $studies,
        ));
    }

    public function addExternalCases(int $correspondenceId, array $cases): void
    {
        DB::table(self::EXTERNAL_PIVOT)->insert(array_map(
            fn (array $case): array => ['correspondence_id' => $correspondenceId] + $case,
            $cases,
        ));
    }

    public function find(int $id): ?Correspondence
    {
        return Correspondence::query()->select(self::COLUMNS)->find($id);
    }

    public function paginate(int $perPage): LengthAwarePaginator
    {
        return $this->listQuery()->paginate($perPage)->withQueryString();
    }

    /**
     * The list statement, public so the EXPLAIN test reads the plan of the real query.
     *
     * @return Builder<Correspondence>
     */
    public function listQuery(): Builder
    {
        return Correspondence::query()->select(self::COLUMNS)->orderByDesc('id');
    }

    public function lines(int $correspondenceId): array
    {
        $rows = $this->linesQuery($correspondenceId)->get();

        // Only a letter with no study rows can be a humanitarian case's, so a study letter never reads the newer table.
        return $rows->isEmpty() ? $this->externalLines($correspondenceId) : $this->shapeLines($rows);
    }

    /**
     * The statement of `lines()`, public so the EXPLAIN test reads the plan of the real query. The governorate is the
     * study's own (a mixed letter prints it per line), like its sender; the join is by primary key.
     */
    public function linesQuery(int $correspondenceId): QueryBuilder
    {
        return DB::table('correspondence_case_studies as pivot')
            ->leftJoin('case_studies as study', 'study.id', '=', 'pivot.case_study_id')
            ->where('pivot.correspondence_id', $correspondenceId)
            ->orderBy('pivot.id')
            ->select(['pivot.amount', 'pivot.currency', 'pivot.full_name', 'pivot.national_id', 'pivot.phone', 'pivot.gender', 'pivot.task', 'study.governorate_id', 'study.sender_name', 'study.person_id', 'study.task_title as study_task']);
    }

    /** @return list<array{amount: string, currency: string, full_name: string, national_id: string, phone: string, gender: string|null, task: string|null, governorate_id: int|null, sender_name: string|null, person_id: int|null, study_task: string|null}> */
    private function externalLines(int $correspondenceId): array
    {
        return $this->shapeLines(DB::table(self::EXTERNAL_PIVOT)
            ->where('correspondence_id', $correspondenceId)
            ->orderBy('id')
            ->get(['amount', 'currency', 'full_name', 'national_id', 'phone', 'gender']));
    }

    /**
     * @param  Collection<int, stdClass>  $rows
     * @return list<array{amount: string, currency: string, full_name: string, national_id: string, phone: string, gender: string|null, task: string|null, governorate_id: int|null, sender_name: string|null, person_id: int|null, study_task: string|null}>
     */
    private function shapeLines(Collection $rows): array
    {
        return $rows->map(fn (stdClass $row): array => [
            'amount' => (string) $row->amount,
            'currency' => (string) $row->currency,
            'full_name' => (string) $row->full_name,
            'national_id' => (string) $row->national_id,
            'phone' => (string) $row->phone,
            'gender' => $row->gender === null ? null : (string) $row->gender,
            // A humanitarian case has no task, so its rows have no such column. Null = never written, '' = emptied on purpose.
            'task' => isset($row->task) ? (string) $row->task : null,
            'governorate_id' => isset($row->governorate_id) ? (int) $row->governorate_id : null,
            'sender_name' => isset($row->sender_name) ? (string) $row->sender_name : null,
            'person_id' => isset($row->person_id) ? (int) $row->person_id : null,
            'study_task' => isset($row->study_task) ? (string) $row->study_task : null,
        ])->all();
    }

    public function editableLines(int $correspondenceId, bool $lock = false): array
    {
        $query = $this->editableLinesQuery($correspondenceId);
        // `of pivot`: the study is already locked by the caller and the person must not be locked after the line.
        $lock && $query->lock('for update of pivot');
        $rows = $query->get();

        if ($rows->isEmpty()) {
            $query = $this->externalEditableLinesQuery($correspondenceId);
            $lock && $query->lockForUpdate();
            $rows = $query->get();
        }

        return $rows->map(fn (stdClass $row): EditableLetterLine => $this->editableLine($row))->values()->all();
    }

    /**
     * The statement of `editableLines()`, public so the EXPLAIN test reads the plan of the real query: the pair index
     * finds the letter's rows, the study and its person are read by primary key.
     */
    public function editableLinesQuery(int $correspondenceId): QueryBuilder
    {
        return DB::table('correspondence_case_studies as pivot')
            ->leftJoin('case_studies as study', 'study.id', '=', 'pivot.case_study_id')
            ->leftJoin('persons as person', 'person.id', '=', 'study.person_id')
            ->where('pivot.correspondence_id', $correspondenceId)
            ->orderBy('pivot.id')
            ->select([
                'pivot.id', 'pivot.amount', 'pivot.currency', 'pivot.full_name', 'pivot.national_id', 'pivot.phone', 'pivot.gender', 'pivot.task',
                'pivot.case_study_id', 'study.person_id', 'study.task_title as study_task', 'study.governorate_id', 'study.deleted_at as study_deleted_at',
                'person.national_id as person_national_id', 'person.national_id_raw as person_national_id_raw',
                'person.phone_primary as person_phone', 'person.deleted_at as person_deleted_at',
            ]);
    }

    private function externalEditableLinesQuery(int $correspondenceId): QueryBuilder
    {
        return DB::table(self::EXTERNAL_PIVOT)
            ->where('correspondence_id', $correspondenceId)
            ->orderBy('id')
            ->select(['id', 'amount', 'currency', 'full_name', 'national_id', 'phone', 'gender', 'external_case_id']);
    }

    /** A column the humanitarian rows do not have reads as absent. */
    private function editableLine(stdClass $row): EditableLetterLine
    {
        $int = fn (mixed $value): ?int => $value === null ? null : (int) $value;
        $text = fn (mixed $value): ?string => $value === null ? null : (string) $value;
        $registryId = (string) ($row->person_national_id ?? $row->person_national_id_raw ?? '');

        return new EditableLetterLine(
            id: (int) $row->id,
            amount: (string) $row->amount,
            currency: (string) $row->currency,
            fullName: (string) $row->full_name,
            nationalId: (string) $row->national_id,
            phone: $text($row->phone),
            gender: $text($row->gender),
            task: $text($row->task ?? null),
            studyId: $int($row->case_study_id ?? null),
            externalCaseId: $int($row->external_case_id ?? null),
            personId: $int($row->person_id ?? null),
            studyTask: ($row->study_task ?? '') === '' ? null : (string) $row->study_task,
            governorateId: $int($row->governorate_id ?? null),
            registryNationalId: StudyLetterLine::printableId($registryId),
            registryPhone: ($row->person_phone ?? '') === '' ? null : (string) $row->person_phone,
            studyDeleted: ($row->study_deleted_at ?? null) !== null,
            personDeleted: ($row->person_deleted_at ?? null) !== null,
        );
    }

    public function lockById(int $id): ?Correspondence
    {
        return Correspondence::query()->select(self::COLUMNS)->lockForUpdate()->find($id);
    }

    public function writeReason(int $letterId, string $reason): void
    {
        // Not through the model: it would stamp `updated_at`.
        DB::table('correspondences')->where('id', $letterId)->update(['reason' => $reason]);
    }

    public function updateLineTexts(array $lines): void
    {
        $this->bulk->update('correspondence_case_studies', $lines, ['task', 'national_id', 'phone']);
    }

    public function lettersWithStudies(array $letterIds): array
    {
        if ($letterIds === []) {
            return [];
        }

        return $this->lettersWithStudiesQuery($letterIds)->pluck('correspondence_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * The statement of `lettersWithStudies()`, public so the EXPLAIN test reads the plan of the real query.
     *
     * @param  list<int>  $letterIds
     */
    public function lettersWithStudiesQuery(array $letterIds): QueryBuilder
    {
        return DB::table('correspondence_case_studies')->whereIn('correspondence_id', $letterIds)->select('correspondence_id')->distinct();
    }

    public function currentLetters(array $studyIds, bool $lock = false): array
    {
        if ($studyIds === []) {
            return [];
        }

        $query = $this->currentLettersQuery($studyIds);
        $lock && $query->lockForUpdate();

        $letters = [];
        foreach ($query->get() as $row) {
            // Newest first: the first row of a study is its current letter.
            $letters[(int) $row->case_study_id] ??= ['id' => (int) $row->id, 'number' => $row->outgoing_number.'/'.$row->outgoing_year];
        }

        return $letters;
    }

    /**
     * The statement of `currentLetters()`, public so the EXPLAIN test reads the plan of the real query.
     *
     * @param  list<int>  $studyIds
     */
    public function currentLettersQuery(array $studyIds): QueryBuilder
    {
        $query = DB::table('correspondence_case_studies as pivot')
            ->join('correspondences as letter', 'letter.id', '=', 'pivot.correspondence_id')
            ->join('case_studies as study', 'study.id', '=', 'pivot.case_study_id')
            ->whereIn('pivot.case_study_id', $studyIds);

        return CurrentLetter::constrain($query, 'study')
            ->orderByDesc('letter.id')
            ->select(['pivot.case_study_id', 'letter.id', 'letter.outgoing_number', 'letter.outgoing_year']);
    }

    public function lettersOfStudy(int $studyId): array
    {
        return $this->lettersOfStudyQuery($studyId)->get()->map(fn (stdClass $row): array => [
            'id' => (int) $row->id,
            'number' => $row->outgoing_number.'/'.$row->outgoing_year,
            'date' => (string) $row->letter_date,
            'studies' => (int) $row->studies,
        ])->all();
    }

    /**
     * The statement of `lettersOfStudy()`, public so the EXPLAIN test reads the plan of the real query: the study
     * index finds the pivot rows, the pair index counts each letter's studies.
     */
    public function lettersOfStudyQuery(int $studyId): QueryBuilder
    {
        return DB::table('correspondence_case_studies as pivot')
            ->join('correspondences as letter', 'letter.id', '=', 'pivot.correspondence_id')
            ->where('pivot.case_study_id', $studyId)
            ->select(['letter.id', 'letter.outgoing_number', 'letter.outgoing_year', 'letter.letter_date'])
            ->selectSub(
                DB::table('correspondence_case_studies as sibling')->selectRaw('count(*)')->whereColumn('sibling.correspondence_id', 'letter.id'),
                'studies',
            );
    }

    public function lettersWithLine(int $studyId, bool $lock = false): array
    {
        $query = $this->lettersWithLineQuery($studyId);
        $lock && $query->lockForUpdate();

        return $query->get()->map(fn (stdClass $row): StudyCorrespondence => new StudyCorrespondence(
            id: (int) $row->id,
            number: $row->outgoing_number.'/'.$row->outgoing_year,
            kind: CorrespondenceKind::from((string) $row->kind),
            currency: (string) $row->currency,
            totalAmount: (string) $row->total_amount,
            reason: $row->reason === null ? null : (string) $row->reason,
            createdAt: CarbonImmutable::parse((string) $row->created_at, 'UTC'),
            updatedAt: CarbonImmutable::parse((string) $row->updated_at, 'UTC'),
            lineId: (int) $row->line_id,
            line: new StudyLetterLine(
                amount: (string) $row->line_amount,
                currency: (string) $row->line_currency,
                fullName: (string) $row->full_name,
                nationalId: (string) $row->national_id,
                phone: $row->phone === null ? null : (string) $row->phone,
                gender: $row->gender === null ? null : (string) $row->gender,
                task: $row->task === null ? null : (string) $row->task,
            ),
        ))->values()->all();
    }

    /**
     * The statement of `lettersWithLine()`, public so the EXPLAIN test reads the plan of the real query: the study index
     * finds the study's own rows, each letter is read by primary key.
     */
    public function lettersWithLineQuery(int $studyId): QueryBuilder
    {
        return DB::table('correspondence_case_studies as pivot')
            ->join('correspondences as letter', 'letter.id', '=', 'pivot.correspondence_id')
            ->where('pivot.case_study_id', $studyId)
            ->orderByDesc('letter.id')
            ->select([
                'letter.id', 'letter.kind', 'letter.outgoing_number', 'letter.outgoing_year', 'letter.currency', 'letter.total_amount',
                'letter.reason', 'letter.created_at', 'letter.updated_at',
                'pivot.id as line_id', 'pivot.amount as line_amount', 'pivot.currency as line_currency',
                'pivot.full_name', 'pivot.national_id', 'pivot.phone', 'pivot.gender', 'pivot.task',
            ]);
    }

    public function updateStudyLine(int $lineId, array $values): void
    {
        DB::table('correspondence_case_studies')->where('id', $lineId)->update($values);
    }

    public function updateLetter(int $letterId, array $values): void
    {
        Correspondence::query()->whereKey($letterId)->update($values);
    }

    public function lettersOfStudies(array $studyIds): array
    {
        if ($studyIds === []) {
            return [];
        }

        $letters = [];
        foreach ($this->lettersOfStudiesQuery($studyIds)->get() as $row) {
            $letters[(int) $row->id] ??= [
                'id' => (int) $row->id,
                'number' => $row->outgoing_number.'/'.$row->outgoing_year,
                'date' => (string) $row->letter_date,
                'studies' => (int) $row->studies,
                'study_ids' => [],
            ];
            $letters[(int) $row->id]['study_ids'][] = (int) $row->case_study_id;
        }

        return array_values($letters);
    }

    /**
     * The statement of `lettersOfStudies()`, public so the EXPLAIN test reads the plan of the real query: the study
     * index finds the pivot rows, the pair index counts each letter's studies.
     *
     * @param  list<int>  $studyIds
     */
    public function lettersOfStudiesQuery(array $studyIds): QueryBuilder
    {
        return DB::table('correspondence_case_studies as pivot')
            ->join('correspondences as letter', 'letter.id', '=', 'pivot.correspondence_id')
            ->whereIn('pivot.case_study_id', $studyIds)
            ->select(['pivot.case_study_id', 'letter.id', 'letter.outgoing_number', 'letter.outgoing_year', 'letter.letter_date'])
            ->selectSub(
                DB::table('correspondence_case_studies as sibling')->selectRaw('count(*)')->whereColumn('sibling.correspondence_id', 'letter.id'),
                'studies',
            )
            ->orderBy('pivot.case_study_id');
    }

    public function lockLetters(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Correspondence::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    public function otherStudyNumbers(array $letterIds, array $exceptStudyIds): array
    {
        $numbers = [];
        $rows = DB::table('correspondence_case_studies as pivot')
            ->join('case_studies as study', 'study.id', '=', 'pivot.case_study_id')
            ->whereIn('pivot.correspondence_id', $letterIds)
            ->whereNotIn('pivot.case_study_id', $exceptStudyIds)
            ->orderBy('pivot.id')
            ->get(['pivot.correspondence_id', 'study.outgoing_number', 'study.outgoing_year']);

        foreach ($rows as $row) {
            $numbers[(int) $row->correspondence_id][] = $row->outgoing_number.'/'.$row->outgoing_year;
        }

        return $numbers;
    }

    /** The statement of `lettersOfExternalCase()`, public so the EXPLAIN test reads the plan of the real query. */
    public function lettersOfExternalCaseQuery(int $caseId): QueryBuilder
    {
        return DB::table(self::EXTERNAL_PIVOT.' as pivot')
            ->join('correspondences as letter', 'letter.id', '=', 'pivot.correspondence_id')
            ->where('pivot.external_case_id', $caseId)
            ->select(['letter.id', 'letter.outgoing_number', 'letter.outgoing_year', 'letter.letter_date'])
            ->selectSub(
                DB::table(self::EXTERNAL_PIVOT.' as sibling')->selectRaw('count(*)')->whereColumn('sibling.correspondence_id', 'letter.id'),
                'cases',
            );
    }

    public function lettersOfExternalCase(int $caseId): array
    {
        return $this->lettersOfExternalCaseQuery($caseId)
            ->get()
            ->map(fn (stdClass $row): array => [
                'id' => (int) $row->id,
                'number' => $row->outgoing_number.'/'.$row->outgoing_year,
                'date' => (string) $row->letter_date,
                'cases' => (int) $row->cases,
            ])->all();
    }

    public function deleteMany(array $ids): void
    {
        if ($ids !== []) {
            Correspondence::query()->whereKey($ids)->delete();
        }
    }

    public function currentExternalLetters(array $caseIds, bool $lock = false): array
    {
        if ($caseIds === []) {
            return [];
        }

        $query = $this->currentExternalLettersQuery($caseIds);
        $lock && $query->lockForUpdate();

        $letters = [];
        foreach ($query->get() as $row) {
            $letters[(int) $row->external_case_id] ??= ['id' => (int) $row->id, 'number' => $row->outgoing_number.'/'.$row->outgoing_year];
        }

        return $letters;
    }

    /**
     * The statement of `currentExternalLetters()`, public so the EXPLAIN test reads the plan of the real query.
     *
     * @param  list<int>  $caseIds
     */
    public function currentExternalLettersQuery(array $caseIds): QueryBuilder
    {
        $query = DB::table(self::EXTERNAL_PIVOT.' as pivot')
            ->join('correspondences as letter', 'letter.id', '=', 'pivot.correspondence_id')
            ->join('external_cases as external_case', 'external_case.id', '=', 'pivot.external_case_id')
            ->whereIn('pivot.external_case_id', $caseIds);

        return CurrentLetter::constrain($query, 'external_case')
            ->orderByDesc('letter.id')
            ->select(['pivot.external_case_id', 'letter.id', 'letter.outgoing_number', 'letter.outgoing_year']);
    }

    /** Only a found table is remembered: it never goes away, while a missing one may appear when the owner migrates. */
    public function externalLettersAvailable(): bool
    {
        if ($this->externalTableFound) {
            return true;
        }

        return $this->externalTableFound = Schema::hasTable(self::EXTERNAL_PIVOT);
    }
}
