<?php

namespace App\Http\Requests\ExternalCases;

use App\Enums\Permission;
use App\Models\ExternalCaseBatch;
use App\Repositories\Contracts\ExternalCaseBatchRepository;
use App\Support\GovernorateAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request that names one batch in its URL. Authorization goes through ExternalCaseBatchPolicy, so the governorate
 * restriction holds on a direct URL too. An unknown id is a 404 for users who see every governorate and a 403 for the rest, and only after the route's permission middleware let the user in.
 */
abstract class ExternalCaseBatchRequest extends FormRequest
{
    private ?ExternalCaseBatch $batch = null;

    /** The policy ability this route needs: view, print or export. */
    abstract protected function ability(): string;

    /**
     * A user limited to a governorate gets the same 403 for an unknown id and for another governorate's batch, so ids cannot be
     * probed. A user who sees every governorate learns nothing from a 404.
     */
    public function authorize(ExternalCaseBatchRepository $batches): bool
    {
        $user = $this->user();
        $this->batch = $batches->find((int) $this->route('externalCaseBatch'));

        if ($user === null) {
            return false;
        }

        if ($this->batch === null) {
            abort(GovernorateAccess::seesAll($user, Permission::ExternalCasesAllGovernorates) ? 404 : 403);
        }

        return $user->can($this->ability(), $this->batch);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [];
    }

    public function batch(): ExternalCaseBatch
    {
        return $this->batch ?? abort(404);
    }
}
