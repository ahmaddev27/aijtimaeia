<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Services\Reports\DashboardShortcuts;
use App\Services\Reports\DashboardStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardStatsService $stats, DashboardShortcuts $shortcuts): Response
    {
        $user = $request->user();

        // A closure, so the 60-second partial reload (`only: ['stats']`) is what re-reads the cache.
        return Inertia::render('dashboard', [
            'shortcuts' => $shortcuts->for($user),
            'stats' => $user->can(Permission::ReportsView->value) ? fn (): array => $stats->snapshot() : null,
        ]);
    }

    public function stats(DashboardStatsService $stats): JsonResponse
    {
        return response()->json($stats->snapshot())->header('Cache-Control', 'no-store');
    }
}
