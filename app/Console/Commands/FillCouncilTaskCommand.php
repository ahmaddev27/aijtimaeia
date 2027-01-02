<?php

namespace App\Console\Commands;

use App\Services\Councils\CouncilsMergeException;
use App\Services\Councils\CouncilTaskFillService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/** A dry run unless --apply is given. It prints totals only, because the output is read in a terminal. */
class FillCouncilTaskCommand extends Command
{
    protected $signature = 'persons:fill-council-task {--apply : Write the changes; without it only the totals are printed}';

    protected $description = 'Give the council members who have no task the task «عضو مجلس تنظيمي» (one-off)';

    public function handle(CouncilTaskFillService $service): int
    {
        try {
            $report = $service->run((bool) $this->option('apply'));
        } catch (CouncilsMergeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            // The message of a database error carries the SQL and its values: neither the screen nor the log may get it.
            Log::error('persons:fill-council-task failed', ['exception' => $e::class]);
            $this->error('فشلت التعبئة ولم يُكتب شيء. نوع الخطأ: '.$e::class);

            return self::FAILURE;
        }

        array_map($this->line(...), $report->lines());

        return self::SUCCESS;
    }
}
