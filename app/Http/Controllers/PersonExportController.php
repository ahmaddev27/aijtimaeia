<?php

namespace App\Http\Controllers;

use App\Http\Requests\Persons\PersonExportRequest;
use App\Services\Export\PersonExportService;
use App\Services\Persons\ColumnPreferenceService;
use App\Support\BusinessTime;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PersonExportController extends Controller
{
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __invoke(PersonExportRequest $request, PersonExportService $export, ColumnPreferenceService $columns): StreamedResponse
    {
        $user = $request->user();
        $stream = $export->prepare(
            $request->criteria(),
            $columns->visibleFor($user),
            (int) $user->getAuthIdentifier(),
        );

        return response()->streamDownload(
            $stream,
            'persons-'.BusinessTime::fileStamp().'.xlsx',
            ['Content-Type' => self::XLSX, 'Cache-Control' => 'no-store'],
        );
    }
}
