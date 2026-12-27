<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\SavedListKind;
use App\Http\Requests\SavedLists\RenameSavedListRequest;
use App\Http\Requests\SavedLists\SaveSavedListRequest;
use App\Http\Requests\SavedLists\ShowSavedListRequest;
use App\Http\Requests\SavedLists\UploadSavedListRequest;
use App\Services\SavedListImportService;
use App\Services\SavedListService;
use App\Services\SheetCheck\SheetFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** «الكشوفات المحفوظة»: the lists, the check and save of a new one, and one list with its rows. */
class SavedListController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store'];

    private const PER_PAGE = 20;

    /** What changing a list takes, besides reading it. */
    private const MANAGE = [Permission::SavedListsManage, Permission::PersonsCreate, Permission::PersonsUpdate];

    public function __construct(private readonly SavedListService $lists) {}

    public function index(Request $request): SymfonyResponse
    {
        return $this->page($request, 'saved-lists/index', [
            'lists' => $this->lists->index(self::PER_PAGE),
            'canManage' => $this->canManage($request),
        ]);
    }

    public function create(Request $request): SymfonyResponse
    {
        return $this->page($request, 'saved-lists/create', [
            'maxBytes' => SheetFile::MAX_KILOBYTES * 1024,
            'maxRows' => SheetFile::MAX_PEOPLE,
            'kinds' => array_map(fn (SavedListKind $kind): array => [
                'value' => $kind->value,
                'label' => $kind->label(),
                'date_label' => $kind->dateLabel(),
            ], SavedListKind::cases()),
        ]);
    }

    public function preview(UploadSavedListRequest $request, SavedListImportService $imports): JsonResponse
    {
        $preview = $imports->preview($request->filePath(), $request->kind(), $request->options(), $request->user());

        return response()->json($preview, 200, self::NO_STORE);
    }

    public function store(SaveSavedListRequest $request, SavedListImportService $imports): JsonResponse
    {
        $list = $imports->save(
            $request->filePath(),
            $request->listName(),
            $request->kind(),
            $request->options(),
            $request->token(),
            $request->fileName(),
            $request->user(),
        );
        $request->session()->flash('status', __('saved_lists.status.saved'));

        return response()->json(['redirect' => route('saved-lists.show', $list->id)], 200, self::NO_STORE);
    }

    public function show(ShowSavedListRequest $request, int $list): SymfonyResponse
    {
        return $this->page($request, 'saved-lists/show', $this->lists->show($list, $request->filters(), $request->user()));
    }

    public function update(RenameSavedListRequest $request, int $list): RedirectResponse
    {
        $this->lists->rename($list, $request->listName());

        return back()->with('status', __('saved_lists.status.renamed'));
    }

    public function destroy(int $list): RedirectResponse
    {
        $this->lists->delete($list);

        return to_route('saved-lists.index')->with('status', __('saved_lists.status.deleted'));
    }

    public function export(Request $request, int $list): StreamedResponse
    {
        $prepared = $this->lists->export($list, $request->user());

        return response()->streamDownload($prepared->stream, $prepared->fileName, ['Content-Type' => $prepared->contentType, ...self::NO_STORE]);
    }

    private function canManage(Request $request): bool
    {
        return array_all(self::MANAGE, fn (Permission $permission): bool => (bool) $request->user()?->can($permission->value));
    }

    /** @param  array<string, mixed>  $props */
    private function page(Request $request, string $component, array $props): SymfonyResponse
    {
        $response = Inertia::render($component, $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
