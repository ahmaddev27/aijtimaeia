<?php

namespace App\Repositories\Eloquent;

use App\Enums\DataReviewStatus;
use App\Models\DataReview;
use App\Repositories\Contracts\DataReviewRepository;
use App\Services\DataReview\DataReviewFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class EloquentDataReviewRepository implements DataReviewRepository
{
    private const LIST_COLUMNS = [
        'id', 'type', 'status', 'person_id', 'field', 'existing_value', 'incoming_value',
        'existing_source', 'incoming_source', 'resolution', 'resolution_note', 'resolved_at',
    ];

    public function insertOpen(array $rows): void
    {
        $now = now();

        foreach (array_chunk($rows, 1000) as $chunk) {
            DataReview::query()->insertOrIgnore(array_map(fn (array $row): array => [
                ...$row,
                'status' => DataReviewStatus::Open->value,
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }
    }

    /** @return LengthAwarePaginator<int, DataReview> */
    public function paginate(DataReviewFilters $filters): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->with($this->personRelation())
            ->orderBy('id')
            ->paginate($filters->perPage)
            ->withQueryString();
    }

    public function cursor(DataReviewFilters $filters): iterable
    {
        $lastId = 0;

        do {
            $chunk = $this->filtered($filters)
                ->with($this->personRelation())
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit(1000)
                ->get();

            yield from $chunk;
            $lastId = (int) $chunk->last()?->id;
        } while ($chunk->count() === 1000);
    }

    public function lockById(int $id): DataReview
    {
        return DataReview::query()->lockForUpdate()->findOrFail($id);
    }

    public function update(DataReview $review, array $attributes): DataReview
    {
        $review->fill($attributes)->save();

        return $review;
    }

    /** @return Builder<DataReview> */
    private function filtered(DataReviewFilters $filters): Builder
    {
        return DataReview::query()
            ->select(self::LIST_COLUMNS)
            ->where('status', $filters->status->value)
            ->when($filters->type, fn (Builder $query, $type) => $query->where('type', $type->value))
            ->when($filters->field, fn (Builder $query, string $field) => $query->where('field', $field))
            ->when($filters->person, fn (Builder $query, int $person) => $query->where('person_id', $person));
    }

    /** @return array<string, \Closure> */
    private function personRelation(): array
    {
        return ['person' => fn ($query) => $query->withTrashed()->select(['id', 'full_name'])];
    }
}
