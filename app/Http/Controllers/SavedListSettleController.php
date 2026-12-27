<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavedLists\SettleSavedListRequest;
use App\Http\Requests\SavedLists\SettleSavedListRowRequest;
use App\Services\SavedListDifferenceService;
use App\Services\SavedListMissingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Settling what a saved list and the registry disagree on: one row, or every row at once. */
class SavedListSettleController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store'];

    public function __construct(private readonly SavedListDifferenceService $differences) {}

    public function differences(int $list, int $row): JsonResponse
    {
        return response()->json($this->differences->differences($list, $row), 200, self::NO_STORE);
    }

    public function settle(SettleSavedListRowRequest $request, int $list, int $row): RedirectResponse
    {
        $this->differences->settle($list, $row, $request->fields());

        return back()->with('status', __($request->fields() === [] ? 'saved_lists.status.kept' : 'saved_lists.status.applied'));
    }

    public function addMissing(Request $request, int $list, SavedListMissingService $missing): RedirectResponse
    {
        return back()->with('status', __('saved_lists.status.added_missing', $missing->addMissing($list, $request->user())));
    }

    public function settleAll(SettleSavedListRequest $request, int $list): RedirectResponse
    {
        $status = $request->fillsGaps()
            ? __('saved_lists.status.filled', $this->differences->fillAll($list))
            : __('saved_lists.status.kept_all', $this->differences->keepAll($list));

        return back()->with('status', $status);
    }
}
