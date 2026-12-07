<?php

namespace App\Services\ExternalCases;

use App\Enums\ExternalCaseStatus;
use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\MaritalStatus;
use App\Models\ExternalCase;
use App\Support\BusinessTime;
use App\Support\OutgoingNumber;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Shapes a request for the screens: one line of the previous-requests list and the show page. The person on the
 * show page comes from the frozen snapshot, never from the live person. Amounts stay strings next to their currency.
 */
class ExternalCasePresenter
{
    private const DATE_FORMAT = 'd-m-Y';

    /** @return array<string, mixed> */
    public function alertRow(ExternalCase $case): array
    {
        return [
            'id' => $case->id,
            'number' => $this->number($case),
            'date' => $this->date($case->letter_date),
            'amount' => $case->amount,
            'currency' => $case->currency?->value,
            'currency_label' => $case->currency?->label(),
            'status' => $case->status->value,
            'status_label' => $case->status->label(),
            'is_open' => $this->isOpen($case->status),
        ];
    }

    /**
     * The case must have its creator, reviewer, disburser and rejecter loaded (names only).
     *
     * @return array<string, mixed>
     */
    public function show(ExternalCase $case): array
    {
        return [
            'id' => $case->id,
            'number' => $this->number($case),
            'status' => ['value' => $case->status->value, 'label' => $case->status->label()],
            'letter_date' => $this->date($case->letter_date),
            'person' => $this->person((array) $case->person_snapshot),
            'family_size' => $case->family_size,
            'housing_type' => $case->housing_type->label(),
            'housing_condition' => $case->housing_condition,
            'rent' => $case->rent_amount === null ? null : [
                'amount' => $case->rent_amount,
                'currency' => $case->rent_currency?->value,
                'currency_label' => $case->rent_currency?->label(),
            ],
            'case_description' => $case->case_description,
            'amount' => $case->amount,
            'currency' => $case->currency?->value,
            'currency_label' => $case->currency?->label(),
            'signatory' => $case->signatory_name,
            'created_by' => $case->creator?->name,
            'created_at' => $this->dateTime($case->created_at),
            'review' => $case->reviewed_at === null ? null : [
                'at' => $this->dateTime($case->reviewed_at), 'by' => $case->reviewer?->name, 'note' => $case->review_note,
            ],
            'disbursement' => $case->disbursed_at === null ? null : ['at' => $this->dateTime($case->disbursed_at), 'by' => $case->disburser?->name],
            'rejection' => $case->rejected_at === null ? null : [
                'at' => $this->dateTime($case->rejected_at), 'by' => $case->rejecter?->name, 'reason' => $case->rejection_reason,
            ],
        ];
    }

    public function number(ExternalCase $case): string
    {
        return (new OutgoingNumber($case->outgoing_number, $case->outgoing_year))->display();
    }

    /** A request that is neither finished nor turned down: the entry form warns about it. */
    public function isOpen(ExternalCaseStatus $status): bool
    {
        return ! in_array($status, [ExternalCaseStatus::Disbursed, ExternalCaseStatus::Rejected, ExternalCaseStatus::GovernorateDeclined], true);
    }

    public function date(CarbonInterface|string|null $date): ?string
    {
        return $date === null ? null : Carbon::make($date)?->format(self::DATE_FORMAT);
    }

    public function dateTime(CarbonInterface|string|null $moment): ?string
    {
        $moment = $moment === null ? null : Carbon::make($moment);

        return $moment === null ? null : BusinessTime::fromUtc($moment)->format(self::DATE_FORMAT.' H:i');
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, string|null>
     */
    private function person(array $snapshot): array
    {
        $gender = Gender::tryFrom((string) ($snapshot['gender'] ?? ''));

        return [
            'full_name' => $snapshot['full_name'] ?? null,
            'national_id' => $snapshot['national_id'] ?? null,
            'id_status' => IdStatus::tryFrom((string) ($snapshot['id_status'] ?? ''))?->label(),
            'gender' => $gender?->label(),
            'birth_date' => $this->date($snapshot['birth_date'] ?? null),
            'marital_status' => MaritalStatus::tryFrom((string) ($snapshot['marital_status'] ?? ''))?->label($gender),
            'phone' => $snapshot['phone'] ?? null,
            'governorate' => $snapshot['governorate'] ?? null,
            'address' => $snapshot['address'] ?? null,
        ];
    }
}
