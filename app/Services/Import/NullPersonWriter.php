<?php

namespace App\Services\Import;

/** Writes nothing: new values keep their temporary negative ids, which is all a dry run needs. */
final class NullPersonWriter implements PersonWriter
{
    public function startRun(array $files): void {}

    public function flush(ChangeSet $set): array
    {
        foreach ($set->newPersons as $person) {
            $person->isNew = false;
        }

        return [];
    }

    public function progress(ImportReport $report): void {}

    public function persistAliases(array $aliases): void {}

    public function finish(ImportReport $report): void {}

    public function fail(ImportReport $report, string $message): void {}
}
