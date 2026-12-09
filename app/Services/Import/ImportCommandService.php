<?php

namespace App\Services\Import;

use App\Enums\RoleSource;
use App\Services\Lookups\LookupMapCache;
use App\Support\DataVersion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Coordinates one persons:import run: refusals, the lock, loading the maps, reading the three files one after
 * the other, writing batch by batch, and the after-commit cleanup (docs/DATA_MODEL.md 6.1).
 */
final class ImportCommandService
{
    private const LOCK = 'persons-import';

    public function __construct(
        private readonly SheetReader $reader,
        private readonly ImportFileLocator $locator,
        private readonly LookupMapCache $lookups,
    ) {}

    /** @throws ImportException */
    public function run(ImportOptions $options): ImportReport
    {
        app()->environment('production') && throw ImportException::production();

        $files = $this->locator->locate($options);
        $lock = Cache::lock(self::LOCK, (int) config('import.lock_seconds'));
        $lock->get() || throw ImportException::locked();

        try {
            return $this->execute($options, $files);
        } finally {
            $lock->release();
        }
    }

    /** @param  array<string, string>  $files */
    private function execute(ImportOptions $options, array $files): ImportReport
    {
        $entries = $this->aliasEntries($options);

        $discovery = new DiscoveryReport;
        $report = new ImportReport($options->dryRun, $discovery);
        $writer = $options->dryRun ? new NullPersonWriter : new DatabasePersonWriter;
        $state = new ImportState;
        $lookups = new LookupResolver;

        (new ImportStateLoader)->load($state);
        $lookups->load();
        $lookups->useAliasEntries($entries);
        $state->files = array_map(basename(...), $files);

        $engine = $this->engine($state, $lookups, $report);
        $writer->startRun($this->fileInfo($files));

        try {
            $this->process($files, $engine, $writer, $report, $discovery);
        } catch (ImportException $e) {
            // Earlier batches stay committed, so caches and data_version must still be refreshed.
            $options->dryRun || $this->afterCommit();

            throw $e;
        }

        $report->note(ImportReport::ALIASES_FROM_FILE, $lookups->localAliasesApplied());
        $writer->persistAliases($lookups->persistableAliases());
        $writer->finish($report);
        $options->dryRun || $this->afterCommit();
        Log::info('persons:import finished', ['dry_run' => $options->dryRun] + $report->counters());

        return $report;
    }

    /**
     * The seeded entries, then the local file's, which replace a seeded entry with the same key. Read first, so a bad
     * file fails the run before anything is written.
     *
     * @return list<AliasEntry>
     */
    private function aliasEntries(ImportOptions $options): array
    {
        $loader = new AliasEntryLoader;

        return [...$loader->seeded(), ...($options->aliases === null ? [] : $loader->fromCsv($options->aliases))];
    }

    private function engine(ImportState $state, LookupResolver $lookups, ImportReport $report): MergeEngine
    {
        $reviews = new ReviewCollector($state, $report);

        return new MergeEngine(
            $state, $lookups, $report, new RowResolver($lookups, $report), new PersonMatcher($state, $report),
            new PersonMerger($lookups, $reviews, $state), new RoleBuilder($state, $reviews), $reviews,
        );
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, array{name: string, size: int}>
     */
    private function fileInfo(array $files): array
    {
        return array_map(fn (string $path): array => ['name' => basename($path), 'size' => (int) filesize($path)], $files);
    }

    /** @param  array<string, string>  $files */
    private function process(array $files, MergeEngine $engine, PersonWriter $writer, ImportReport $report, DiscoveryReport $discovery): void
    {
        $batch = 0;
        $source = '';

        try {
            foreach ($files as $source => $path) {
                $batch = $this->processFile($path, RoleSource::from($source), $engine, $writer, $report, $discovery, $batch);
            }
        } catch (Throwable $e) {
            // Exception messages can carry SQL bindings, so only the class is logged and a fixed message is stored.
            Log::error('persons:import failed', ['exception' => $e::class, 'source' => $source, 'batch' => $batch]);
            $failure = ImportException::batchFailed($source, $batch);
            $writer->fail($report, $failure->getMessage());

            throw $failure;
        }
    }

    private function processFile(string $path, RoleSource $source, MergeEngine $engine, PersonWriter $writer, ImportReport $report, DiscoveryReport $discovery, int $batch): int
    {
        $size = (int) config('import.batch_size');
        $rows = [];

        foreach ($this->reader->read($path, $source, $discovery) as $row) {
            $rows[] = $row;

            if (count($rows) >= $size) {
                $this->flush($rows, $engine, $writer, $report);
                $batch++;
                $rows = [];
            }
        }

        $rows === [] || $this->flush($rows, $engine, $writer, $report);

        return $rows === [] ? $batch : $batch + 1;
    }

    /** @param  list<MappedRow>  $rows */
    private function flush(array $rows, MergeEngine $engine, PersonWriter $writer, ImportReport $report): void
    {
        $engine->commit($engine->processBatch($rows), $writer);
        $writer->progress($report);
    }

    private function afterCommit(): void
    {
        $this->forgetLookupCaches();
        DataVersion::bump();
    }

    /** The reference maps of docs/DATA_MODEL.md section 8. */
    private function forgetLookupCaches(): void
    {
        $this->lookups->forgetAll();
    }
}
