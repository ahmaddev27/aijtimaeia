<?php

namespace App\Http\Controllers\Intake;

use App\Http\Controllers\Controller;
use App\Services\Intake\PublicLetterheadService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The letterhead image of the letter settings, served to the public pages; 404 when none is set. */
class PublicLetterheadController extends Controller
{
    public function __invoke(Request $request, PublicLetterheadService $letterhead): Response
    {
        $letterhead->exists() || abort(404);
        $image = $letterhead->image() ?? abort(404);

        $response = response($image['bytes'], 200, ['Content-Type' => $image['mime'], 'X-Content-Type-Options' => 'nosniff']);
        $response->setPublic()->setMaxAge(3600)->setEtag(md5($image['bytes']));
        $response->isNotModified($request);

        return $response;
    }
}
