<?php

namespace App\Services\Import;

/**
 * Where the decisions of the MergeEngine go. A dry run uses the Null implementation, a real run the database one.
 */
interface PersonWriter
{
    /** @param  array<string, array{name: string, size: int}>  $files  keyed by source */
    public function startRun(array $files): void;

    /**
     * Writes one batch in a single transaction and gives the new people their real ids.
     *
     * @return array<int, int> temporary reference id => real id (empty when nothing was created)
     */
    public function flush(ChangeSet $set): array;

    /** Called after each batch so a failed run still shows how far it got. */
    public function progress(ImportReport $report): void;

    public function finish(ImportReport $report): void;

    /** @param  string  $message  never contains personal data */
    public function fail(ImportReport $report, string $message): void;
}
