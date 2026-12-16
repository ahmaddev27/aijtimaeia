<?php

namespace Tests\Support;

use App\Services\Import\CaseStudies\CaseImportColumns;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/** Builds the import file at test time from fake values: no workbook is committed, and the files are removed at the end. */
final class CaseImportWorkbook
{
    private const SHEET_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** @var list<string> */
    private static array $paths = [];

    /**
     * A data row in the order of the template; a key not given stays empty.
     *
     * @param  array<string, mixed>  $values  column key => cell
     * @return list<mixed>
     */
    public static function row(array $values): array
    {
        return array_map(fn (string $key): mixed => $values[$key] ?? null, array_keys(CaseImportColumns::HEADERS));
    }

    /**
     * A complete row for a person who is new to the registry: every required value is there.
     *
     * @param  array<string, mixed>  $values  replaces the defaults
     * @return array<string, mixed>
     */
    public static function newPerson(array $values = []): array
    {
        return [
            'national_id' => FakeNationalId::withChecksum(),
            'full_name' => 'اسم تجريبي للاستيراد',
            'gender' => 'ذكر',
            'marital_status' => 'متزوج',
            'family_size' => 5,
            'housing_type' => 'ملك',
            'case_description' => 'وصف حالة تجريبي',
            'sender' => 'جهة الاستيراد التجريبية',
            ...$values,
        ];
    }

    /**
     * Writes a workbook and returns its path.
     *
     * @param  list<list<mixed>>  $rows  data rows in template order
     * @param  list<string>|null  $header  the header row, the template's by default
     */
    public static function write(array $rows, ?array $header = null, string $sheet = CaseImportColumns::SHEET): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'case-import-'.bin2hex(random_bytes(6)).'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($sheet);
        $writer->addRow(Row::fromValues($header ?? array_values(CaseImportColumns::HEADERS)));

        foreach ($rows as $row) {
            $writer->addRow(self::toRow($row));
        }

        $writer->close();
        self::$paths[] = $path;

        return $path;
    }

    /**
     * A date cell needs a date format, as in a real workbook; without it Excel stores only a serial number.
     *
     * @param  list<mixed>  $values
     */
    private static function toRow(array $values): Row
    {
        $dateStyle = (new Style)->withFormat('yyyy-mm-dd');

        return new Row(array_map(
            fn (mixed $value): Cell => Cell::fromValue($value, $value instanceof DateTimeInterface ? $dateStyle : null),
            $values,
        ));
    }

    /** @param  list<list<mixed>>  $rows */
    public static function upload(array $rows, ?array $header = null): UploadedFile
    {
        return new UploadedFile(self::write($rows, $header), 'cases.xlsx', self::SHEET_TYPE, null, true);
    }

    public static function cleanup(): void
    {
        foreach (self::$paths as $path) {
            is_file($path) && unlink($path);
        }
        self::$paths = [];
    }
}
