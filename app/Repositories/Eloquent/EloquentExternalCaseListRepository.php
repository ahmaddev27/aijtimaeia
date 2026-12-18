<?php

namespace App\Repositories\Eloquent;

use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseListRepository;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\ExternalCases\ExternalCaseListFilters;
use App\Services\Search\NameSearchTerms;
use App\Support\ArabicNormalizer;
use App\Support\DateBasisFilter;
use App\Support\NationalId;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

class EloquentExternalCaseListRepository implements ExternalCaseListRepository
{
    // The snapshot is read only for its gender: a letter cannot be made without it.
    private const COLUMNS = [
        'id', 'external_person_id', 'governorate_id', 'outgoing_number', 'outgoing_year', 'letter_date',
        'amount', 'currency', 'status', 'batch_id', 'created_at', 'person_snapshot',
    ];

    public function __construct(private readonly ExternalCaseRepository $cases) {}

    public function paginate(ExternalCaseListFilters $filters, User $user, int $perPage): LengthAwarePaginator
    {
        return $this->query($filters, $user)->paginate($perPage)->withQueryString();
    }

    public function query(ExternalCaseListFilters $filters, User $user): Builder
    {
        return $this->exportQuery($filters, $user)
            ->orderByDesc('letter_date')
            ->orderByDesc('id');
    }

    public function exportQuery(ExternalCaseListFilters $filters, User $user): Builder
    {
        return $this->filtered($this->cases->visibleTo($user), $filters)->select(self::COLUMNS);
    }

    public function stream(ExternalCaseListFilters $filters, User $user, int $chunk = 1000): LazyCollection
    {
        return $this->exportQuery($filters, $user)->lazyByIdDesc($chunk);
    }

    /**
     * @param  Builder<ExternalCase>  $query
     * @return Builder<ExternalCase>
     */
    private function filtered(Builder $query, ExternalCaseListFilters $filters): Builder
    {
        $query = $query
            ->when($filters->status, fn (Builder $q) => $q->where('status', $filters->status?->value))
            ->when($filters->governorateId, fn (Builder $q) => $q->where('governorate_id', $filters->governorateId))
            ->when($filters->hasOutgoingNumber(), fn (Builder $q) => $q
                ->where('outgoing_number', $filters->outgoingNumber)
                ->where('outgoing_year', $filters->effectiveYear()))
            ->when($filters->search !== null, fn (Builder $q) => $q->whereIn('external_person_id', $this->personIds((string) $filters->search)));

        return DateBasisFilter::apply($query, $filters->dateBasis, $filters->dateFrom, $filters->dateTo);
    }

    /**
     * A national id matches exactly through its unique index; anything else is a name, matched on `search_name`
     * the way the structure search matches it (FULLTEXT for long words, a word-start LIKE for short ones).
     *
     * @return Builder<ExternalPerson>
     */
    private function personIds(string $search): Builder
    {
        $query = ExternalPerson::query()->select('id');
        $nationalId = NationalId::inspect($search)->normalized;

        if ($nationalId !== null) {
            return $query->where('national_id', $nationalId);
        }

        $terms = NameSearchTerms::fromNormalized(ArabicNormalizer::forSearch($search));

        if ($terms->fulltext !== null) {
            $query->whereRaw('MATCH(search_name) AGAINST (? IN BOOLEAN MODE)', [$terms->fulltext]);
        }

        foreach ($terms->likeWords as $word) {
            [$start, $inside] = NameSearchTerms::likePatterns($word);
            $query->where(fn (Builder $name) => $name->where('search_name', 'like', $start)->orWhere('search_name', 'like', $inside));
        }

        return $query;
    }
}
