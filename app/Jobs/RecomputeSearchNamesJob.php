<?php

namespace App\Jobs;

use App\Support\ArabicNormalizer;
use App\Support\DataVersion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds persons.search_name after the ArabicNormalizer rules change. Started only by
 * `persons:recompute-search-names`; it reads nothing but full_name, so lookups and aliases cannot affect it.
 */
class RecomputeSearchNamesJob implements ShouldQueue
{
    use Queueable;

    public const BATCH = 1000;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct()
    {
        $this->onQueue('low');
    }

    public function handle(): void
    {
        $lastId = 0;

        while (($ids = $this->nextBatch($lastId)) !== []) {
            DB::transaction(fn () => $this->recompute($ids));
            $lastId = (int) end($ids);
        }

        DataVersion::bump();
    }

    /** @return list<int> */
    private function nextBatch(int $afterId): array
    {
        return DB::table('persons')->where('id', '>', $afterId)->orderBy('id')->limit(self::BATCH)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /** @param list<int> $ids */
    private function recompute(array $ids): void
    {
        $rows = [];

        foreach (DB::table('persons')->whereIn('id', $ids)->select(['id', 'full_name', 'search_name'])->lockForUpdate()->get() as $person) {
            $normalized = ArabicNormalizer::forSearch($person->full_name);
            $normalized === $person->search_name || $rows[] = ['id' => $person->id, 'full_name' => $person->full_name, 'search_name' => $normalized];
        }

        $rows === [] || DB::table('persons')->upsert($rows, ['id'], ['search_name']);
    }
}
