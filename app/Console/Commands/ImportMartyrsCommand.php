<?php

namespace App\Console\Commands;

use App\Services\Martyrs\Import\MartyrImportException;
use App\Services\Martyrs\Import\MartyrImportOptions;
use App\Services\Martyrs\Import\MartyrImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Imports one list of martyrs, on the server. Run it with --dry-run first. It prints counts and the serial numbers of
 * the rows to look at, never a name, an id or a phone, because the output is read in a terminal.
 */
class ImportMartyrsCommand extends Command
{
    protected $signature = 'martyrs:import {file : Path of the xlsx list} {--governorate= : Governorate id for rows that name none} {--max-serial= : Keep rows whose serial in the first column is at most this} {--dry-run : Count what would be added and write nothing} {--format=text : text or json}';

    protected $description = 'Import a list of martyrs from an xlsx file';

    public function handle(MartyrImportService $service): int
    {
        $governorate = $this->positiveOption('governorate');
        $maxSerial = $this->positiveOption('max-serial');

        if ($governorate === false || $maxSerial === false) {
            $this->error('رقم المحافظة أو حد الرقم المتسلسل غير صالح.');

            return self::INVALID;
        }

        try {
            $report = $service->run(new MartyrImportOptions(
                (string) $this->argument('file'), $governorate, $maxSerial, (bool) $this->option('dry-run'),
            ));
        } catch (MartyrImportException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            // The message of a database error carries the SQL and its values: neither the screen nor the log may get it.
            Log::error('martyrs:import failed', ['exception' => $e::class]);
            $this->error('فشل الاستيراد ولم يُكتب شيء. نوع الخطأ: '.$e::class);

            return self::FAILURE;
        }

        $this->option('format') === 'json'
            ? $this->line(json_encode($report->toArray(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))
            : array_map($this->line(...), $report->lines());

        return self::SUCCESS;
    }

    /** @return int|false|null null when the option is not given, false when it is not a positive number */
    private function positiveOption(string $name): int|false|null
    {
        $value = $this->option($name);

        return $value === null ? null : filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }
}
