<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * The Inertia layer of the public request link. It shares nothing about the internal system: no user, no permissions,
 * no navigation, no application name and no asset version (the version is a hash of the internal build files).
 * Only the validation errors of the page's own form travel with it.
 */
class HandlePublicInertiaRequests extends Middleware
{
    /** @var string */
    protected $rootView = 'intake';

    public function version(Request $request): ?string
    {
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return parent::share($request);
    }
}
