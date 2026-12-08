<?php

namespace App\Http\Controllers\Governorate;

use App\Http\Controllers\Controller;
use App\Http\Requests\Governorate\ApproveMemberRequestRequest;
use App\Http\Requests\Governorate\RejectMemberRequestRequest;
use App\Services\Governorate\MemberRequestReviewService;
use Illuminate\Http\RedirectResponse;

class MemberRequestReviewController extends Controller
{
    public function approve(ApproveMemberRequestRequest $request, MemberRequestReviewService $reviews, int $memberRequest): RedirectResponse
    {
        $reviews->approve($request->user(), $memberRequest);

        return back()->with('status', __('governorate_letters.flash.approved'));
    }

    public function reject(RejectMemberRequestRequest $request, MemberRequestReviewService $reviews, int $memberRequest): RedirectResponse
    {
        $reviews->reject($request->user(), $memberRequest, $request->reason());

        return back()->with('status', __('governorate_letters.flash.rejected'));
    }
}
