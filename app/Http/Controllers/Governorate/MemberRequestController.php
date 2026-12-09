<?php

namespace App\Http\Controllers\Governorate;

use App\Http\Controllers\Controller;
use App\Http\Requests\Governorate\IndexMemberRequestsRequest;
use App\Services\Governorate\MemberRequestPageService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MemberRequestController extends Controller
{
    public function index(IndexMemberRequestsRequest $request, MemberRequestPageService $pages): Response
    {
        return Inertia::render('governorate/member-requests/index', [
            'requests' => $pages->page($request->user(), $request->filters()),
            'filters' => (object) $request->filters()->used(),
            'statuses' => $pages->statusOptions(),
            'sources' => $pages->sourceOptions(),
        ]);
    }

    public function show(Request $request, MemberRequestPageService $pages, int $memberRequest): Response
    {
        return Inertia::render('governorate/member-requests/show', [
            'memberRequest' => $pages->detail($request->user(), $memberRequest),
        ]);
    }
}
