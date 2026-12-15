<?php

namespace App\Http\Middleware;

use App\Enums\AccountType;
use App\Models\User;
use App\Repositories\Contracts\GovernorateLetterRepository;
use App\Services\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly GovernorateLetterRepository $letters,
    ) {}

    /**
     * Pages of a signed-in user keep their props in the browser history encrypted, so the
     * back button on a shared device cannot show them after logout (the key dies with the session).
     */
    public function handle(Request $request, Closure $next)
    {
        Inertia::encryptHistory($request->user() !== null);

        return parent::handle($request, $next);
    }

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $this->sharedUser($request->user()),
                'permissions' => $this->permissions->namesFor($request->user()),
            ],
            'flash' => [
                // New on every response that flashes something, so two equal messages in a row still show:
                // Inertia 3 keeps the old props object when the new one is deeply equal.
                'id' => fn () => $this->flashId($request),
                // Only the status message: one-time secrets such as the generated password are never shared here.
                'status' => fn () => $this->statusMessage($request->session()->get('status')),
                'error' => fn () => $request->session()->get('error'),
                // Set once after the password was confirmed for the audit wipe: the page reopens its dialog.
                'resumeWipe' => fn () => (bool) $request->session()->get('resume_wipe', false),
            ],
            // The sidebar counter of the letters nobody opened yet; only for those who may read them.
            'incomingLetters' => fn () => $this->unopenedLetters($request->user()),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Only what the front end reads. The model is never shared whole: its roles relation would carry every
     * permission object with ids, timestamps and pivot data into each page.
     *
     * @return array{id: int, name: string, username: string, account_type: string}|null
     */
    private function sharedUser(?User $user): ?array
    {
        return $user === null ? null : [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'account_type' => ($user->account_type ?? AccountType::Staff)->value,
        ];
    }

    private function unopenedLetters(?User $user): ?int
    {
        return $user?->can('governorate_letters.view') === true ? $this->letters->unopenedCount() : null;
    }

    /** A Fortify status slug becomes its Arabic text; any other message is already text. */
    private function flashId(Request $request): ?string
    {
        $flashed = $request->session()->get('status') !== null || $request->session()->get('error') !== null;

        return $flashed ? (string) Str::uuid() : null;
    }

    private function statusMessage(mixed $status): mixed
    {
        $key = 'auth.status.'.$status;

        return is_string($status) && Lang::has($key) ? __($key) : $status;
    }
}
