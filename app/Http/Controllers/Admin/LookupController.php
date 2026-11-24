<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LookupType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Lookups\LookupIndexRequest;
use App\Http\Requests\Admin\Lookups\StoreLookupRequest;
use App\Http\Requests\Admin\Lookups\UpdateLookupRequest;
use App\Services\Lookups\LookupService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class LookupController extends Controller
{
    public function __construct(private readonly LookupService $lookups) {}

    public function index(LookupIndexRequest $request): Response
    {
        return Inertia::render('admin/lookups/index', $this->lookups->indexData($request->lookupType(), $request->searchTerm()));
    }

    public function store(StoreLookupRequest $request, LookupType $type): RedirectResponse
    {
        $this->lookups->create($type, $request->validated());

        return back();
    }

    public function update(UpdateLookupRequest $request, LookupType $type, int $id): RedirectResponse
    {
        $this->lookups->update($type, $id, $request->validated());

        return back();
    }

    public function destroy(LookupType $type, int $id): RedirectResponse
    {
        $this->lookups->delete($type, $id);

        return back();
    }
}
