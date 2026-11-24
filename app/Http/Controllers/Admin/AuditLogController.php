<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Audit\AuditFilterRequest;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Read-only: the audit trail has a list and an export, and no route that edits or deletes an entry. */
class AuditLogController extends Controller
{
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(private readonly AuditLogService $audit) {}

    public function index(AuditFilterRequest $request): Response
    {
        return Inertia::render('admin/audit/index', $this->audit->screen($request->filters()));
    }

    public function export(AuditFilterRequest $request): StreamedResponse
    {
        $filters = $request->filters();
        $exporter = (string) $request->user()?->name;

        $stream = $this->audit->guardedExport($filters, $exporter, (int) $request->user()?->getAuthIdentifier());

        return response()->streamDownload(
            $stream,
            'audit-log-'.Carbon::now()->format('Ymd-His').'.xlsx',
            ['Content-Type' => self::XLSX, 'Cache-Control' => 'no-store'],
        );
    }
}
