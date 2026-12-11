<?php

namespace App\Services\Search;

use App\Support\DataVersion;
use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

/**
 * Caches the page ids and total of a person search for five minutes (NFR-PERF-10). The key carries the data
 * version, so any committed write makes older entries unreachable. Only integers are stored (NFR-PRIV-03), and a
 * cache failure runs the query instead of breaking the search.
 */
class SearchResultCache
{
    public const TTL_SECONDS = 300;

    public function __construct(private readonly Repository $cache) {}

    /**
     * @param  Closure(): PersonSearchIds  $resolve
     */
    public function remember(PersonSearchCriteria $criteria, Closure $resolve): PersonSearchIds
    {
        $key = $this->safely(fn (): string => self::key(DataVersion::current(), $criteria));

        if ($key === null) {
            return $resolve();
        }

        $cached = $this->safely(fn (): ?PersonSearchIds => self::decode($this->cache->get($key)));

        if ($cached !== null) {
            return $cached;
        }

        $fresh = $resolve();
        $this->safely(fn () => $this->cache->put($key, self::encode($fresh), self::TTL_SECONDS));

        return $fresh;
    }

    public static function key(int $version, PersonSearchCriteria $criteria): string
    {
        $canonical = json_encode([
            'type' => $criteria->query->type->value,
            'value' => $criteria->query->value,
            'filters' => $criteria->filters->toArray(),
            'sort' => $criteria->sort,
            'direction' => $criteria->direction,
            'page' => $criteria->page,
            'per_page' => $criteria->perPage,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return 'search:'.$version.':'.substr(hash('sha256', $canonical), 0, 32);
    }

    private static function encode(PersonSearchIds $result): string
    {
        $payload = ['ids' => $result->ids, 'total' => $result->total];

        return json_encode($result->truncated ? [...$payload, 'truncated' => true] : $payload, JSON_THROW_ON_ERROR);
    }

    private static function decode(mixed $raw): ?PersonSearchIds
    {
        if (! is_string($raw)) {
            return null;
        }

        try {
            $data = json_decode($raw, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        $ids = is_array($data) ? ($data['ids'] ?? null) : null;
        $total = $data['total'] ?? null;

        if (! is_array($ids) || ! is_int($total) || array_filter($ids, 'is_int') !== $ids) {
            return null;
        }

        return new PersonSearchIds(array_values($ids), $total, ($data['truncated'] ?? false) === true);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T|null
     */
    private function safely(Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (Throwable $e) {
            Log::warning('search cache unavailable', ['exception' => $e::class]);

            return null;
        }
    }
}
