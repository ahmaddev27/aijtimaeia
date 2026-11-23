<?php

namespace App\Services\Persons;

use App\Models\User;
use App\Repositories\Contracts\UserRepository;
use App\Services\Search\PersonColumns;

/**
 * Which columns of the results table a user sees. A display preference only: it is neither
 * audited nor does it touch the data version.
 */
class ColumnPreferenceService
{
    public function __construct(private readonly UserRepository $users) {}

    /** @return list<string> */
    public function visibleFor(User $user): array
    {
        return PersonColumns::resolve(data_get($user->ui_preferences, 'person_columns'));
    }

    /**
     * @param  list<string>  $columns  already validated against the allow-list
     * @return list<string>
     */
    public function save(User $user, array $columns): array
    {
        $visible = PersonColumns::resolve($columns);

        $this->users->saveUiPreference($user, 'person_columns', $visible);

        return $visible;
    }
}
