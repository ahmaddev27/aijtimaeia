<?php

/**
 * A local `docker build` sends the working folder as its context. These lines keep secrets and real data files out of it;
 * deleting one fails the build (#317). The Docker test image carries no .dockerignore, so the check skips there.
 */
beforeEach(function () {
    if (! is_file(base_path('.dockerignore'))) {
        $this->markTestSkipped('.dockerignore is not part of this image.');
    }
});

it('keeps secrets and data files out of the build context', function (string $line) {
    $lines = array_map('trim', file(base_path('.dockerignore'), FILE_IGNORE_NEW_LINES) ?: []);

    expect($lines)->toContain($line);
})->with(['.env*', 'work/', 'trial/', '*.sql', '*.sql.gz', '*.dump', '*.age', '*.xlsx', '*.xls', '*.docx', '*.pdf']);

it('does not re-include an environment file', function () {
    $lines = array_map('trim', file(base_path('.dockerignore'), FILE_IGNORE_NEW_LINES) ?: []);

    expect(array_filter($lines, fn (string $line) => str_starts_with($line, '!.env')))->toBe([]);
});
