<?php

// UserObserver cycles remember_token when a password changes, a 2FA secret is wiped or an account is disabled.
// A query-builder write never fires model events, so it would leave every remembered device alive.
it('never writes to users behind the UserObserver', function () {
    $forbidden = [
        "DB::table('users')" => "/DB::table\(\s*['\"]users['\"]/",
        'User::query()->update(' => '/User::query\(\)\s*(->\s*(where|whereKey|whereIn|whereNot|withoutGlobalScopes)[A-Za-z]*\([^;]*?\)\s*)*->\s*(update|upsert|increment|decrement)\(/s',
        'User::where(...)->update(' => '/User::(where|whereKey|whereIn)[A-Za-z]*\([^;]*?\)\s*->\s*(update|upsert)\(/s',
    ];

    $offenders = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $source = file_get_contents($file->getPathname());
        foreach ($forbidden as $label => $pattern) {
            if (preg_match($pattern, $source) === 1) {
                $offenders[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()).': '.$label;
            }
        }
    }

    expect($offenders)->toBe([]);
});
