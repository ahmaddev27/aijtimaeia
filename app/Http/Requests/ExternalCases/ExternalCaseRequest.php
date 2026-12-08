<?php

namespace App\Http\Requests\ExternalCases;

use App\Models\ExternalCase;
use App\Repositories\Contracts\ExternalCaseRepository;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request that names one external case in its URL. Authorization goes through ExternalCasePolicy, so the
 * governorate restriction holds on every route, a direct URL included. An unknown id is a 404, and only after the
 * route's permission middleware let the user in.
 */
abstract class ExternalCaseRequest extends FormRequest
{
    private ?ExternalCase $case = null;

    /** The policy ability this route needs: view, update, delete or print. */
    abstract protected function ability(): string;

    public function authorize(): bool
    {
        return $this->user()?->can($this->ability(), $this->externalCase()) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [];
    }

    public function externalCase(): ExternalCase
    {
        return $this->case ??= app(ExternalCaseRepository::class)->find((int) $this->route('externalCase')) ?? abort(404);
    }
}
