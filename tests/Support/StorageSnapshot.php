<?php

namespace Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class StorageSnapshot
{
    /**
     * Every file under storage/ except logs and compiled views, which change on their own.
     *
     * @return list<string>
     */
    public static function files(): array
    {
        $files = [];
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(storage_path(), FilesystemIterator::SKIP_DOTS));

        foreach ($entries as $file) {
            if (! preg_match('#[\\/](logs|views)[\\/]#', $file->getPathname())) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
