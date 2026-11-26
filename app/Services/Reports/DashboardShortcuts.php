<?php

namespace App\Services\Reports;

use App\Models\User;

/** The screens the dashboard links to, filtered by what the user may open (never by hiding alone). */
class DashboardShortcuts
{
    /** @var list<array{0: string, 1: string, 2: string}> key (also the permission, except where it differs), permission, route name */
    private const SCREENS = [
        ['persons.view', 'persons.view', 'persons.index'],
        ['case_studies.create', 'case_studies.create', 'case-studies.create'],
        ['disbursements.view', 'disbursements.view', 'disbursements.index'],
        ['disbursements.pending', 'disbursements.view', 'disbursements.pending'],
        ['reports.view', 'reports.view', 'reports.case-studies'],
        ['data_review.manage', 'data_review.manage', 'admin.data-reviews.index'],
        ['lookups.manage', 'lookups.manage', 'admin.lookups.index'],
        ['users.manage', 'users.manage', 'admin.users.index'],
        ['roles.manage', 'roles.manage', 'roles.index'],
        ['audit.view', 'audit.view', 'audit.index'],
    ];

    /** @return list<array{key: string, label: string, href: string}> */
    public function for(User $user): array
    {
        $shortcuts = [];

        foreach (self::SCREENS as [$key, $permission, $route]) {
            $user->can($permission) && $shortcuts[] = [
                'key' => $key,
                'label' => __('dashboard.shortcuts.'.str_replace('.', '_', $key)),
                'href' => route($route, absolute: false),
            ];
        }

        return $shortcuts;
    }
}
