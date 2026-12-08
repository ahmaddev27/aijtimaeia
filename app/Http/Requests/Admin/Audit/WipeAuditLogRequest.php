<?php

namespace App\Http\Requests\Admin\Audit;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class WipeAuditLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('wipe-audit-log');
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        // The screen asks for the same word; checking it here keeps a hand-made request from skipping the typed step.
        return ['confirmation' => ['required', 'string', 'in:'.__('audit.wipe.word')]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['confirmation.in' => __('audit.wipe.word_mismatch')];
    }
}
