<?php

namespace App\Services\Lookups;

use App\Support\DataVersion;
use Illuminate\Support\Facades\DB;

/**
 * The one place that reacts to a lookup or alias change: after the surrounding transaction commits, the
 * cached lookup maps are dropped and the data version goes up. Never call it expecting work inside the transaction.
 */
class LookupChangeNotifier
{
    public function changed(): void
    {
        DB::afterCommit(function (): void {
            DataVersion::bump();
        });
    }
}
