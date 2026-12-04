<?php

use App\Models\LookupAlias;
use App\Models\Person;
use App\Services\DataCopy\SqlDumpStreamer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\CommittedData;
use Tests\Support\DataCopyFixtures;

// mysqldump reads through its own connection, so the rows must be committed.
uses(DatabaseTruncation::class);

beforeEach(function () {
    CommittedData::track();
    if (trim((string) shell_exec('command -v mysqldump 2>/dev/null')) === '') {
        $this->markTestSkipped('mysqldump is not installed on this machine.');
    }
});

afterAll(fn () => CommittedData::purge());

it('streams a valid gzip dump with CREATE TABLE and INSERT INTO for the eight tables', function () {
    DataCopyFixtures::seedRegistry();
    LookupAlias::factory()->create();

    $dump = '';
    app(SqlDumpStreamer::class)->stream(function (string $chunk) use (&$dump): void {
        $dump .= $chunk;
    });
    $sql = gzdecode($dump);

    expect($sql)->not->toBeFalse();
    foreach (SqlDumpStreamer::TABLES as $table) {
        expect($sql)->toContain("CREATE TABLE `$table`")->toContain("INSERT INTO `$table`");
    }
    expect($sql)->not->toContain('CREATE TABLE `users`');
});

it('keeps the deleted people in the dump', function () {
    DataCopyFixtures::seedRegistry();

    $dump = '';
    app(SqlDumpStreamer::class)->stream(function (string $chunk) use (&$dump): void {
        $dump .= $chunk;
    });

    expect(gzdecode($dump))->toContain(Person::onlyTrashed()->value('national_id'));
});
