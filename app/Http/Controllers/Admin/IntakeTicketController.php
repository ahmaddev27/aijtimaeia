<?php

namespace App\Http\Controllers\Admin;

use App\Enums\IntakeTicketDisplayStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Intake\GenerateIntakeTicketsRequest;
use App\Http\Requests\Admin\Intake\IndexIntakeTicketsRequest;
use App\Http\Requests\Admin\Intake\RevokeAllIntakeTicketsRequest;
use App\Http\Requests\Admin\Intake\SetIntakeQuotaRequest;
use App\Http\Requests\Admin\Intake\UpdateIntakeTicketNoteRequest;
use App\Http\Resources\Admin\IntakeTicketResource;
use App\Services\Intake\IntakeQuotaService;
use App\Services\Intake\IntakeTicketService;
use App\Services\Intake\TicketCodeCodec;
use App\Support\IntakePeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IntakeTicketController extends Controller
{
    /** The numbers are secrets: neither a proxy nor the browser may keep a response that holds one. */
    private const NO_STORE = ['Cache-Control' => 'no-store'];

    public function __construct(
        private readonly IntakeTicketService $tickets,
        private readonly IntakeQuotaService $quotas,
        private readonly TicketCodeCodec $codec,
    ) {}

    public function index(IndexIntakeTicketsRequest $request): Response
    {
        $filters = $request->filters();

        return Inertia::render('admin/intake-tickets/index', [
            'period' => IntakePeriod::toMonth($filters->period),
            'months' => $this->months(),
            'overview' => $this->tickets->overview($request->user(), $filters->period),
            'filters' => [
                'governorate_id' => $filters->governorateId,
                'status' => $filters->status?->value,
                'code' => $filters->code,
            ],
            'statuses' => array_map(
                fn (IntakeTicketDisplayStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
                IntakeTicketDisplayStatus::cases(),
            ),
            'tickets' => $filters->governorateId === null ? null : IntakeTicketResource::collection($this->tickets->list($request->user(), $filters)),
            'maxPerRequest' => GenerateIntakeTicketsRequest::MAX_PER_REQUEST,
            'codeDigits' => $this->codec->digits(),
        ]);
    }

    public function setQuota(SetIntakeQuotaRequest $request): RedirectResponse
    {
        $this->quotas->set($request->user(), $request->governorateId(), $request->period(), $request->quota());

        return back()->with('status', __('intake.status.quota_saved'));
    }

    /** JSON, not an Inertia redirect: the new numbers are shown once and must not travel through the session. */
    public function generate(GenerateIntakeTicketsRequest $request): JsonResponse
    {
        $codes = $this->tickets->generate($request->user(), $request->governorateId(), $request->period(), $request->count());

        return response()->json(['codes' => $codes], 201, self::NO_STORE);
    }

    public function reveal(Request $request, int $ticket): JsonResponse
    {
        return response()->json(['code' => $this->tickets->reveal($request->user(), $ticket)], 200, self::NO_STORE);
    }

    public function updateNote(UpdateIntakeTicketNoteRequest $request, int $ticket): RedirectResponse
    {
        $this->tickets->updateNote($request->user(), $ticket, $request->note());

        return back()->with('status', __('intake.status.note_saved'));
    }

    public function revoke(Request $request, int $ticket): RedirectResponse
    {
        $this->tickets->revoke($request->user(), $ticket);

        return back()->with('status', __('intake.status.revoked'));
    }

    public function revokeAll(RevokeAllIntakeTicketsRequest $request): RedirectResponse
    {
        $count = $this->tickets->revokeAll($request->user(), $request->governorateId(), $request->period());

        return back()->with('status', __('intake.status.revoked_all', ['count' => $count]));
    }

    /** @return list<array{value: string, label: string}> six months back, this month and a year ahead */
    private function months(): array
    {
        $current = IntakePeriod::current();

        return array_map(function (int $offset) use ($current): array {
            $month = $current->addMonths($offset);

            return ['value' => IntakePeriod::toMonth($month), 'label' => $month->format('m-Y')];
        }, range(-6, IntakePeriod::MAX_MONTHS_AHEAD));
    }
}
