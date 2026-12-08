<?php

namespace App\Http\Controllers;

use App\Http\Requests\IncomingLetters\IndexIncomingLettersRequest;
use App\Services\Governorate\IncomingLetterPageService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IncomingLetterController extends Controller
{
    public function index(IndexIncomingLettersRequest $request, IncomingLetterPageService $pages): Response
    {
        return Inertia::render('incoming-letters/index', [
            'letters' => $pages->page($request->filters()),
            'filters' => (object) $request->filters()->used(),
            'statuses' => $pages->statusOptions(),
            'governorates' => $pages->governorateOptions(),
        ]);
    }

    public function show(Request $request, IncomingLetterPageService $pages, int $letter): Response
    {
        return Inertia::render('incoming-letters/show', ['letter' => $pages->open($request->user(), $letter)]);
    }

    public function memberRequest(IncomingLetterPageService $pages, int $letter, int $memberRequest): Response
    {
        return Inertia::render('incoming-letters/request', [
            'letterId' => $letter,
            'memberRequest' => $pages->request($letter, $memberRequest),
        ]);
    }
}
