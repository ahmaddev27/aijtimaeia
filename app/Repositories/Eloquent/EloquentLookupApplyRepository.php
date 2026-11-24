<?php

namespace App\Repositories\Eloquent;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Enums\LookupType;
use App\Repositories\Contracts\LookupApplyRepository;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class EloquentLookupApplyRepository implements LookupApplyRepository
{
    public function reviewIdBounds(LookupType $type): ?array
    {
        $row = $this->openReviews($type)->selectRaw('MIN(id) AS low, MAX(id) AS high')->first();

        return $row === null || $row->low === null ? null : [(int) $row->low, (int) $row->high];
    }

    /** @return Collection<int, stdClass> */
    public function reviewBatch(LookupType $type, int $from, int $to): Collection
    {
        return $this->openReviews($type)
            ->whereNotNull('person_id')
            ->whereBetween('id', [$from, $to])
            ->select(['id', 'person_id', 'incoming_value', 'incoming_source'])
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int|string, stdClass> */
    public function persons(array $ids): Collection
    {
        return DB::table('persons')
            ->whereIn('id', $ids)
            ->select(['id', 'governorate_id', 'sector_id', 'region_id', 'org_task_id'])
            ->get()
            ->keyBy('id');
    }

    public function fillPersons(LookupType $type, array $personIds, int $targetId, array $implied): void
    {
        $column = (string) $type->personColumn();
        $values = [$column => $targetId];

        // Column names come from the LookupType allow-list and the values are cast to int.
        foreach ($implied as $impliedColumn => $value) {
            $values[$impliedColumn] = DB::raw('IFNULL(`'.$impliedColumn.'`, '.(int) $value.')');
        }

        DB::table('persons')->whereIn('id', $personIds)->whereNull($column)->update($values);
    }

    public function addCommitteeRoles(array $roles, int $committeeId): void
    {
        $now = now();
        $rows = array_map(fn (array $role): array => [
            'person_id' => $role['person_id'],
            'source' => $role['source'],
            'title' => '',
            'title_normalized' => '',
            'committee_id' => $committeeId,
            'created_at' => $now,
            'updated_at' => $now,
        ], $roles);

        $rows === [] || DB::table('person_roles')->insertOrIgnore($rows);
    }

    public function resolveReviews(array $reviewIds, string $note): void
    {
        DB::table('data_reviews')->whereIn('id', $reviewIds)->where('status', DataReviewStatus::Open->value)->update([
            'status' => DataReviewStatus::Resolved->value,
            'resolution' => 'use_incoming',
            'resolution_note' => $note,
            'resolved_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function openReviews(LookupType $type): Builder
    {
        return DB::table('data_reviews')
            ->where('status', DataReviewStatus::Open->value)
            ->where('type', DataReviewType::LookupUnresolved->value)
            ->where('field', $type->value);
    }
}
