<?php

use App\Services\Import\AliasEntryLoader;

it('returns no seeded entries when the seed file is missing, as in the production image', function () {
    $loader = new AliasEntryLoader(sys_get_temp_dir().'/missing-lookup-aliases-'.uniqid().'.php');

    expect($loader->seeded())->toBe([]);
});

it('reads the seeded entries from the repository file by default', function () {
    expect((new AliasEntryLoader)->seeded())->not->toBeEmpty();
});
