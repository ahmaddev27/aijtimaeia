<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Audit\AuditFilterRequest;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Read-only: a list and an export. The one wipe lives in AuditLogWipeController. */
class AuditLogController extends Controller
{
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(private readonly AuditLogService $audit) {}

    public function index(AuditFilterRequest $request): Response
    {
        $canWipe = Gate::allows('wipe-audit-log');

        return Inertia::render('admin/audit/index', $this->audit->screen($request->filters(), $canWipe));
    }

    public function export(AuditFilterRequest $request): StreamedResponse
    {
        $filters = $request->filters();

        $stream = $this->audit->guardedExport($filters, (int) $request->user()?->getAuthIdentifier());

        return response()->streamDownload(
            $stream,
            'audit-log-'.Carbon::now()->format('Ymd-His').'.xlsx',
            ['Content-Type' => self::XLSX, 'Cache-Control' => 'no-store'],
        );
    }
}
