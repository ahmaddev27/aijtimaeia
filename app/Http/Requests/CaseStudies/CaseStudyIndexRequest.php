<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\ListDateBasis;
use App\Http\Requests\CaseStudies\Concerns\ChecksDisbursedDelete;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Services\CaseStudies\CaseStudyListFilters;
use App\Services\CaseStudyListService;
use App\Support\NumericText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The filters, sort and page of the case-study list, shared by the screen and its export; access is the route's permission. */
class CaseStudyIndexRequest extends FormRequest
{
    use ChecksDisbursedDelete;

    /**
     * Hindi digits are accepted everywhere a number or a date is typed, and «15/2026» fills number and year at once.
     */
    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['outgoing_number', 'outgoing_year', 'date_from', 'date_to', 'page', 'per_page'] as $key) {
            if (is_string($this->input($key))) {
                $clean[$key] = NumericText::sanitize($this->input($key));
            }
        }

        $this->merge([...$clean, ...$this->splitNumberAndYear($clean['outgoing_number'] ?? null)]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(CaseStudyStatus::class)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'date_basis' => ['nullable', Rule::enum(ListDateBasis::class)],
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'creator_id' => ['nullable', 'integer', 'min:1'],
            'outgoing_number' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'outgoing_year' => ['nullable', 'integer', 'between:2000,2100'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'import_id' => ['nullable', 'integer', 'min:1'],
            'sender' => ['nullable', 'string', 'regex:/^(other|[1-9][0-9]{0,4})$/'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(CaseStudyListRepository::SORTS)],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['nullable', 'integer', Rule::in(CaseStudyListService::PER_PAGE_OPTIONS)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('case_studies.attributes');
    }

    public function filters(): CaseStudyListFilters
    {
        return CaseStudyListFilters::fromInput($this->validated());
    }

    /** Why the typed text cannot be searched yet, or null: the page shows it under the box, the export refuses it. */
    public function searchError(): ?string
    {
        return $this->filters()->hasUnsearchableText() ? (string) __('case_studies.errors.search_unusable') : null;
    }

    public function sortColumn(): string
    {
        return (string) ($this->validated('sort') ?? 'letter_date');
    }

    public function sortDirection(): string
    {
        return (string) ($this->validated('dir') ?? 'desc');
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? CaseStudyListService::DEFAULT_PER_PAGE);
    }

    /**
     * @return array<string, string>
     */
    private function splitNumberAndYear(?string $number): array
    {
        if ($number === null || preg_match('#^(\d+)/(\d+)$#', $number, $match) !== 1) {
            return [];
        }

        return ['outgoing_number' => $match[1], 'outgoing_year' => $match[2]];
    }
}
