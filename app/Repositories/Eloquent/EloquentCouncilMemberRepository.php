<?php

namespace App\Repositories\Eloquent;

use App\Enums\RoleSource;
use App\Models\Person;
use App\Models\PersonRole;
use App\Repositories\Contracts\CouncilMemberRepository;
use App\Services\Import\RoleBuilder;
use App\Support\CouncilMembership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentCouncilMemberRepository implements CouncilMemberRepository
{
    public function titlesOf(array $personIds): array
    {
        if ($personIds === []) {
            return [];
        }

        $titles = [];
        $roles = PersonRole::query()->select(['person_id', 'title'])
            ->whereIn('person_id', $personIds)
            ->where('source', RoleSource::Councils->value)
            ->orderBy('id')
            ->get();

        foreach ($roles as $role) {
            filled($role->title) && $titles[(int) $role->person_id][] = (string) $role->title;
        }

        return $titles;
    }

    public function lockWithoutTask(int $afterId, int $limit): Collection
    {
        return $this->withoutTask()
            ->select(['id'])
            ->where('persons.id', '>', $afterId)
            ->orderBy('persons.id')
            ->limit($limit)
            ->lockForUpdate()
            ->get();
    }

    public function countWithoutTask(): int
    {
        return $this->withoutTask()->count();
    }

    public function countWithOtherTask(?int $councilTaskId): int
    {
        return $this->members()
            ->whereNotNull('persons.org_task_id')
            ->when($councilTaskId !== null, fn (Builder $query) => $query->where('persons.org_task_id', '!=', $councilTaskId))
            ->count();
    }

    public function assignTask(array $personIds, int $taskId): void
    {
        Person::query()->whereKey($personIds)->whereNull('org_task_id')->update(['org_task_id' => $taskId]);
    }

    /** @return Builder<Person> */
    private function withoutTask(): Builder
    {
        return $this->members()->whereNull('persons.org_task_id');
    }

    /** @return Builder<Person> the living people holding the council membership role */
    private function members(): Builder
    {
        return Person::query()->whereIn('persons.id', fn ($roles) => $roles
            ->select('person_id')
            ->from('person_roles')
            ->where('source', RoleSource::Councils->value)
            ->where('title_normalized', RoleBuilder::normalizeTitle(CouncilMembership::TITLE)));
    }
}
