<?php

namespace App\Services\Reports;

use App\Models\User;

/** The screens the dashboard links to, filtered by what the user may open (never by hiding alone). */
class DashboardShortcuts
{
    /** @var array<string, string> permission => route name */
    private const SCREENS = [
        'persons.view' => 'persons.index',
        'data_review.manage' => 'admin.data-reviews.index',
        'lookups.manage' => 'admin.lookups.index',
        'users.manage' => 'admin.users.index',
        'roles.manage' => 'roles.index',
        'audit.view' => 'audit.index',
    ];

    /** @return list<array{key: string, label: string, href: string}> */
    public function for(User $user): array
    {
        $shortcuts = [];

        foreach (self::SCREENS as $permission => $route) {
            $user->can($permission) && $shortcuts[] = [
                'key' => $permission,
                'label' => __('dashboard.shortcuts.'.str_replace('.', '_', $permission)),
                'href' => route($route, absolute: false),
            ];
        }

        return $shortcuts;
    }
}
