<?php

namespace App\Services;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\ListDateBasis;
use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Services\CaseStudies\CaseStudyListFilters;
use App\Services\CaseStudies\CaseStudyListRows;
use App\Services\Correspondences\StudyCorrespondenceService;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** What the case-study list screen shows: one page of rows (filtered, sorted from the allow-list) and the filter options. */
class CaseStudyListService
{
    public const PER_PAGE_OPTIONS = [25, 50, 100];

    public const DEFAULT_PER_PAGE = 50;

    private const PERSON_TAB_LIMIT = 50;

    public function __construct(
        private readonly CaseStudyListRepository $studies,
        private readonly CaseStudyListRows $rows,
        private readonly LookupMapCache $lookups,
        private readonly CorrespondenceRepository $letters,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}
     */
    public function page(CaseStudyListFilters $filters, string $sort, string $direction, int $perPage, bool $withLetters = false): array
    {
        $perPage = min($perPage, max(self::PER_PAGE_OPTIONS));
        $page = $this->studies->paginate($filters, $sort, $direction, $perPage);
        $shaped = $this->shape($page);

        return $withLetters ? $this->withLetters($shaped) : $shaped;
    }

    /**
     * The studies of one person for the person page (latest 50).
     *
     * @return list<array<string, mixed>>
     */
    public function ofPerson(int $personId): array
    {
        return $this->rows->present($this->studies->ofPerson($personId, self::PERSON_TAB_LIMIT));
    }

    /**
     * @return array{statuses: list<array{value: string, label: string}>, currencies: list<array{value: string, label: string}>, date_bases: list<array{value: string, label: string}>, sheet_bases: array<string, string>, governorates: list<array{id: int, name: string}>, creators: list<array{id: int, name: string}>, committees: list<array{id: int, name: string}>}
     */
    public function options(): array
    {
        return [
            'statuses' => array_map(fn (CaseStudyStatus $status): array => ['value' => $status->value, 'label' => $status->label()], CaseStudyStatus::cases()),
            'currencies' => array_map(fn (Currency $currency): array => ['value' => $currency->value, 'label' => $currency->label()], Currency::cases()),
            'date_bases' => ListDateBasis::options(ListDateBasis::cases()),
            'sheet_bases' => $this->sheetBases(),
            'governorates' => collect($this->lookups->governorates())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            'creators' => $this->studies->creatorOptions(),
            'committees' => collect($this->lookups->committees())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
        ];
    }

    /**
     * The date label that decides a month of the contact sheet, by status value; «» is every other status.
     *
     * @return array<string, string>
     */
    private function sheetBases(): array
    {
        $bases = ['' => ListDateBasis::forStatus(null)->label()];

        foreach (CaseStudyStatus::cases() as $status) {
            $bases[$status->value] = ListDateBasis::forStatus($status)->label();
        }

        return $bases;
    }

    /**
     * The numbers of the correspondences each disbursed row is already in (#280), one query for the page, so the
     * selection column can say «سبق إدراجها»; and what each row can do about a letter (#363), from its status alone.
     *
     * @param  array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}  $shaped
     * @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}
     */
    private function withLetters(array $shaped): array
    {
        $disbursed = collect($shaped['data'])->filter(fn (array $row): bool => $row['status']['value'] === CaseStudyStatus::Disbursed->value);
        $numbers = $this->letters->numbersOfStudies($disbursed->pluck('id')->map(fn ($id): int => (int) $id)->values()->all());
        $shaped['data'] = array_map(fn (array $row): array => $row + ['correspondence_numbers' => $numbers[(int) $row['id']] ?? [], 'send_mode' => StudyCorrespondenceService::modeOf($row['status']['value'])], $shaped['data']);

        return $shaped;
    }

    /**
     * @param  LengthAwarePaginator<int, CaseStudy>  $page
     * @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}
     */
    private function shape(LengthAwarePaginator $page): array
    {
        return [
            'data' => $this->rows->present($page->items()),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }
}
