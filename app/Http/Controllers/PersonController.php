<?php

namespace App\Http\Controllers;

use App\Http\Requests\Persons\PersonSearchRequest;
use App\Http\Requests\Persons\PersonShowRequest;
use App\Services\Persons\PersonDetailsService;
use App\Services\Persons\PersonIndexService;
use App\Services\PersonSearchService;
use App\Services\PersonService;
use Inertia\Inertia;
use Inertia\Response;

class PersonController extends Controller
{
    public function index(PersonSearchRequest $request, PersonSearchService $search, PersonIndexService $index): Response
    {
        $criteria = $request->criteria();
        $columns = $index->visibleColumns($request->user());
        $searchError = $request->searchError();

        return Inertia::render('persons/index', [
            'columns' => $columns,
            'columnOptions' => $index->columnOptions(),
            'sortable' => $index->sortableColumns(),
            'lookups' => fn (): array => $index->lookups(),
            'query' => (string) $request->input('q', ''),
            'filters' => $criteria->filters->toArray(),
            'sort' => $criteria->sort,
            'dir' => $criteria->direction,
            // Why the typed text cannot be searched yet; null once it can. It travels with the results it explains.
            'searchError' => $searchError,
            // A closure, so a partial reload that does not ask for the table skips the search; a refused query never reaches it.
            'results' => fn (): array => $searchError === null
                ? $index->results($criteria, $columns)
                : $index->noResults($criteria),
        ]);
    }

    public function show(PersonShowRequest $request, PersonService $service, PersonDetailsService $persons, PersonIndexService $index, int $person): Response
    {
        $loaded = null;
        $details = function () use (&$loaded, $service, $person): array {
            return $loaded ??= $service->details($person) ?? abort(404);
        };
        $viewerId = $request->user()?->getAuthIdentifier();

        return Inertia::render('persons/show', [
            // The view is written when the person is actually sent, never because of a header the client chose.
            'person' => function () use ($details, $persons, $person, $viewerId): array {
                $data = $details()['person'];
                $persons->recordView($person, $viewerId);

                return $data;
            },
            'roles' => fn (): array => $details()['roles'],
            'committees' => fn (): array => $request->canManageRoles() ? $index->committeeOptions() : [],
            'history' => Inertia::defer(fn (): array => $persons->history($person, $request->historyPage()), 'history'),
            ...($request->canViewSources()
                ? ['sources' => Inertia::defer(fn (): array => $persons->sources($person, $request->sourcesPage()), 'sources')]
                : []),
            ...($request->canViewCaseStudies()
                ? ['case_studies' => Inertia::defer(fn (): array => $persons->caseStudies($person), 'case_studies')]
                : []),
            'can_view_sources' => $request->canViewSources(),
            'can_view_case_studies' => $request->canViewCaseStudies(),
            'can_manage_reviews' => $request->canManageReviews(),
        ]);
    }
}
