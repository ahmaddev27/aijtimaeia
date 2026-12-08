<?php

namespace App\Http\Controllers;

use App\Exceptions\ExportLimitReached;
use App\Http\Requests\ExternalCases\PrintExternalCaseBatchRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\ExternalCases\ExternalCaseBatchPdfService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExternalCaseBatchPdfController extends Controller
{
    private const AUDIT_TABLE = 'external_case_batch_pdf';

    /** Streams the batch PDF; it is built in memory and never stored. It holds the same per-user lock and system slot as an export. */
    public function __invoke(PrintExternalCaseBatchRequest $request, ExternalCaseBatchPdfService $documents, ExportConcurrencyGuard $guard, AuditLogger $audit): StreamedResponse
    {
        $batch = $request->batch();
        $user = $request->user();
        $details = ['type' => self::AUDIT_TABLE, 'format' => 'pdf'];

        try {
            $pdf = $guard->run((int) $user->getAuthIdentifier(), fn (): string => $documents->pdf($batch, $user));
        } catch (ExportLimitReached $refused) {
            $audit->exportRefused(self::AUDIT_TABLE, [], $refused->reason, $details);

            throw $refused;
        }

        // Only a document that was built is a print: ids only, never a person's data.
        $audit->exported(self::AUDIT_TABLE, [], 1, [...$details, 'external_case_batch_id' => $batch->getKey()]);

        return response()->streamDownload(
            static function () use ($pdf): void {
                echo $pdf;
            },
            ExternalCaseBatchPdfService::fileStem($batch).'.pdf',
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
            'inline',
        );
    }
}
