<?php

namespace App\Services\Councils;

use App\Enums\RoleSource;
use App\Services\Import\ImportException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Merges the council members list into the person registry once (persons:merge-list). A dry run plans and counts; a real
 * run reads, plans and writes in ONE transaction with the people's rows locked, so a staff edit made meanwhile is not
 * overwritten and a failure leaves nothing behind. It shares the lock of persons:import: the two never run together.
 */
final class CouncilsMergeService
{
    private const LOCK = 'persons-import';

    public function __construct(
        private readonly CouncilsSheetReader $reader,
        private readonly CouncilsStateLoader $loader,
        private readonly CouncilsPlanner $planner,
        private readonly CouncilsWriter $writer,
    ) {}

    /**
     * @throws CouncilsMergeException
     * @throws ImportException when a local alias file cannot be read
     */
    public function run(CouncilsOptions $options): CouncilsReport
    {
        $options->source === RoleSource::Councils || throw CouncilsMergeException::unsupportedSource();

        $lock = Cache::lock(self::LOCK, (int) config('import.lock_seconds'));
        $lock->get() || throw CouncilsMergeException::locked();

        try {
            $file = $this->reader->read($options->path);

            return $options->dryRun ? $this->dryRun($file, $options) : $this->apply($file, $options);
        } finally {
            $lock->release();
        }
    }

    private function dryRun(CouncilsFile $file, CouncilsOptions $options): CouncilsReport
    {
        $state = $this->loader->load($file, $options->source, $options->aliasFiles);

        return $this->planner->plan($file, $state, true)->report;
    }

    private function apply(CouncilsFile $file, CouncilsOptions $options): CouncilsReport
    {
        return DB::transaction(function () use ($file, $options): CouncilsReport {
            $state = $this->loader->load($file, $options->source, $options->aliasFiles, true);
            $plan = $this->planner->plan($file, $state, false);

            $plan->hasWork() ? $this->writer->write($plan, $file, $options) : $plan->report->nothingToWrite();

            return $plan->report;
        });
    }
}
