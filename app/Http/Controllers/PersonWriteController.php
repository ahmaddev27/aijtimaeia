<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Exceptions\DeletedPersonExistsException;
use App\Http\Requests\Persons\StorePersonRequest;
use App\Http\Requests\Persons\UpdatePersonRequest;
use App\Services\Persons\PersonIndexService;
use App\Services\PersonService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Adding, editing, deleting and restoring a person by hand. */
class PersonWriteController extends Controller
{
    public function create(Request $request, PersonIndexService $index): Response
    {
        return Inertia::render('persons/create', [
            'lookups' => $index->lookups(),
            'restorable_person_id' => $request->session()->get('restorable_person_id'),
        ]);
    }

    public function store(StorePersonRequest $request, PersonService $people): RedirectResponse
    {
        try {
            $person = $people->create($request->personAttributes());
        } catch (DeletedPersonExistsException $exception) {
            throw $this->offerRestore($request, $exception);
        }

        return to_route('persons.show', $person->getKey())->with('status', __('persons.edit.created'));
    }

    public function edit(int $person, PersonService $people, PersonIndexService $index): Response
    {
        return Inertia::render('persons/edit', [
            'person' => $people->formValues($person),
            'lookups' => $index->lookups(),
        ]);
    }

    public function update(UpdatePersonRequest $request, PersonService $people, int $person): RedirectResponse
    {
        $people->update($people->find($person), $request->personAttributes());

        return to_route('persons.show', $person)->with('status', __('persons.edit.updated'));
    }

    public function destroy(PersonService $people, int $person): RedirectResponse
    {
        $people->delete($people->find($person));

        return to_route('persons.index')->with('status', __('persons.edit.deleted'));
    }

    public function restore(PersonService $people, int $person): RedirectResponse
    {
        $people->restore($person);

        return to_route('persons.show', $person)->with('status', __('persons.edit.restored'));
    }

    /** Only who may restore learns that the id belongs to a deleted person; everyone else sees a plain duplicate error. */
    private function offerRestore(Request $request, DeletedPersonExistsException $exception): ValidationException
    {
        if (! $request->user()?->can(Permission::PersonsDelete->value)) {
            return $exception;
        }

        $request->session()->flash('restorable_person_id', $exception->personId);

        return ValidationException::withMessages(['national_id' => __('person_update.national_id_taken_restorable')]);
    }
}
