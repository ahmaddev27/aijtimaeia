<?php

namespace App\Repositories\Eloquent;

use App\Enums\MartyrLinkStatus;
use App\Models\Martyr;
use App\Repositories\Contracts\MartyrRepository;
use App\Services\Martyrs\MartyrFilters;
use App\Support\ArabicNormalizer;
use App\Support\NumericText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

class EloquentMartyrRepository implements MartyrRepository
{
    private const CHUNK = 500;

    /**
     * The rule of NationalId::hasValidChecksum in SQL: every second digit is doubled, and 9 is taken off a result
     * above 9. No index can serve it, which this table of a few thousand rows does not need.
     */
    private const BAD_ID = "(national_id is null or national_id not regexp '^[0-9]{9}$' or mod("
        .'substring(national_id, 1, 1) + substring(national_id, 3, 1) + substring(national_id, 5, 1)'
        .' + substring(national_id, 7, 1) + substring(national_id, 9, 1)'
        .' + 2 * substring(national_id, 2, 1) - 9 * (substring(national_id, 2, 1) > 4)'
        .' + 2 * substring(national_id, 4, 1) - 9 * (substring(national_id, 4, 1) > 4)'
        .' + 2 * substring(national_id, 6, 1) - 9 * (substring(national_id, 6, 1) > 4)'
        .' + 2 * substring(national_id, 8, 1) - 9 * (substring(national_id, 8, 1) > 4)'
        .', 10) <> 0)';

    public function find(int $id): ?Martyr
    {
        return Martyr::query()->find($id);
    }

    public function findWithDetails(int $id): ?Martyr
    {
        return Martyr::query()->with(['spouses', 'children', 'governorate', 'beforeGovernorate', 'familyGovernorate'])->find($id);
    }

    public function lockById(int $id): ?Martyr
    {
        return Martyr::query()->lockForUpdate()->find($id);
    }

    public function findByNationalId(string $nationalId): ?Martyr
    {
        return Martyr::query()->where('national_id', $nationalId)->first();
    }

    public function existingNationalIds(array $nationalIds): array
    {
        $stored = [];
        foreach (array_chunk($nationalIds, self::CHUNK) as $chunk) {
            $stored = [...$stored, ...Martyr::query()->whereIn('national_id', $chunk)->pluck('national_id')->all()];
        }

        return array_values(array_map(strval(...), $stored));
    }

    public function existingNameKeys(array $searchNames): array
    {
        $keys = [];
        foreach (array_chunk($searchNames, self::CHUNK) as $chunk) {
            foreach (Martyr::query()->whereIn('search_name', $chunk)->get(['search_name', 'governorate_id']) as $row) {
                $keys[] = $row->search_name.'|'.$row->governorate_id;
            }
        }

        return $keys;
    }

    public function paginate(MartyrFilters $filters, int $perPage): LengthAwarePaginator
    {
        return $this->filtered($filters)->with('governorate')->latest('id')->paginate($perPage)->withQueryString();
    }

    public function countsByLinkStatus(): array
    {
        $counts = Martyr::query()->toBase()->selectRaw('link_status, count(*) as total')->groupBy('link_status')->pluck('total', 'link_status');

        return array_merge(
            array_fill_keys(array_column(MartyrLinkStatus::cases(), 'value'), 0),
            $counts->map(fn (mixed $total): int => (int) $total)->all(),
        );
    }

    public function countBadIds(): int
    {
        return Martyr::query()->whereRaw(self::BAD_ID)->count();
    }

    public function lazy(MartyrFilters $filters): LazyCollection
    {
        return $this->filtered($filters)
            ->with(['spouses', 'children', 'governorate', 'beforeGovernorate', 'familyGovernorate'])
            ->lazyByIdDesc(self::CHUNK);
    }

    public function create(array $attributes): Martyr
    {
        return Martyr::query()->create($attributes);
    }

    public function update(Martyr $martyr, array $attributes): void
    {
        $martyr->fill($attributes)->save();
    }

    public function replaceRelatives(Martyr $martyr, array $relatives): void
    {
        $martyr->relatives()->delete();
        $martyr->relatives()->createMany($relatives);
        $martyr->unsetRelation('spouses')->unsetRelation('children')->unsetRelation('relatives');
    }

    /** @return Builder<Martyr> */
    private function filtered(MartyrFilters $filters): Builder
    {
        return Martyr::query()
            ->when($filters->linkStatus, fn (Builder $query, MartyrLinkStatus $status) => $query->where('link_status', $status))
            ->when($filters->governorateId, fn (Builder $query, int $id) => $query->where('governorate_id', $id))
            ->when($filters->badId, fn (Builder $query) => $query->whereRaw(self::BAD_ID))
            ->when($filters->q !== null, fn (Builder $query) => $this->search($query, (string) $filters->q));
    }

    /** @param  Builder<Martyr>  $query */
    private function search(Builder $query, string $typed): void
    {
        $digits = NumericText::toDigits((string) preg_replace('/\s+/u', '', $typed));

        if ($digits !== null) {
            $query->where(fn (Builder $either) => $either->where('national_id', 'like', $digits.'%')->orWhere('agent_phone', 'like', $digits.'%'));

            return;
        }

        $words = array_filter(explode(' ', ArabicNormalizer::forSearch($typed)), fn (string $word): bool => $word !== '');
        $words === [] && $query->whereRaw('0 = 1');

        foreach ($words as $word) {
            $query->where('search_name', 'like', '%'.addcslashes($word, '%_\\').'%');
        }
    }
}
