<?php

namespace App\Http\Controllers\Governorate;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Governorate\ShowGovernorateHomeRequest;
use App\Services\Governorate\GovernorateHomeService;
use Inertia\Inertia;
use Inertia\Response;

/** The first page of a governorate account: the numbers of one month, for its own governorate only. */
class HomeController extends Controller
{
    public function show(ShowGovernorateHomeRequest $request, GovernorateHomeService $home): Response
    {
        $user = $request->user();

        return Inertia::render('governorate/home', [
            ...$home->overview($user, $request->month()),
            'options' => $home->options(),
            'notes' => ['committee' => __('governorate_portal.home.committee_note')],
            'links' => [
                'requests' => $user->can(Permission::MemberRequestsView->value),
                'letters' => $user->can(Permission::MemberRequestsSendLetter->value),
            ],
        ]);
    }
}
