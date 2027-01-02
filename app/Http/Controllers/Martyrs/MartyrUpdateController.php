<?php

namespace App\Http\Controllers\Martyrs;

use App\Http\Controllers\Controller;
use App\Http\Requests\Martyrs\RejectMartyrUpdateRequest;
use App\Services\Martyrs\MartyrUpdateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The staff decision on the one update a family sent. */
class MartyrUpdateController extends Controller
{
    public function approve(Request $request, MartyrUpdateService $updates, int $update): RedirectResponse
    {
        $updates->approve($update, (int) $request->user()->getKey());

        return back()->with('status', __('martyrs_admin.flash.approved'));
    }

    public function reject(RejectMartyrUpdateRequest $request, MartyrUpdateService $updates, int $update): RedirectResponse
    {
        $updates->reject($update, (int) $request->user()->getKey(), $request->note());

        return back()->with('status', __('martyrs_admin.flash.rejected'));
    }
}
