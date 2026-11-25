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

    /**
     * Keeps the alias entries of the run in lookup_aliases once their targets exist; an existing row (for example one an
     * admin added) is never overwritten.
     *
     * @param  list<array{type: string, scope_id: int, alias: string, alias_normalized: string, target_id: int}>  $aliases
     */
    public function persistAliases(array $aliases): void;

    public function finish(ImportReport $report): void;

    /** @param  string  $message  never contains personal data */
    public function fail(ImportReport $report, string $message): void;
}
