<?php

namespace App\Http\Controllers;

use App\Exceptions\ExportLimitReached;
use App\Http\Requests\Correspondences\PrintCorrespondenceRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Correspondences\CorrespondenceDocumentService;
use App\Services\Export\ExportConcurrencyGuard;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CorrespondencePdfController extends Controller
{
    private const AUDIT_TABLE = 'correspondence';

    /**
     * Streams the letter to the device; the PDF is built in memory from the stored snapshots and never saved. It
     * holds the same per-user lock and system slot as an export, so a second concurrent download is refused with a 429.
     */
    public function __invoke(
        PrintCorrespondenceRequest $request,
        CorrespondenceDocumentService $documents,
        ExportConcurrencyGuard $guard,
        AuditLogger $audit,
    ): StreamedResponse {
        $letter = $documents->find($request->correspondenceId());
        $details = ['type' => self::AUDIT_TABLE, 'format' => 'pdf'];

        try {
            $pdf = $guard->run((int) $request->user()?->getAuthIdentifier(), fn (): string => $documents->pdf($letter));
        } catch (ExportLimitReached $refused) {
            $audit->exportRefused(self::AUDIT_TABLE, [], $refused->reason, $details);

            throw $refused;
        }

        // Only a letter that was built is a print: ids only, never a person's data.
        $audit->exported(self::AUDIT_TABLE, [], 1, $details + ['correspondence_id' => $letter->getKey()]);

        return response()->streamDownload(
            static function () use ($pdf): void {
                echo $pdf;
            },
            CorrespondenceDocumentService::fileName($letter),
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
            'inline',
        );
    }
}
