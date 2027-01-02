<?php

namespace Tests\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;

/** Lets feature tests render app.blade.php without running `npm run build`. */
final class FakeViteManifest
{
    private const DIRECTORY = 'build-testing';

    public static function install(): void
    {
        $entries = ['resources/js/app.tsx', 'resources/js/pages/dashboard.tsx', 'resources/js/pages/auth/login.tsx',
            'resources/js/pages/admin/users/index.tsx', 'resources/js/pages/admin/users/show.tsx', 'resources/js/pages/admin/roles/index.tsx', 'resources/js/pages/admin/audit/index.tsx', 'resources/js/pages/persons/index.tsx', 'resources/js/pages/admin/data-reviews/index.tsx',
            'resources/js/pages/admin/lookups/index.tsx', 'resources/js/pages/persons/show.tsx', 'resources/js/pages/admin/letter-settings/index.tsx', 'resources/js/pages/admin/data-copy/index.tsx', 'resources/js/pages/persons/create.tsx', 'resources/js/pages/persons/edit.tsx', 'resources/js/pages/case-studies/index.tsx',
            'resources/js/pages/reports/persons/structure.tsx', 'resources/js/pages/reports/persons/tasks.tsx', 'resources/js/pages/reports/persons/lists.tsx', 'resources/js/pages/reports/persons/quality.tsx', 'resources/js/pages/disbursements/index.tsx', 'resources/js/pages/disbursements/card.tsx', 'resources/js/pages/case-studies/create.tsx', 'resources/js/pages/case-studies/edit.tsx', 'resources/js/pages/case-studies/import.tsx', 'resources/js/pages/case-studies/show.tsx', 'resources/js/pages/reports/case-studies/index.tsx', 'resources/js/pages/reports/case-studies/disbursements.tsx', 'resources/js/pages/disbursements/pending.tsx',
            'resources/js/pages/external-cases/index.tsx', 'resources/js/pages/external-cases/show.tsx', 'resources/js/pages/external-cases/edit.tsx', 'resources/js/pages/external-cases/create.tsx', 'resources/js/pages/admin/intake-tickets/index.tsx', 'resources/js/pages/admin/member-intake/index.tsx', 'resources/js/pages/external-cases/batches/index.tsx', 'resources/js/pages/external-cases/batches/create.tsx', 'resources/js/pages/external-cases/batches/show.tsx',
            'resources/js/pages/correspondences/index.tsx', 'resources/js/pages/correspondences/create.tsx', 'resources/js/pages/correspondences/edit.tsx',
            'resources/js/pages/governorate/member-requests/index.tsx', 'resources/js/pages/governorate/member-requests/show.tsx', 'resources/js/pages/admin/governorate-accounts/index.tsx',
            'resources/js/pages/governorate/letters/index.tsx', 'resources/js/pages/governorate/letters/create.tsx', 'resources/js/pages/governorate/letters/show.tsx',
            'resources/js/pages/governorate/cases/create.tsx', 'resources/js/pages/governorate/cases/import.tsx', 'resources/js/pages/governorate/home.tsx',
            'resources/js/pages/incoming-letters/index.tsx', 'resources/js/pages/incoming-letters/show.tsx', 'resources/js/pages/incoming-letters/request.tsx',
            'resources/js/pages/settings/appearance.tsx', 'resources/js/pages/settings/profile.tsx',
            'resources/js/pages/budgets/index.tsx', 'resources/js/pages/budgets/governorate.tsx', 'resources/js/pages/budgets/monthly.tsx', 'resources/js/pages/budgets/funds.tsx',
            'resources/js/pages/sheet-check/index.tsx', 'resources/js/pages/structure-check/index.tsx',
            'resources/js/pages/saved-lists/index.tsx', 'resources/js/pages/saved-lists/create.tsx', 'resources/js/pages/saved-lists/show.tsx',
            'resources/js/pages/martyrs/index.tsx', 'resources/js/pages/martyrs/show.tsx', 'resources/js/pages/martyrs/form.tsx',
            'resources/js/pages/intake/martyr-start.tsx', 'resources/js/pages/intake/martyr-form.tsx', 'resources/js/pages/intake/martyr-done.tsx',
            'resources/js/intake.tsx', 'resources/js/pages/intake/start.tsx', 'resources/js/pages/intake/form.tsx', 'resources/js/pages/intake/done.tsx'];
        $manifest = [];

        foreach ($entries as $entry) {
            $manifest[$entry] = ['file' => 'assets/'.basename($entry, '.tsx').'.js', 'isEntry' => true, 'src' => $entry];
        }

        File::ensureDirectoryExists(public_path(self::DIRECTORY));
        File::put(public_path(self::DIRECTORY.'/manifest.json'), json_encode($manifest, JSON_THROW_ON_ERROR));
        Vite::useBuildDirectory(self::DIRECTORY);
    }

    public static function remove(): void
    {
        File::deleteDirectory(public_path(self::DIRECTORY));
    }
}
