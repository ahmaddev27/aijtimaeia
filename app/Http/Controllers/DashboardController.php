<?php

namespace App\Http\Controllers;

use App\Services\Reports\DashboardPendingService;
use App\Services\Reports\DashboardShortcuts;
use App\Services\Reports\DashboardStatsFilters;
use App\Services\Reports\DashboardStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        DashboardStatsService $stats,
        DashboardStatsFilters $visibility,
        DashboardShortcuts $shortcuts,
        DashboardPendingService $feed,
    ): Response {
        $user = $request->user();

        // A closure, so the 60-second partial reload (`only: ['stats']`) is what re-reads the cache.
        return Inertia::render('dashboard', [
            'shortcuts' => $shortcuts->for($user),
            'stats' => $visibility->canSeeAny($user) ? fn (): ?array => $visibility->filter($user, $stats->snapshot()) : null,
            'recent_pending' => $feed->for($user),
        ]);
    }

    public function stats(Request $request, DashboardStatsService $stats, DashboardStatsFilters $visibility): JsonResponse
    {
        return response()->json($visibility->filter($request->user(), $stats->snapshot()))->header('Cache-Control', 'no-store');
    }
}
