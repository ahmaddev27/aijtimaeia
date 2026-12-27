<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavedLists\AddSavedListPersonRequest;
use App\Http\Requests\SavedLists\LinkSavedListRowRequest;
use App\Http\Requests\SavedLists\SearchSavedListRowRequest;
use App\Http\Requests\SavedLists\UpdateSavedListRowRequest;
use App\Services\SavedListRowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** One row of a saved list: who it may mean, tying it to a person, what the file wrote and its removal. */
class SavedListRowController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store'];

    public function __construct(private readonly SavedListRowService $rows) {}

    public function candidates(Request $request, int $list, int $row): JsonResponse
    {
        return response()->json($this->rows->candidates($list, $row, $request->user()), 200, self::NO_STORE);
    }

    public function search(SearchSavedListRowRequest $request, int $list, int $row): JsonResponse
    {
        return response()->json($this->rows->search($list, $row, $request->term()), 200, self::NO_STORE);
    }

    public function link(LinkSavedListRowRequest $request, int $list, int $row): RedirectResponse
    {
        $this->rows->link($list, $row, $request->personId());

        return $this->done('linked');
    }

    public function add(AddSavedListPersonRequest $request, int $list, int $row): RedirectResponse
    {
        $this->rows->addPerson($list, $row, $request->withId(), $request->confirmed(), $request->user());

        return $this->done('added');
    }

    public function unlink(int $list, int $row): RedirectResponse
    {
        $this->rows->unlink($list, $row);

        return $this->done('unlinked');
    }

    public function update(UpdateSavedListRowRequest $request, int $list, int $row): RedirectResponse
    {
        $this->rows->edit($list, $row, $request->values(), $request->user());

        return $this->done('edited');
    }

    public function destroy(int $list, int $row): RedirectResponse
    {
        $this->rows->remove($list, $row);

        return $this->done('removed');
    }

    private function done(string $status): RedirectResponse
    {
        return back()->with('status', __("saved_lists.status.$status"));
    }
}
