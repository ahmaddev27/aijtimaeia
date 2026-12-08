<?php

namespace App\Http\Controllers\Intake;

use App\Http\Controllers\Controller;
use App\Services\Intake\PublicLetterheadService;
use Illuminate\Http\Response;

/** The letterhead image of the letter settings, served to the public pages; 404 when none is set. */
class PublicLetterheadController extends Controller
{
    public function __invoke(PublicLetterheadService $letterhead): Response
    {
        $image = $letterhead->image() ?? abort(404);

        return response($image['bytes'], 200, ['Content-Type' => $image['mime'], 'X-Content-Type-Options' => 'nosniff']);
    }
}
