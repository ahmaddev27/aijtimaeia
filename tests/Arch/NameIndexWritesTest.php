<?php

use App\Services\Import\DatabasePersonWriter;

// On MySQL 8.4 InnoDB a multi-row INSERT ... ON DUPLICATE KEY UPDATE that changes a FULLTEXT column re-indexes only the
// last row of the statement, so the other people vanish from the name search (#385). Use App\Support\BulkUpdateByKey.
const NAME_INDEX_COLUMNS = ['search_name', 'other_names', 'other_search_names'];

/** @return list<string> the upsert statements on persons under app/ */
function personsUpsertStatements(): array
{
    $found = [];
    $pattern = '/(?:DB::table\(\s*[\'"]persons[\'"]\s*\)|\bPerson::(?:query\(\)\s*->\s*)?)[^;]*?->\s*upsert\([^;]*;|\bPerson::upsert\([^;]*;/s';

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php' && preg_match_all($pattern, file_get_contents($file->getPathname()), $matches) > 0) {
            array_push($found, ...$matches[0]);
        }
    }

    return $found;
}

it('never upserts a name-index column of persons', function () {
    $offenders = array_filter(personsUpsertStatements(), function (string $statement): bool {
        foreach (NAME_INDEX_COLUMNS as $column) {
            if (str_contains($statement, $column)) {
                return true;
            }
        }

        return false;
    });

    expect($offenders)->toBe([]);
});

it('never lists a name-index column among the columns the import writer upserts on persons', function () {
    $columns = (new ReflectionClassConstant(DatabasePersonWriter::class, 'FILL_COLUMNS'))->getValue();

    expect(array_intersect($columns, [...NAME_INDEX_COLUMNS, 'full_name']))->toBe([]);
});
