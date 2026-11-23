<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Lookups\LookupIndexRequest;
use App\Http\Requests\Admin\Lookups\StoreLookupAliasRequest;
use App\Services\Lookups\LookupAliasService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LookupAliasController extends Controller
{
    public function __construct(private readonly LookupAliasService $aliases) {}

    public function index(LookupIndexRequest $request): Response
    {
        return Inertia::render('admin/lookups/aliases', $this->aliases->indexData($request->lookupType(), $request->searchTerm()));
    }

    public function store(StoreLookupAliasRequest $request): RedirectResponse
    {
        $this->aliases->create($request->aliasData(), $request->user()?->id);

        return back();
    }

    public function destroy(int $alias): RedirectResponse
    {
        $this->aliases->delete($alias);

        return back();
    }

    public function apply(Request $request, int $alias): RedirectResponse
    {
        $this->aliases->apply($alias);

        return back();
    }
}
