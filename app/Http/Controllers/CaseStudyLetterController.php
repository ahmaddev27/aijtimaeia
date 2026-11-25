<?php

namespace App\Http\Controllers;

use App\Models\CaseStudy;
use App\Services\CaseStudies\CaseStudyLetterService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CaseStudyLetterController extends Controller
{
    /** Streams the letter to the device; the PDF is built in memory and never stored. */
    public function __invoke(CaseStudy $caseStudy, CaseStudyLetterService $letters): StreamedResponse
    {
        $pdf = $letters->pdf($caseStudy);

        return response()->streamDownload(
            static function () use ($pdf): void {
                echo $pdf;
            },
            CaseStudyLetterService::fileName($caseStudy),
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
            'inline',
        );
    }
}
