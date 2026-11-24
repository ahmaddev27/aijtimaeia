<?php

namespace App\Http\Controllers;

use App\Http\Requests\Persons\PersonSearchRequest;
use App\Services\Persons\PersonIndexService;
use App\Services\PersonSearchService;
use Inertia\Inertia;
use Inertia\Response;

class PersonController extends Controller
{
    public function index(PersonSearchRequest $request, PersonSearchService $search, PersonIndexService $index): Response
    {
        $criteria = $request->criteria();
        $columns = $index->visibleColumns($request->user());

        return Inertia::render('persons/index', [
            'columns' => $columns,
            'columnOptions' => $index->columnOptions(),
            'sortable' => $index->sortableColumns(),
            'lookups' => fn (): array => $index->lookups(),
            'query' => (string) $request->input('q', ''),
            'filters' => $criteria->filters->toArray(),
            'sort' => $criteria->sort,
            'dir' => $criteria->direction,
            // A closure, so a partial reload that does not ask for the table skips the search.
            'results' => fn (): array => $index->results($criteria, $columns),
        ]);
    }
}
