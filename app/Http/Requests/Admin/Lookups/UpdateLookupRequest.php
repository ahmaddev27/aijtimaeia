<?php

namespace App\Http\Requests\Admin\Lookups;

use App\Services\Lookups\LookupService;
use Illuminate\Contracts\Validation\ValidationRule;

/** The parent of an existing value is fixed; only its name and its is_active flag change. */
class UpdateLookupRequest extends StoreLookupRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['parent_id' => ['prohibited']] + parent::rules();
    }

    protected function exceptId(): ?int
    {
        return (int) $this->route('id');
    }

    protected function parentIdForUniqueness(): ?int
    {
        return app(LookupService::class)->parentIdOf($this->lookupType(), (int) $this->route('id'));
    }
}
