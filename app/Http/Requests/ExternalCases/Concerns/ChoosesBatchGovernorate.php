<?php

namespace App\Http\Requests\ExternalCases\Concerns;

use App\Enums\Permission;
use App\Support\GovernorateAccess;
use Closure;
use Illuminate\Validation\Rule;

/**
 * The governorate a batch is made for (#327): an active governorate the user reaches. A user with a governorate of
 * their own may name it or omit it; a user who reaches all governorates names the one to batch.
 */
trait ChoosesBatchGovernorate
{
    /** @return array<int, mixed> */
    protected function governorateRules(bool $required): array
    {
        return [
            $required ? 'required' : 'nullable',
            'integer',
            Rule::exists('governorates', 'id')->where('is_active', true),
            function (string $attribute, mixed $value, Closure $fail): void {
                $user = $this->user();
                $reached = $user !== null && GovernorateAccess::permits($user, Permission::ExternalCasesAllGovernorates, (int) $value);
                $reached || $fail(__('external_cases.batch.governorate_forbidden'));
            },
        ];
    }

    /** @return array<string, string> */
    protected function governorateMessages(): array
    {
        return [
            'governorate_id.required' => __('external_cases.batch.governorate_required'),
            'governorate_id.integer' => __('external_cases.batch.governorate_invalid'),
            'governorate_id.exists' => __('external_cases.batch.governorate_invalid'),
        ];
    }

    public function governorateId(): ?int
    {
        $value = $this->validated('governorate_id');

        return $value === null ? null : (int) $value;
    }
}
