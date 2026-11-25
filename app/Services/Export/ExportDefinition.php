<?php

namespace App\Services\Export;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * One exportable table: its columns, its rows and who may export it. The manager does everything else
 * (permission, row limit, lock, header, writing, audit), so a definition holds no export plumbing.
 */
interface ExportDefinition
{
    /** The slug in `exports/{type}` and the table name written to the audit entry. */
    public function key(): string;

    /** The table's Arabic name, printed in the header. */
    public function title(): string;

    /** Start of the downloaded file name, in Latin letters; the time and the extension follow. */
    public function fileStem(): string;

    /** @return list<string> every one is required */
    public function permissions(): array;

    public function supportsPdf(): bool;

    /** @return array<string, mixed> validation rules of the filter query parameters */
    public function rules(): array;

    /**
     * @param  array<string, mixed>  $input  validated by `rules()`
     *
     * @throws ValidationException when the filters alone are not an acceptable export
     */
    public function criteria(array $input, User $user): ExportCriteria;

    /** @return list<string> Arabic column headings */
    public function columns(ExportCriteria $criteria): array;

    /** @return list<string> the column keys written to the audit entry */
    public function columnKeys(ExportCriteria $criteria): array;

    /** @return list<int> zero-based columns kept as text (national ID, phone) */
    public function textColumns(ExportCriteria $criteria): array;

    /** @return list<string> one Arabic line per filter in use */
    public function filterLines(ExportCriteria $criteria): array;

    /**
     * The filters in use for the audit entry, which keeps their keys and the length of free text only.
     *
     * @return array<string, mixed>
     */
    public function auditFilters(ExportCriteria $criteria): array;

    /**
     * One list per data row, lazy and in batches so memory stays flat. Money is two cells: amount, currency.
     *
     * @return iterable<list<scalar|null>>
     */
    public function rows(ExportCriteria $criteria): iterable;

    /** How many rows `rows()` yields; read only to compare with the PDF row limit. */
    public function count(ExportCriteria $criteria): int;
}
