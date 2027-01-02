<?php

namespace App\Services\Martyrs;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\Martyr;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;

/**
 * Records that a user opened a martyr record, as a person view is (FR-AUD-01): once per user and record inside the
 * window, so a reload or a prefetch does not write a second row. The cache key holds the two ids only.
 */
class MartyrViewService
{
    public const DEDUPE_SECONDS = 300;

    public function __construct(private readonly AuditLogger $audit) {}

    public function record(Martyr $martyr, int $userId): void
    {
        // Cache::add is atomic: only the first caller in the window gets true.
        if (Cache::add('martyr-view:'.$userId.':'.$martyr->id, 1, self::DEDUPE_SECONDS)) {
            $this->audit->event(AuditLogName::Martyr, AuditEvent::Viewed, $martyr);
        }
    }
}
