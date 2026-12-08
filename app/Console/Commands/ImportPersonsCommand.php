<?php

namespace App\Console\Commands;

use App\Services\Import\ImportCommandService;
use App\Services\Import\ImportException;
use App\Services\Import\ImportOptions;
use Illuminate\Console\Command;

class ImportPersonsCommand extends Command
{
    protected $signature = 'persons:import {--path= : Folder holding the three workbooks} {--main= : Main file name} {--allowance= : Allowance file name} {--leadership= : Leadership file name} {--aliases= : Local UTF-8 CSV of alias entries (type,governorate,alias,target)} {--dry-run : Run the merge without writing anything} {--memory=512M : PHP memory limit} {--format=text : text or json}';

    protected $description = 'Merge the three source workbooks into the person registry (local use only)';

    public function handle(ImportCommandService $service): int
    {
        $path = (string) $this->option('path');

        if ($path === '') {
            $this->error('الخيار --path مطلوب.');

            return self::INVALID;
        }

        $this->raiseMemoryLimit((string) $this->option('memory'));

        try {
            $report = $service->run(new ImportOptions(
                $path, (bool) $this->option('dry-run'), $this->option('main'), $this->option('allowance'), $this->option('leadership'), $this->option('aliases'),
            ));
        } catch (ImportException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->option('format') === 'json'
            ? $this->line(json_encode($report->toArray(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))
            : array_map($this->line(...), $report->lines());

        return self::SUCCESS;
    }

    /** Only ever raises the limit: lowering it would take memory from a process (a test run) that already needs more. */
    private function raiseMemoryLimit(string $wanted): void
    {
        $current = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($current !== -1 && $current < ini_parse_quantity($wanted)) {
            ini_set('memory_limit', $wanted);
        }
    }
}
