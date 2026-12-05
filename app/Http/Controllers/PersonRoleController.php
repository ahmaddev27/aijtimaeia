<?php

namespace App\Http\Controllers;

use App\Http\Requests\Persons\StorePersonRoleRequest;
use App\Services\Persons\PersonRoleService;
use Illuminate\Http\RedirectResponse;

/** Adding and removing an organisational role of a person by hand. */
class PersonRoleController extends Controller
{
    public function store(StorePersonRoleRequest $request, PersonRoleService $roles, int $person): RedirectResponse
    {
        $roles->add($person, $request->title(), $request->committeeId());

        return to_route('persons.show', ['person' => $person, 'tab' => 'roles'])->with('status', __('persons.roles.added'));
    }

    public function destroy(PersonRoleService $roles, int $person, int $role): RedirectResponse
    {
        $roles->remove($person, $role);

        return to_route('persons.show', ['person' => $person, 'tab' => 'roles'])->with('status', __('persons.roles.removed'));
    }
}
