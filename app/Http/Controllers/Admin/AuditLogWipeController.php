<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Audit\WipeAuditLogRequest;
use App\Services\Audit\AuditLogWipeService;
use Illuminate\Http\RedirectResponse;

/** The only route that deletes audit entries: super admin only, see routes/admin/audit.php. */
class AuditLogWipeController extends Controller
{
    public function __construct(private readonly AuditLogWipeService $wipe) {}

    public function __invoke(WipeAuditLogRequest $request): RedirectResponse
    {
        $removed = $this->wipe->wipe();

        return to_route('audit.index')->with('status', __('audit.wipe.done', ['count' => $removed]));
    }
}
