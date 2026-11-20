<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\TwoFactorQrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TwoFactorQrCodeController extends Controller
{
    public function __construct(private readonly TwoFactorQrService $qrCodes) {}

    public function show(Request $request): JsonResponse
    {
        abort_if($request->user()->two_factor_secret === null, 404);

        return response()->json(['src' => $this->qrCodes->dataUri($request->user())])
            ->header('Cache-Control', 'no-store');
    }
}
