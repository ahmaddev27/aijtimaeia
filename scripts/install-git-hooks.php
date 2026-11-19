<?php

/**
 * Points git at the versioned hooks in .githooks.
 *
 * Runs from composer's post-install/post-update scripts. It must never fail the
 * install: Docker builds and archive downloads have no .git folder.
 */
$root = dirname(__DIR__);

if (! file_exists($root.'/.git')) {
    exit(0);
}

$command = sprintf('git -C %s config core.hooksPath .githooks', escapeshellarg($root));
exec($command.' 2>&1', $output, $status);

if ($status !== 0) {
    fwrite(STDERR, "install-git-hooks: could not set core.hooksPath (git unavailable?), skipping.\n");
}

exit(0);
