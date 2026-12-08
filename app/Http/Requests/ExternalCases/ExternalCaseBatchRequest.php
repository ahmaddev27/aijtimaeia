<?php

namespace App\Http\Requests\ExternalCases;

use App\Models\ExternalCaseBatch;
use App\Repositories\Contracts\ExternalCaseBatchRepository;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request that names one batch in its URL. Authorization goes through ExternalCaseBatchPolicy, so the governorate
 * restriction holds on a direct URL too. An unknown id is a 404, and only after the route's permission middleware let the user in.
 */
abstract class ExternalCaseBatchRequest extends FormRequest
{
    private ?ExternalCaseBatch $batch = null;

    /** The policy ability this route needs: view, print or export. */
    abstract protected function ability(): string;

    public function authorize(): bool
    {
        return $this->user()?->can($this->ability(), $this->batch()) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [];
    }

    public function batch(): ExternalCaseBatch
    {
        return $this->batch ??= app(ExternalCaseBatchRepository::class)->find((int) $this->route('externalCaseBatch')) ?? abort(404);
    }
}
