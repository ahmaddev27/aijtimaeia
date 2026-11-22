<?php

namespace App\Services\Import;

use App\Enums\RoleSource;

/** Finds the three workbooks of a run before anything is read (docs/DATA_MODEL.md 6.1). */
final class ImportFileLocator
{
    /**
     * @return array<string, string> source value => absolute path, in processing order
     *
     * @throws ImportException when one of the three files is missing
     */
    public function locate(ImportOptions $options): array
    {
        $names = ['main' => $options->main, 'allowance' => $options->allowance, 'leadership' => $options->leadership];
        $found = [];

        foreach ([RoleSource::Main, RoleSource::Allowance, RoleSource::Leadership] as $source) {
            $found[$source->value] = $this->find($options->path, $source, $names[$source->value]);
        }

        return $found;
    }

    private function find(string $dir, RoleSource $source, ?string $name): string
    {
        $path = $name === null ? $this->byPattern($dir, (string) config('import.file_patterns.'.$source->value)) : $dir.DIRECTORY_SEPARATOR.$name;

        return $path !== null && is_file($path) ? $path : throw ImportException::missingFile($source->value);
    }

    private function byPattern(string $dir, string $pattern): ?string
    {
        $regex = '/^'.str_replace('\*', '.*', preg_quote($pattern, '/')).'$/u';

        foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $file) {
            if (preg_match($regex, $file) === 1 && ! str_starts_with($file, '~$')) {
                return $dir.DIRECTORY_SEPARATOR.$file;
            }
        }

        return null;
    }
}
