<?php

use App\Console\Commands\ReleaseExpiredIntakeCodes;
use App\Console\Commands\RunBackup;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily encrypted off-server backup at a quiet hour, local time (docs/DEPLOYMENT.md, section 7). It is skipped while no
// storage is configured (#52): a run that cannot succeed would only add a failed job every night.
Schedule::command(RunBackup::class)
    ->dailyAt(config('backup.schedule_at'))
    ->timezone(config('app.business_timezone'))
    ->when(fn (): bool => filled(config('backup.remote')));

// Failed jobs older than 30 days are dropped daily, so the failed-job table cannot grow without bound.
Schedule::command('queue:prune-failed --hours=720')
    ->dailyAt('03:30')
    ->timezone(config('app.business_timezone'));

// An expired ticket keeps its record but gives its number back to the six-digit pool.
Schedule::command(ReleaseExpiredIntakeCodes::class)
    ->dailyAt('03:45')
    ->timezone(config('app.business_timezone'));
