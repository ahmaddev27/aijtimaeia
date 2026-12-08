<?php

namespace App\Http\Requests\Governorate;

use Illuminate\Foundation\Http\FormRequest;

/** Accepting a request carries no input; the permission is checked here, the governorate boundary in the service. */
class ApproveMemberRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('member_requests.review') === true;
    }

    /** @return array<string, never> */
    public function rules(): array
    {
        return [];
    }
}
