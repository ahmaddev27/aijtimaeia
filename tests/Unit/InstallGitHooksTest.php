<?php

function runHooksInstaller(bool $withGit): array
{
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hooks-'.bin2hex(random_bytes(4));
    mkdir($root.DIRECTORY_SEPARATOR.'scripts', 0777, true);
    copy(base_path('scripts/install-git-hooks.php'), $root.'/scripts/install-git-hooks.php');

    if ($withGit) {
        exec('git init -q '.escapeshellarg($root));
    }

    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/scripts/install-git-hooks.php'), $out, $status);
    $hooksPath = $withGit
        ? trim((string) shell_exec('git -C '.escapeshellarg($root).' config core.hooksPath'))
        : null;

    removeDirectory($root);

    return [$status, $hooksPath];
}

function removeDirectory(string $path): void
{
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($items as $item) {
        @chmod($item->getPathname(), 0777);
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }

    rmdir($path);
}

it('sets core.hooksPath inside a git repository', function () {
    [$status, $hooksPath] = runHooksInstaller(withGit: true);

    expect($status)->toBe(0)->and($hooksPath)->toBe('.githooks');
});

it('exits 0 without touching anything outside git', function () {
    [$status, $hooksPath] = runHooksInstaller(withGit: false);

    expect($status)->toBe(0)->and($hooksPath)->toBeNull();
});
