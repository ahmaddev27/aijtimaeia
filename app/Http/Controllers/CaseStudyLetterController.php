<?php

namespace App\Http\Controllers;

use App\Exceptions\ExportLimitReached;
use App\Models\CaseStudy;
use App\Services\Audit\AuditLogger;
use App\Services\CaseStudies\CaseStudyLetterService;
use App\Services\Export\ExportConcurrencyGuard;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CaseStudyLetterController extends Controller
{
    private const AUDIT_TABLE = 'case_study_letter';

    /**
     * Streams the letter to the device; the PDF is built in memory and never stored. Building it holds the same
     * per-user lock and system slot as an export (FR-EXP-04), so a second concurrent download is refused with a 429.
     */
    public function __invoke(
        Request $request,
        CaseStudy $caseStudy,
        CaseStudyLetterService $letters,
        ExportConcurrencyGuard $guard,
        AuditLogger $audit,
    ): StreamedResponse {
        $pdf = $this->build($request, $caseStudy, $letters, $guard, $audit);

        return response()->streamDownload(
            static function () use ($pdf): void {
                echo $pdf;
            },
            CaseStudyLetterService::fileName($caseStudy),
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
            'inline',
        );
    }

    private function build(Request $request, CaseStudy $caseStudy, CaseStudyLetterService $letters, ExportConcurrencyGuard $guard, AuditLogger $audit): string
    {
        try {
            $pdf = $guard->run((int) $request->user()?->getAuthIdentifier(), fn (): string => $letters->pdf($caseStudy));
        } catch (ExportLimitReached $refused) {
            $audit->exportRefused(self::AUDIT_TABLE, [], $refused->reason, ['type' => self::AUDIT_TABLE, 'format' => 'pdf']);

            throw $refused;
        }

        // Only a letter that was built is a print: ids only, never the person's data.
        $audit->exported(self::AUDIT_TABLE, [], 1, ['type' => self::AUDIT_TABLE, 'format' => 'pdf', 'case_study_id' => $caseStudy->getKey()]);

        return $pdf;
    }
}
