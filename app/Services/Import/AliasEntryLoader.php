<?php

namespace App\Services\Import;

/**
 * Reads the alias entries of a run: the seeded file in the repository (reference names only) and an optional local
 * UTF-8 CSV `type,governorate,alias,target` that never enters the repository (docs/DATA_MODEL.md 6.6).
 */
final class AliasEntryLoader
{
    private const HEADER = ['type', 'governorate', 'alias', 'target'];

    private const MAX_LENGTH = 190;

    public function __construct(private readonly ?string $seededPath = null) {}

    /** @return list<AliasEntry> */
    public function seeded(): array
    {
        $path = $this->seededPath ?? database_path('seeders/data/lookup_aliases.php');

        // The production image ships no seeders; the lookup_aliases table already holds these entries.
        if (! is_file($path)) {
            return [];
        }

        $entries = require $path;

        return array_map(fn (array $e): AliasEntry => new AliasEntry($e['type'], $e['scope'], $e['alias'], $e['target']), $entries);
    }

    /**
     * @return list<AliasEntry>
     *
     * @throws ImportException with a fixed message that never echoes a value of the file
     */
    public function fromCsv(string $path): array
    {
        $handle = is_file($path) && is_readable($path) ? fopen($path, 'rb') : false;
        $handle === false && throw ImportException::aliasFile('الملف غير موجود أو غير مقروء');

        try {
            return $this->parse($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     * @return list<AliasEntry>
     */
    private function parse($handle): array
    {
        $header = fgetcsv($handle, escape: '');
        $header = is_array($header) ? array_map(fn ($c): string => trim(ltrim((string) $c, "\xEF\xBB\xBF")), $header) : [];
        $header === self::HEADER || throw ImportException::aliasFile('رأس الملف يجب أن يكون type,governorate,alias,target');

        $entries = [];
        $line = 1;

        while (($cells = fgetcsv($handle, escape: '')) !== false) {
            $line++;

            if ($cells === [null]) {
                continue;
            }

            $entries[] = $this->entry($cells, $line);
        }

        return $entries;
    }

    /** @param  array<int, string|null>  $cells */
    private function entry(array $cells, int $line): AliasEntry
    {
        [$type, $scope, $alias, $target] = array_map(fn ($c): string => trim((string) $c), array_pad($cells, 4, ''));
        $fail = fn (string $reason): ImportException => ImportException::aliasFile("{$reason} (السطر {$line})");

        in_array($type, LookupResolver::TYPES, true) || throw $fail('نوع غير معروف');
        ($alias === '' || $target === '') && throw $fail('الاسم البديل أو الهدف فارغ');
        (mb_strlen($alias) > self::MAX_LENGTH || mb_strlen($target) > self::MAX_LENGTH) && throw $fail('نص أطول من المسموح');
        ($scope !== '' && $type !== LookupResolver::SECTOR) && throw $fail('النطاق بالمحافظة مسموح للقواطع فقط');

        return new AliasEntry($type, $scope === '' ? null : $scope, $alias, $target, local: true);
    }
}
