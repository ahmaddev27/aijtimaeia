<?php

/**
 * Alternative spellings of reference values. `scope` is the governorate name for a sector alias (null = global);
 * `target` is the reference value the alias stands for. Reference names only, never personal data.
 *
 * The real aliases live in a local CSV outside the repository, passed to the import with `--aliases=<csv>`
 * (docs/DATA_MODEL.md 6.6). The entry below is an invented example that keeps the seeder and its test working.
 */
return [
    ['type' => 'sector', 'scope' => 'بيرسالم', 'alias' => 'وسط', 'target' => 'وسط بيرسالم'],
];
