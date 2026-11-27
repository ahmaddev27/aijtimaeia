<?php

declare(strict_types=1);

// Product decision: the organisation's people are called «الهيكل», never «الأشخاص».
// Keep this allow-list empty unless a place genuinely must keep the old word (relative path => reason).
it('never shows the plural «الأشخاص» to a user', function (): void {
    $allowList = [];
    $root = str_replace('\\', '/', base_path());
    $offenders = [];

    foreach (['lang/ar', 'resources/js', 'app'] as $dir) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $relative = substr($path, strlen($root) + 1);
            $isSource = preg_match('/\.(php|tsx?)$/', $path) === 1;
            $isTest = preg_match('/\.test\.tsx?$/', $path) === 1;

            if (! $isSource || $isTest || array_key_exists($relative, $allowList)) {
                continue;
            }
            if (preg_match('/[أا]شخاص/u', (string) file_get_contents($path)) === 1) {
                $offenders[] = $relative;
            }
        }
    }

    expect($offenders)->toBe([]);
});
