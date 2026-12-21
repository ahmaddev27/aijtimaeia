<?php

namespace App\Services\Councils;

use App\Support\ArabicNormalizer;
use App\Support\NationalId;
use App\Support\PhoneNormalizer;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;

/**
 * Reads the first sheet of the list in streaming mode. OpenSpout does not parse cell styles, so a file whose styles a
 * strict reader rejects still opens. Columns are found by their header text after ArabicNormalizer::forSearch, so the
 * hamza of «الإسم», extra spaces and the column order do not matter.
 */
final class CouncilsSheetReader
{
    public const MAX_ROWS = 5000;

    private const NAME_LIMIT = 190;

    private const ADDRESS_LIMIT = 255;

    /** Fixed keys the cells are stored under in source_records.raw_data; the name key holds «الاسم» so the other-names search finds it. */
    private const KEYS = [
        'serial' => 'الرقم', 'name' => 'الاسم رباعي', 'id' => 'رقم الهوية', 'phone' => 'رقم الجوال',
        'address' => 'مكان النزوح', 'governorate' => 'المحافظة',
    ];

    /** Patterns on the normalized header (ة becomes ه, أ and إ become ا). */
    private const PATTERNS = [
        'serial' => '/^(الرقم|م)$/u', 'name' => '/^الاسم/u', 'id' => '/هويه/u', 'phone' => '/جوال/u',
        'address' => '/النزوح/u', 'governorate' => '/^المحافظه/u',
    ];

    private const REQUIRED = ['name', 'id', 'phone'];

    /** @throws CouncilsMergeException when the file cannot be read, a required column is missing or it is too long */
    public function read(string $path): CouncilsFile
    {
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $reader->open($path);
        } catch (OpenSpoutException) {
            throw CouncilsMergeException::fileNotReadable();
        }

        try {
            return $this->readFirstSheet($reader, $path);
        } catch (OpenSpoutException) {
            throw CouncilsMergeException::fileNotReadable();
        } finally {
            $reader->close();
        }
    }

    /** Only the first sheet is read; a file with more says so, so nobody expects the others to be merged. */
    private function readFirstSheet(Reader $reader, string $path): CouncilsFile
    {
        $file = null;
        $sheets = 0;

        foreach ($reader->getSheetIterator() as $sheet) {
            $sheets++;
            $file ??= $this->readSheet($sheet, $path);
        }

        $file === null && throw CouncilsMergeException::fileNotReadable();

        return $sheets > 1 ? $file->withWarning('الملف فيه '.$sheets.' أوراق، قُرئت الورقة الأولى فقط.') : $file;
    }

    private function readSheet(Sheet $sheet, string $path): CouncilsFile
    {
        $columns = null;
        $warnings = [];
        $rows = [];

        foreach ($sheet->getRowIterator() as $number => $row) {
            $cells = array_values($row->toArray());

            if ($this->isBlank($cells)) {
                continue;
            }

            if ($columns === null) {
                $columns = $this->columns($cells);
                $warnings = $this->headerWarnings($cells, $columns);

                continue;
            }

            $rows[] = $this->row($columns, $number, $cells);
            count($rows) > self::MAX_ROWS && throw CouncilsMergeException::tooManyRows(self::MAX_ROWS);
        }

        $columns === null && throw CouncilsMergeException::fileNotReadable();

        return new CouncilsFile(basename($path), (int) filesize($path), $sheet->getName(), $rows, isset($columns['governorate']), $warnings);
    }

    /**
     * @param  list<mixed>  $header
     * @param  array<string, int>  $columns
     * @return list<string>
     */
    private function headerWarnings(array $header, array $columns): array
    {
        if (isset($columns['governorate'])) {
            return [];
        }

        foreach ($header as $cell) {
            if (str_contains(ArabicNormalizer::forSearch(self::text($cell)), 'محافظ')) {
                return ['في الملف عنوان عمود يشبه المحافظة لكنه لا يطابق اسمها، فلم يُقرأ.'];
            }
        }

        return [];
    }

    /**
     * @param  list<mixed>  $header
     * @return array<string, int> field => cell index
     */
    private function columns(array $header): array
    {
        $found = [];

        foreach ($header as $index => $cell) {
            $text = ArabicNormalizer::forSearch(self::text($cell));

            foreach (self::PATTERNS as $field => $pattern) {
                isset($found[$field]) || preg_match($pattern, $text) !== 1 || $found[$field] = $index;
            }
        }

        $missing = array_diff(self::REQUIRED, array_keys($found));
        $missing === [] || throw CouncilsMergeException::missingColumns(array_map(fn (string $field): string => self::KEYS[$field], array_values($missing)));

        return $found;
    }

    /**
     * @param  array<string, int>  $columns
     * @param  list<mixed>  $cells
     */
    private function row(array $columns, int $number, array $cells): CouncilRow
    {
        $cell = fn (string $field): mixed => isset($columns[$field]) ? ($cells[$columns[$field]] ?? null) : null;
        $raw = [];

        foreach (array_keys($columns) as $field) {
            $raw[self::KEYS[$field]] = self::text($cell($field));
        }

        $name = mb_substr(ArabicNormalizer::forDisplay(self::text($cell('name'))), 0, self::NAME_LIMIT);
        $address = mb_substr(ArabicNormalizer::forDisplay(self::text($cell('address'))), 0, self::ADDRESS_LIMIT);
        $phone = PhoneNormalizer::normalize($cell('phone'));

        return new CouncilRow(
            $number, $raw[self::KEYS['serial']] ?? '', $name, ArabicNormalizer::forSearch($name), NationalId::inspect($cell('id')),
            $phone, $phone === null && self::text($cell('phone')) !== '', $address === '' ? null : $address,
            $raw[self::KEYS['governorate']] ?? '', $raw, hash('sha256', json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
        );
    }

    /** @param  list<mixed>  $cells */
    private function isBlank(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== null && (! is_string($cell) || trim($cell) !== '')) {
                return false;
            }
        }

        return true;
    }

    private static function text(mixed $cell): string
    {
        return match (true) {
            is_string($cell) => trim($cell),
            is_int($cell) => (string) $cell,
            is_float($cell) => is_finite($cell) && floor($cell) === $cell ? sprintf('%.0f', $cell) : (string) $cell,
            default => '',
        };
    }
}
