<?php

namespace App\Console\Commands;

use App\Enums\RoleSource;
use App\Services\Councils\CouncilsMergeException;
use App\Services\Councils\CouncilsMergeService;
use App\Services\Councils\CouncilsOptions;
use App\Services\Import\ImportException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Merges a members list of the organisational councils into the person registry, once, on the server (owner request,
 * 2026-12-21). Run it with --dry-run first. It prints counts and the serial numbers of the rows that were not written,
 * never a name, an id or a phone, because the output is read in a terminal.
 */
class MergeListCommand extends Command
{
    protected $signature = 'persons:merge-list {file : Path of the xlsx list} {--source=councils : Role source} {--title=عضو مجلس تنظيمي : Role title} {--aliases= : Local UTF-8 CSV of governorate alias entries (type,governorate,alias,target)} {--dry-run : Count what would change and write nothing} {--format=text : text or json}';

    protected $description = 'Merge a council members list into the person registry (one-off)';

    public function handle(CouncilsMergeService $service): int
    {
        $source = RoleSource::tryFrom((string) $this->option('source'));
        $title = trim((string) $this->option('title'));

        if ($source === null || $title === '') {
            $this->error('المصدر أو المسمى غير صالح.');

            return self::INVALID;
        }

        try {
            $report = $service->run(new CouncilsOptions(
                (string) $this->argument('file'), $source, $title, (bool) $this->option('dry-run'), $this->aliasFiles(),
            ));
        } catch (CouncilsMergeException|ImportException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            // The message of a database error carries the SQL and its values: neither the screen nor the log may get it.
            Log::error('persons:merge-list failed', ['exception' => $e::class]);
            $this->error('فشل الدمج ولم يُكتب شيء. نوع الخطأ: '.$e::class);

            return self::FAILURE;
        }

        $this->option('format') === 'json'
            ? $this->line(json_encode($report->toArray(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))
            : array_map($this->line(...), $report->lines());

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function aliasFiles(): array
    {
        $file = (string) $this->option('aliases');

        return $file === '' ? [] : [$file];
    }
}
