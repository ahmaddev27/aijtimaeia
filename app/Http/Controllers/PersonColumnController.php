<?php

namespace App\Http\Controllers;

use App\Http\Requests\Persons\ColumnPreferencesRequest;
use App\Services\Persons\ColumnPreferenceService;
use Illuminate\Http\RedirectResponse;

class PersonColumnController extends Controller
{
    public function update(ColumnPreferencesRequest $request, ColumnPreferenceService $preferences): RedirectResponse
    {
        $preferences->save($request->user(), $request->columns());

        return back();
    }
}
