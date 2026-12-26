<?php

namespace App\Services\Persons;

use App\Models\Person;
use App\Models\PersonRole;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Repositories\Contracts\PersonDetailsRepository;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Support\Collection;

/**
 * The role a person has in the registry, as one line of text: the titles of their roles (or the roles' task names) in
 * the order of the roles, without repeats, else the person's own task. The study form pre-fills it and a letter
 * prints it when the study has none of its own.
 */
class PersonRoleTitleService
{
    /** The width of the columns that keep the text. */
    private const MAX_LENGTH = 255;

    public function __construct(
        private readonly PersonDetailsRepository $details,
        private readonly CaseStudyListRepository $studies,
        private readonly LookupMapCache $lookups,
    ) {}

    public function titleOf(Person $person): ?string
    {
        return $this->title($this->details->rolesOf((int) $person->getKey()), $person->org_task_id);
    }

    /**
     * The same for many people with a fixed number of queries; a soft-deleted person counts too.
     *
     * @param  list<int>  $personIds
     * @return array<int, string|null> a key for every asked id
     */
    public function titlesOf(array $personIds): array
    {
        if ($personIds === []) {
            return [];
        }

        $roles = $this->details->rolesOfMany($personIds)->groupBy('person_id');
        $people = $this->studies->personContacts($personIds);
        $titles = [];

        foreach ($personIds as $id) {
            $titles[$id] = $this->title($roles->get($id, new Collection), isset($people[$id]) ? $people[$id]->org_task_id : null);
        }

        return $titles;
    }

    /** @param  Collection<array-key, PersonRole>  $roles */
    private function title(Collection $roles, ?int $ownTaskId): ?string
    {
        $tasks = $this->lookups->orgTasks();
        $titles = $roles
            ->map(fn (PersonRole $role): ?string => filled($role->title) ? $role->title : ($tasks[$role->org_task_id] ?? null))
            ->filter()
            ->unique()
            ->values();

        $title = $titles->isEmpty() ? ($tasks[$ownTaskId] ?? null) : $titles->implode('، ');

        return $title === null ? null : mb_substr($title, 0, self::MAX_LENGTH);
    }
}
