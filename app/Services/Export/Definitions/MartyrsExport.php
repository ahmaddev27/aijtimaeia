<?php

namespace App\Services\Export\Definitions;

use App\Enums\MartyrLinkStatus;
use App\Enums\Permission;
use App\Models\Martyr;
use App\Models\User;
use App\Repositories\Contracts\MartyrRepository;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Martyrs\MartyrFilters;
use App\Services\Martyrs\MartyrFormData;
use App\Services\Martyrs\MartyrValuePresenter;
use Generator;
use Illuminate\Validation\Rule;

/** The martyr records a list filter matches, every field of the form, as Excel. */
final class MartyrsExport extends ExcelOnlyDefinition
{
    public const KEY = 'martyrs';

    private const TEXT_KEYS = ['national_id', 'agent_national_id', 'agent_phone', 'agent_phone_alt'];

    public function __construct(
        private readonly MartyrRepository $martyrs,
        private readonly MartyrValuePresenter $display,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('martyrs_admin.title');
    }

    public function fileStem(): string
    {
        return 'martyrs';
    }

    public function permissions(): array
    {
        return [Permission::MartyrsExport->value];
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'link_status' => ['nullable', Rule::enum(MartyrLinkStatus::class)],
            'bad_id' => ['nullable', 'boolean'],
        ];
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return new ExportCriteria(query: MartyrFilters::fromInput($input));
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values($this->columnHeadings());
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return ['number', 'national_id', ...MartyrFormData::FIELDS, 'spouses', 'children', 'link_status'];
    }

    public function columnHeadings(): array
    {
        $headings = [...(array) __('martyrs.attributes'), ...(array) __('martyrs_admin.columns')];

        $keys = $this->columnKeys(new ExportCriteria);

        return array_combine($keys, array_map(fn (string $key): string => (string) ($headings[$key] ?? $key), $keys));
    }

    /** Ids and phones are text so a leading zero survives. */
    public function textColumns(ExportCriteria $criteria): array
    {
        return array_keys(array_intersect($this->columnKeys($criteria), self::TEXT_KEYS));
    }

    public function filterLabels(): array
    {
        return (array) __('martyrs_admin.filters');
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return $this->filters($criteria)->used();
    }

    /** @return Generator<int, list<scalar|null>> */
    public function rows(ExportCriteria $criteria): iterable
    {
        $number = 0;

        foreach ($this->martyrs->lazy($this->filters($criteria)) as $martyr) {
            yield $this->row(++$number, $martyr);
        }
    }

    /** @return list<scalar|null> */
    private function row(int $number, Martyr $martyr): array
    {
        $data = MartyrFormData::fromMartyr($martyr);

        return [
            $number,
            $martyr->national_id,
            ...array_map(fn (string $field): ?string => $this->display->value($field, $data->fields[$field]), MartyrFormData::FIELDS),
            $this->family($data->spouses),
            $this->family($data->children),
            $martyr->link_status->label(),
        ];
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function family(array $rows): string
    {
        return implode('؛ ', array_map(
            fn (array $row): string => implode('، ', array_filter($row, fn (?string $value): bool => $value !== null)),
            $this->display->relatives($rows),
        ));
    }

    private function filters(ExportCriteria $criteria): MartyrFilters
    {
        /** @var MartyrFilters */
        return $criteria->query;
    }
}
