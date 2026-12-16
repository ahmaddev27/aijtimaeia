<?php

namespace App\Http\Controllers\Governorate;

use App\Http\Controllers\Controller;
use App\Http\Requests\Governorate\SelectableRequestsRequest;
use App\Http\Requests\Governorate\StoreGovernorateLetterRequest;
use App\Services\Governorate\GovernorateLetterPageService;
use App\Services\Governorate\GovernorateLetterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LetterController extends Controller
{
    public function index(Request $request, GovernorateLetterPageService $pages): Response
    {
        return Inertia::render('governorate/letters/index', ['letters' => $pages->page($request->user())]);
    }

    public function create(SelectableRequestsRequest $request, GovernorateLetterPageService $pages): Response
    {
        return Inertia::render('governorate/letters/create', [
            'requests' => $pages->selectable($request->user(), $request->search()),
            'filters' => ['q' => $request->search() ?? ''],
            'currencies' => $pages->currencies(),
        ]);
    }

    public function store(StoreGovernorateLetterRequest $request, GovernorateLetterService $letters): RedirectResponse
    {
        $letter = $letters->send($request->user(), $request->requestIds(), $request->note(), $request->proposals());

        return to_route('governorate.letters.show', $letter->id)->with('status', __('governorate_letters.flash.sent'));
    }

    public function show(Request $request, GovernorateLetterPageService $pages, int $letter): Response
    {
        return Inertia::render('governorate/letters/show', ['letter' => $pages->detail($request->user(), $letter)]);
    }
}
