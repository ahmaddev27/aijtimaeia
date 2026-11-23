<?php

namespace App\Console\Commands;

use App\Jobs\RecomputeSearchNamesJob;
use Illuminate\Console\Command;

class RecomputeSearchNamesCommand extends Command
{
    protected $signature = 'persons:recompute-search-names';

    protected $description = 'Queue a rebuild of persons.search_name; run it after changing the ArabicNormalizer rules';

    public function handle(): int
    {
        RecomputeSearchNamesJob::dispatch();
        $this->info('تمت جدولة إعادة حساب أسماء البحث على الطابور low.');

        return self::SUCCESS;
    }
}
