<?php

namespace App\Repositories\Eloquent;

use App\Enums\ImportExclusionKind;
use App\Enums\RoleSource;
use App\Models\PersonImportExclusion;
use App\Repositories\Contracts\ImportExclusionRepository;
use Illuminate\Database\Eloquent\Builder;

class EloquentImportExclusionRepository implements ImportExclusionRepository
{
    public function remember(int $personId, ImportExclusionKind $kind, ?RoleSource $source = null, string $titleNormalized = '', ?int $committeeId = null): void
    {
        $now = now();

        PersonImportExclusion::query()->upsert([[
            'person_id' => $personId,
            'kind' => $kind->value,
            'source' => $source->value ?? '',
            'title_normalized' => $titleNormalized,
            'committee_key' => $committeeId ?? 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['person_id', 'kind', 'source', 'title_normalized', 'committee_key'], ['updated_at']);
    }

    public function forget(int $personId, ImportExclusionKind $kind): void
    {
        $this->ofKind($personId, $kind)->delete();
    }

    /**
     * The delete as a builder, so the EXPLAIN test reads the very query the service runs.
     *
     * @return Builder<PersonImportExclusion>
     */
    public function ofKind(int $personId, ImportExclusionKind $kind): Builder
    {
        return PersonImportExclusion::query()->where('person_id', $personId)->where('kind', $kind->value);
    }
}
