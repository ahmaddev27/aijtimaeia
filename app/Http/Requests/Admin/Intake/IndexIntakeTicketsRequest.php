<?php

namespace App\Http\Requests\Admin\Intake;

use App\Services\Intake\IntakeTicketFilterInput;
use App\Services\Intake\IntakeTicketFilters;
use App\Support\IntakePeriod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class IndexIntakeTicketsRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'period' => ['nullable', 'date_format:Y-m'],
            'ticket_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
        ] + app(IntakeTicketFilterInput::class)->rules();
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->user() !== null) {
                app(IntakeTicketFilterInput::class)->assertAllowed($this->user(), $this->all());
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('intake.attributes');
    }

    public function filters(): IntakeTicketFilters
    {
        $period = filled($this->validated('period')) ? IntakePeriod::fromMonth((string) $this->validated('period')) : IntakePeriod::current();

        return app(IntakeTicketFilterInput::class)->filters($this->validated(), $period);
    }

    /** The ticket whose timeline is open in the side panel. */
    public function ticketId(): ?int
    {
        return filled($this->validated('ticket_id')) ? (int) $this->validated('ticket_id') : null;
    }
}
