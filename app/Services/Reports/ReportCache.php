<?php

namespace App\Services\Reports;

use App\Support\DataVersion;
use Closure;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Caches an aggregated report for 15 minutes under `stats:report:{name}:{v}:{hash}` (docs/DATA_MODEL.md
 * section 8). `v` is the data version, so any write makes every cached report unreachable at once; `hash` is
 * taken from the canonical filters only (same filters in any order, empty values dropped, same key).
 * Store counts and per-currency totals here, never rows with personal data.
 */
class ReportCache
{
    public const TTL_SECONDS = 900;

    /**
     * @param  array<string, mixed>  $filters
     * @param  Closure(): mixed  $compute
     */
    public function remember(string $name, array $filters, Closure $compute): mixed
    {
        return Cache::remember($this->key($name, $filters), self::TTL_SECONDS, $compute);
    }

    /** @param  array<string, mixed>  $filters */
    public function key(string $name, array $filters): string
    {
        if (preg_match('/^[a-z0-9_.-]+$/', $name) !== 1) {
            throw new InvalidArgumentException('Report cache names are lowercase ASCII words.');
        }

        $hash = substr(hash('sha256', json_encode($this->canonical($filters), JSON_THROW_ON_ERROR)), 0, 16);

        return 'stats:report:'.$name.':'.DataVersion::current().':'.$hash;
    }

    /**
     * @param  array<array-key, mixed>  $filters
     * @return array<array-key, mixed>
     */
    private function canonical(array $filters): array
    {
        $kept = array_filter($filters, fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);
        $kept = array_map(fn (mixed $value): mixed => is_array($value) ? $this->canonical($value) : $value, $kept);
        array_is_list($kept) ? sort($kept) : ksort($kept);

        return $kept;
    }
}
