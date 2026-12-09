<?php

namespace App\Repositories\Eloquent;

use App\Models\Correspondence;
use App\Repositories\Contracts\CorrespondenceRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class EloquentCorrespondenceRepository implements CorrespondenceRepository
{
    /** The columns of a row and of a letter: everything the table holds. */
    private const COLUMNS = [
        'id', 'kind', 'outgoing_number', 'outgoing_year', 'letter_date', 'governorate_id', 'governorate_name', 'currency', 'total_amount',
        'studies_count', 'reason', 'recipient_name', 'recipient_title', 'signatory_name', 'signatory_title',
        'second_signatory_name', 'second_signatory_title', 'created_by', 'created_at',
    ];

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
        return DB::table('correspondence_case_studies')
            ->where('correspondence_id', $correspondenceId)
            ->orderBy('id')
            ->get(['amount', 'currency', 'full_name', 'national_id', 'phone', 'gender', 'task'])
            ->map(fn (object $row): array => [
                'amount' => (string) $row->amount,
                'currency' => (string) $row->currency,
                'full_name' => (string) $row->full_name,
                'national_id' => (string) $row->national_id,
                'phone' => (string) $row->phone,
                'gender' => $row->gender === null ? null : (string) $row->gender,
                'task' => (string) $row->task,
            ])
            ->all();
    }

    public function numbersOfStudies(array $studyIds): array
    {
        if ($studyIds === []) {
            return [];
        }

        $numbers = [];
        foreach ($this->numbersQuery($studyIds)->get() as $row) {
            $numbers[(int) $row->case_study_id][] = $row->outgoing_number.'/'.$row->outgoing_year;
        }

        return $numbers;
    }

    public function lettersOfStudy(int $studyId): array
    {
        return $this->numbersQuery([$studyId])->get()
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'number' => $row->outgoing_number.'/'.$row->outgoing_year])
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $studyIds
     */
    public function numbersQuery(array $studyIds): QueryBuilder
    {
        return DB::table('correspondence_case_studies as pivot')
            ->join('correspondences as letter', 'letter.id', '=', 'pivot.correspondence_id')
            ->whereIn('pivot.case_study_id', $studyIds)
            ->orderBy('pivot.id')
            ->select(['pivot.case_study_id', 'letter.id', 'letter.outgoing_number', 'letter.outgoing_year']);
    }
}
