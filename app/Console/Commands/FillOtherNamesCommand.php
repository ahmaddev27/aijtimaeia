<?php

namespace App\Console\Commands;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Services\Audit\AuditLogger;
use App\Services\Persons\OtherNamesTotals;
use App\Services\Persons\PersonOtherNamesService;
use App\Support\DataVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fills the other spellings of every person's name from the imported rows (#385). Safe to run twice: a person whose
 * stored spellings already match is not written. It prints and audits totals only, never a name or an id.
 */
class FillOtherNamesCommand extends Command
{
    protected $signature = 'persons:fill-other-names {--dry-run : Print the totals and write nothing}';

    protected $description = 'Fill persons.other_names from the imported files so a name search finds every spelling';

    public function handle(PersonOtherNamesService $service, AuditLogger $audit): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $totals = $this->fillAll($service, $dryRun);

        $dryRun || $this->finish($audit, $totals);
        $this->report($totals, $dryRun);

        return self::SUCCESS;
    }

    private function fillAll(PersonOtherNamesService $service, bool $dryRun): OtherNamesTotals
    {
        $totals = new OtherNamesTotals;
        $lastId = 0;

        while (($ids = $this->nextBatch($lastId)) !== []) {
            $totals = $totals->plus($service->refresh($ids, $dryRun));
            $lastId = (int) end($ids);
        }

        return $totals;
    }

    /** @return list<int> */
    private function nextBatch(int $afterId): array
    {
        return DB::table('persons')->where('id', '>', $afterId)->orderBy('id')
            ->limit(PersonOtherNamesService::CHUNK)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /** The audit entry holds totals only; cached search results expire when anything changed. */
    private function finish(AuditLogger $audit, OtherNamesTotals $totals): void
    {
        $audit->event(AuditLogName::Import, AuditEvent::Updated, null, [
            'action' => 'other_names_filled',
            'scanned' => $totals->scanned,
            'with_other_names' => $totals->withOtherNames,
            'changed' => $totals->changed,
        ]);

        $totals->changed > 0 && DataVersion::bump();
    }

    private function report(OtherNamesTotals $totals, bool $dryRun): void
    {
        $this->info($dryRun ? 'تشغيل تجريبي: لم يُكتب شيء.' : 'تمت التعبئة.');
        $this->line('أشخاص فُحصوا: '.$totals->scanned);
        $this->line('أشخاص لهم أسماء أخرى: '.$totals->withOtherNames);
        $this->line(($dryRun ? 'أشخاص ستتغيّر أسماؤهم الأخرى: ' : 'أشخاص تغيّرت أسماؤهم الأخرى: ').$totals->changed);
    }
}
