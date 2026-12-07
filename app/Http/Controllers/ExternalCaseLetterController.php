<?php

namespace App\Http\Controllers;

use App\Exceptions\ExportLimitReached;
use App\Http\Requests\ExternalCases\PrintExternalCaseRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\ExternalCases\ExternalCaseLetterService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExternalCaseLetterController extends Controller
{
    private const AUDIT_TABLE = 'external_case_letter';

    /** Streams the letter to the device; the PDF is built in memory and never stored. It holds the same per-user lock and system slot as an export. */
    public function __invoke(PrintExternalCaseRequest $request, ExternalCaseLetterService $letters, ExportConcurrencyGuard $guard, AuditLogger $audit): StreamedResponse
    {
        $case = $request->externalCase();
        $details = ['type' => self::AUDIT_TABLE, 'format' => 'pdf'];

        try {
            $pdf = $guard->run((int) $request->user()?->getAuthIdentifier(), fn (): string => $letters->pdf($case));
        } catch (ExportLimitReached $refused) {
            $audit->exportRefused(self::AUDIT_TABLE, [], $refused->reason, $details);

            throw $refused;
        }

        // Only a letter that was built is a print: ids only, never the person's data.
        $audit->exported(self::AUDIT_TABLE, [], 1, [...$details, 'external_case_id' => $case->getKey()]);

        return response()->streamDownload(
            static function () use ($pdf): void {
                echo $pdf;
            },
            ExternalCaseLetterService::fileName($case),
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
            'inline',
        );
    }
}
