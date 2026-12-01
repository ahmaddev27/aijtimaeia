<?php

namespace Tests\Support;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportDefinition;
use App\Services\Export\ProvidesTotals;
use Closure;

/** A small PDF-capable table with an amount and its currency in two columns, for the engine's own tests. */
final class FakeExportDefinition implements ExportDefinition, ProvidesTotals
{
    public const KEY = 'fake_list';

    /**
     * @param  list<scalar|null>|null  $firstRow  replaces the first row's cells (to test hostile values)
     * @param  Closure(): void|null  $onRows  runs when the rows start to be read (to simulate a failing source)
     */
    public function __construct(
        public int $rowCount = 3,
        public bool $pdf = true,
        public int $columnCount = 3,
        public ?array $firstRow = null,
        public ?Closure $onRows = null,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return 'قائمة تجريبية';
    }

    public function fileStem(): string
    {
        return 'fake-list';
    }

    public function permissions(): array
    {
        return [Permission::ReportsExport->value];
    }

    public function supportsPdf(): bool
    {
        return $this->pdf;
    }

    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:50']];
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return new ExportCriteria($input);
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_slice(['الاسم', 'المبلغ', 'العملة', 'الحالة', 'الملاحظة', 'القاطع', 'المنطقة', 'المهمة'], 0, $this->columnCount);
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return array_slice(['name', 'amount', 'currency', 'status', 'note', 'sector', 'region', 'task'], 0, $this->columnCount);
    }

    public function columnHeadings(): array
    {
        return array_combine($this->columnKeys(new ExportCriteria([])), $this->columns(new ExportCriteria([])));
    }

    public function filterLabels(): array
    {
        return ['q' => 'نص البحث', 'status' => 'الحالة'];
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [];
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return $criteria->input;
    }

    public function rows(ExportCriteria $criteria): iterable
    {
        $this->onRows === null || ($this->onRows)();

        for ($i = 1; $i <= $this->rowCount; $i++) {
            $row = ['اسم '.$i, 10 + $i, 'USD', 'قيد الانتظار', 'ملاحظة طويلة نسبيا للصف '.$i, 'قاطع', 'منطقة', 'مهمة'];

            yield $i === 1 && $this->firstRow !== null ? $this->firstRow : array_slice($row, 0, $this->columnCount);
        }
    }

    public function count(ExportCriteria $criteria): int
    {
        return $this->rowCount;
    }

    public function totalRows(ExportCriteria $criteria): array
    {
        return [['الإجمالي', '60', 'USD']];
    }
}
