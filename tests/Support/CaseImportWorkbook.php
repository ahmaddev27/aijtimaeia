<?php

namespace Tests\Support;

use App\Enums\CaseImportType;
use App\Models\Governorate;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Import\CaseStudies\CaseImportMode;
use App\Services\Import\CaseStudies\ImportCorrections;
use App\Services\Import\CaseStudies\ImportExclusions;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/** Builds the import file at test time from fake values: no workbook is committed, and the files are removed at the end. */
final class CaseImportWorkbook
{
    private const SHEET_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** The invented governorate every row of a test file names unless the test says another one. */
    public const GOVERNORATE = 'محافظة الاستيراد التجريبية';

    /** @var list<string> */
    private static array $paths = [];

    /** @return list<string> the keys of the template, in the order of its columns */
    public static function keys(): array
    {
        return CaseImportColumns::TEMPLATE;
    }

    /** @return list<string> the headers of the template, in the order of its columns */
    public static function headers(): array
    {
        return array_map(fn (string $key): string => CaseImportColumns::HEADERS[$key], self::keys());
    }

    /** The invented governorate of the test files, created once per test. */
    public static function governorate(): Governorate
    {
        $governorate = Governorate::query()->firstOrCreate(
            ['name' => self::GOVERNORATE],
            ['name_normalized' => self::GOVERNORATE, 'is_active' => true],
        );
        $governorate->wasRecentlyCreated && app(LookupMapCache::class)->forgetAll();

        return $governorate;
    }

    /**
     * A data row in the order of the template; a key not given stays empty.
     *
     * @param  array<string, mixed>  $values  column key => cell
     * @return list<mixed>
     */
    public static function row(array $values): array
    {
        return array_map(fn (string $key): mixed => $values[$key] ?? null, self::keys());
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
            'governorate' => self::governorate()->name,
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
        $writer->addRow(Row::fromValues($header ?? self::headers()));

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

    /**
     * A complete row of a file of disbursed studies for a person new to the registry.
     *
     * @param  array<string, mixed>  $values  replaces the defaults
     * @return array<string, mixed>
     */
    public static function disbursedPerson(array $values = []): array
    {
        return self::newPerson(['amount' => 150, 'currency' => 'شيكل', ...$values]);
    }

    /**
     * What the check posts: the file and the type (and the day of a disbursed file), and the cells fixed on the page as the one JSON field the page sends.
     *
     * @param  array<int, array<string, string|null>>  $corrections  Excel row number => column key => text
     * @param  list<int>  $excluded  the Excel rows left out, sent as the one JSON field the page sends
     * @return array<string, mixed>
     */
    public static function checkFields(UploadedFile $file, CaseImportType $type = CaseImportType::Pending, ?string $on = null, array $corrections = [], array $excluded = []): array
    {
        return [
            'file' => $file,
            'import_type' => $type->value,
            ...($type === CaseImportType::Disbursed ? ['disbursed_on' => $on ?? '2026-02-10'] : []),
            ...($corrections === [] ? [] : ['corrections' => json_encode($corrections, JSON_UNESCAPED_UNICODE)]),
            ...($excluded === [] ? [] : ['excluded_rows' => json_encode($excluded)]),
        ];
    }

    /**
     * What the import posts: the check's fields and the hash and token the check returned for them.
     *
     * @param  array<int, array<string, string|null>>  $corrections  Excel row number => column key => text
     * @param  list<int>  $excluded  the Excel rows left out
     * @return array<string, mixed>
     */
    public static function storeFields(UploadedFile $file, CaseImportType $type = CaseImportType::Pending, ?string $on = null, ?string $hash = null, array $corrections = [], array $excluded = []): array
    {
        $fields = self::checkFields($file, $type, $on, $corrections, $excluded);
        $hash ??= (string) hash_file('sha256', $file->getRealPath());
        $mode = new CaseImportMode($type, $fields['disbursed_on'] ?? null);

        return [...$fields, 'file_sha256' => $hash, 'import_token' => $mode->token($hash, ImportCorrections::fromInput($corrections)->without(new ImportExclusions($excluded)), new ImportExclusions($excluded))];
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
