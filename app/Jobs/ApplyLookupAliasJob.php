<?php

namespace App\Jobs;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\LookupAlias;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupAliasApplier;
use App\Services\Lookups\LookupAliasService;
use App\Services\Lookups\LookupChangeNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Applies one alias to existing people in the background. The payload is the alias id and nothing else. */
class ApplyLookupAliasJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public readonly int $aliasId)
    {
        $this->onQueue('low');
        $this->afterCommit();
    }

    public function handle(LookupAliasApplier $applier, LookupAliasService $aliases, LookupChangeNotifier $notifier, AuditLogger $audit): void
    {
        $alias = LookupAlias::query()->find($this->aliasId);

        if ($alias === null) {
            return;
        }

        $applied = $applier->apply($alias);
        $aliases->rememberResult($alias->id, $applied);
        $audit->event(AuditLogName::Lookup, AuditEvent::Finished, $alias, ['applied' => $applied]);
        $applied > 0 && $notifier->changed();
    }
}
