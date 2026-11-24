<?php

namespace App\Http\Controllers;

use App\Http\Requests\Persons\PersonExportRequest;
use App\Services\Export\PersonExportService;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PersonExportController extends Controller
{
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __invoke(PersonExportRequest $request, PersonExportService $export): StreamedResponse
    {
        $user = $request->user();
        $stream = $export->prepare(
            $request->criteria(),
            data_get($user->ui_preferences, 'person_columns'),
            (int) $user->getAuthIdentifier(),
            (string) $user->name,
        );

        return response()->streamDownload(
            $stream,
            'persons-'.Carbon::now()->format('Ymd-His').'.xlsx',
            ['Content-Type' => self::XLSX, 'Cache-Control' => 'no-store'],
        );
    }
}
