<?php

namespace App\Services\Lookups;

use App\Enums\LookupType;
use App\Models\LookupAlias;
use App\Repositories\Contracts\LookupApplyRepository;
use App\Repositories\Contracts\LookupRepository;
use App\Support\ArabicNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Applies one alias to the people whose import left the matching value unresolved: batches of 1000 review ids,
 * one transaction per batch. Only people whose field is still empty are touched, and search_name is never recomputed.
 */
class LookupAliasApplier
{
    public const BATCH = 1000;

    public function __construct(
        private readonly LookupApplyRepository $apply,
        private readonly LookupRepository $lookups,
    ) {}

    /** @return int how many people were updated */
    public function apply(LookupAlias $alias): int
    {
        $type = LookupType::from($alias->type);
        $implied = $this->impliedColumns($type, $alias->target_id);

        if ($implied === null || ($bounds = $this->apply->reviewIdBounds($type)) === null) {
            return 0;
        }

        $applied = 0;

        for ($from = $bounds[0]; $from <= $bounds[1]; $from += self::BATCH) {
            $applied += DB::transaction(fn (): int => $this->applyBatch($alias, $type, $implied, $from, $from + self::BATCH - 1));
        }

        return $applied;
    }

    /**
     * @param  array<string, int>  $implied
     */
    private function applyBatch(LookupAlias $alias, LookupType $type, array $implied, int $from, int $to): int
    {
        $reviews = $this->apply->reviewBatch($type, $from, $to)
            ->filter(fn (stdClass $review): bool => ArabicNormalizer::forSearch($review->incoming_value) === $alias->alias_normalized);

        if ($reviews->isEmpty()) {
            return 0;
        }

        $persons = $this->apply->persons($reviews->pluck('person_id')->unique()->all());
        $eligible = $reviews->filter(fn (stdClass $review): bool => $this->eligible($persons->get($review->person_id), $alias, $type, $implied));

        $this->write($alias, $type, $implied, $eligible);

        return $eligible->pluck('person_id')->unique()->count();
    }

    /**
     * @param  array<string, int>  $implied
     * @param  Collection<int, stdClass>  $eligible
     */
    private function write(LookupAlias $alias, LookupType $type, array $implied, Collection $eligible): void
    {
        if ($eligible->isEmpty()) {
            return;
        }

        $personIds = $eligible->pluck('person_id')->unique()->values()->all();

        $type === LookupType::Committee
            ? $this->apply->addCommitteeRoles($eligible->map(fn (stdClass $r): array => ['person_id' => $r->person_id, 'source' => (string) $r->incoming_source])->unique()->values()->all(), $alias->target_id)
            : $this->apply->fillPersons($type, $personIds, $alias->target_id, $implied);

        $this->apply->resolveReviews($eligible->pluck('id')->all(), __('lookups.messages.resolved_by_alias'));
    }

    /**
     * Whether the alias's scope fits the person and nothing the person already has contradicts the target.
     *
     * @param  array<string, int>  $implied
     */
    private function eligible(?stdClass $person, LookupAlias $alias, LookupType $type, array $implied): bool
    {
        if ($person === null || ($type->personColumn() !== null && $person->{$type->personColumn()} !== null)) {
            return false;
        }

        if ($alias->scope_id !== 0 && (int) $person->{$this->scopeColumn($type)} !== $alias->scope_id) {
            return false;
        }

        foreach ($implied as $column => $value) {
            if ($person->{$column} !== null && (int) $person->{$column} !== $value) {
                return false;
            }
        }

        return true;
    }

    /** The person column that carries the alias's scope: a sector alias is scoped by governorate, a region alias by sector. */
    private function scopeColumn(LookupType $type): string
    {
        return (string) $type->parent()?->personColumn();
    }

    /**
     * Parent columns the target fixes (a region fixes its sector and governorate); null when the target is gone.
     *
     * @return array<string, int>|null
     */
    private function impliedColumns(LookupType $type, int $targetId): ?array
    {
        $target = $this->lookups->find($type, $targetId);

        if ($target === null) {
            return null;
        }

        return match ($type) {
            LookupType::Sector => ['governorate_id' => (int) $target->getAttribute('governorate_id')],
            LookupType::Region => $this->regionImplied((int) $target->getAttribute('sector_id')),
            default => [],
        };
    }

    /** @return array<string, int> */
    private function regionImplied(int $sectorId): array
    {
        $sector = $this->lookups->find(LookupType::Sector, $sectorId);

        return ['sector_id' => $sectorId, 'governorate_id' => (int) $sector?->getAttribute('governorate_id')];
    }
}
