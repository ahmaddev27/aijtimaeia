<?php

namespace App\Http\Requests\Correspondences;

use App\Enums\Permission;
use App\Services\Correspondences\CorrespondenceService;
use App\Services\Correspondences\EditedCorrespondence;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The fields the user changed on a letter's page. A field that is sent counts whatever its value: a cleared one arrives
 * as null. Whether a line or a text belongs to this letter is decided by the service, under a lock.
 */
class UpdateCorrespondenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CorrespondencesCreate->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:5100'],
            'roles' => ['nullable', 'array', 'max:'.CorrespondenceService::MAX_STUDIES],
            'roles.*' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...(array) __('correspondences.attributes'), 'roles.*' => __('correspondences.role_attribute')];
    }

    public function correspondenceId(): int
    {
        return (int) $this->route('correspondence');
    }

    public function edited(): EditedCorrespondence
    {
        $data = $this->validated();
        $roles = [];

        foreach ((array) ($data['roles'] ?? []) as $lineId => $role) {
            // A key that is no number names no line: 0 is refused like any other foreign one.
            $roles[(int) $lineId] = $role === null ? null : (string) $role;
        }

        return new EditedCorrespondence(
            hasReason: array_key_exists('reason', $data),
            reason: isset($data['reason']) ? (string) $data['reason'] : null,
            roles: $roles,
        );
    }
}
