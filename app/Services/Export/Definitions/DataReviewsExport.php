<?php

namespace App\Services\Export\Definitions;

use App\Enums\DataReviewResolution;
use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\DataReviewRepository;
use App\Services\DataReview\DataReviewFilters;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use Generator;
use Illuminate\Validation\Rule;

/** The data review list (FR-IMP-10), filtered by status, type and field like the screen. */
final class DataReviewsExport extends ExcelOnlyDefinition
{
    public const KEY = 'data_reviews';

    private const COLUMN_KEYS = [
        'id', 'type', 'status', 'field', 'existing_value', 'incoming_value',
        'existing_source', 'incoming_source', 'person', 'resolution',
    ];

    public function __construct(private readonly DataReviewRepository $reviews) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('data_reviews.export.table');
    }

    public function fileStem(): string
    {
        return 'data-reviews';
    }

    public function permissions(): array
    {
        return [Permission::DataReviewManage->value];
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(DataReviewStatus::class)],
            'type' => ['nullable', Rule::enum(DataReviewType::class)],
            'field' => ['nullable', 'string', Rule::in(array_keys((array) trans('data_reviews.fields')))],
        ];
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return $this->forFilters(new DataReviewFilters(
            DataReviewStatus::tryFrom((string) ($input['status'] ?? '')) ?? DataReviewStatus::Open,
            DataReviewType::tryFrom((string) ($input['type'] ?? '')),
            ($input['field'] ?? null) ?: null,
        ));
    }

    public function forFilters(DataReviewFilters $filters): ExportCriteria
    {
        return new ExportCriteria(query: $filters);
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values((array) __('data_reviews.export.columns'));
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::COLUMN_KEYS;
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [];
    }

    public function filterLines(ExportCriteria $criteria): array
    {
        $filters = $this->filters($criteria);
        $lines = [__('data_reviews.export.filter_status').' '.$filters->status->label()];
        $filters->type === null || $lines[] = __('data_reviews.export.filter_type').' '.$filters->type->label();
        $filters->field === null || $lines[] = __('data_reviews.export.filter_field').' '.__('data_reviews.fields.'.$filters->field);

        return $lines;
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return $this->filters($criteria)->toQuery();
    }

    /** @return Generator<int, list<string|int|null>> */
    public function rows(ExportCriteria $criteria): iterable
    {
        foreach ($this->reviews->cursor($this->filters($criteria)) as $review) {
            yield [
                $review->id, $review->type->label(), $review->status->label(),
                $review->field === null ? null : __('data_reviews.fields.'.$review->field),
                $review->existing_value, $review->incoming_value,
                $review->existing_source?->label(), $review->incoming_source?->label(),
                $review->person?->full_name,
                $review->resolution === null ? null : DataReviewResolution::tryFrom($review->resolution)?->label(),
            ];
        }
    }

    private function filters(ExportCriteria $criteria): DataReviewFilters
    {
        /** @var DataReviewFilters */
        return $criteria->query;
    }
}
