<?php

namespace App\Http\Controllers;

use App\Http\Requests\Persons\PersonSearchRequest;
use App\Services\PersonSearchService;
use Inertia\Inertia;
use Inertia\Response;

class PersonController extends Controller
{
    public function index(PersonSearchRequest $request, PersonSearchService $search): Response
    {
        $criteria = $request->criteria();

        return Inertia::render('persons/index', [
            'results' => $search->search($criteria)->toArray(),
            'query' => (string) $request->input('q', ''),
            'filters' => $criteria->filters->toArray(),
        ]);
    }
}
