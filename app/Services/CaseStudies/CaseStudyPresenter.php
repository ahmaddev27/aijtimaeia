<?php

namespace App\Services\CaseStudies;

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\MaritalStatus;
use App\Models\CaseStudy;
use App\Services\Budgets\BudgetLineOptionsService;
use App\Services\Budgets\BudgetLineRef;
use App\Services\SettingsService;
use App\Support\BusinessTime;
use App\Support\OutgoingNumber;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Shapes a case study for the screens: the alert on the create form (previous and pending studies) and the study
 * page. Amounts stay strings with their currency next to them and are never added together.
 */
class CaseStudyPresenter
{
    private const DATE_FORMAT = 'd-m-Y';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly BudgetLineOptionsService $lines,
    ) {}

    /**
     * One line of the duplicate alert (FR-CS-02): number, date, amount with its currency and status.
     *
     * @return array<string, mixed>
     */
    public function alertRow(CaseStudy $study): array
    {
        return [
            'id' => $study->id,
            'number' => $this->number($study),
            'date' => $this->date($study->letter_date),
            'amount' => $study->amount,
            'currency' => $study->currency?->value,
            'currency_label' => $study->currency?->label(),
            'status' => $study->status->value,
            'status_label' => $study->status->label(),
        ];
    }

    /**
     * The study page. The person comes from the frozen snapshot, never from the live person; the signatory is the current letter setting, as the letter prints it.
     *
     * @return array<string, mixed>
     */
    public function show(CaseStudy $study): array
    {
        $letter = $this->settings->letter();

        return [
            ...$this->alertRow($study),
            'proposed' => $this->proposed($study),
            'person_id' => $study->person_id,
            'governorate_id' => $study->governorate_id,
            'person' => $this->person($study->person_snapshot ?? []),
            'task_title' => $study->task_title,
            'sender' => $study->sender_name,
            'family_size' => $study->family_size,
            'housing_type' => $study->housing_type?->label(),
            'housing_condition' => $study->housing_condition,
            'rent' => $study->rent_amount === null ? null : [
                'amount' => $study->rent_amount,
                'currency' => $study->rent_currency?->value,
                'currency_label' => $study->rent_currency?->label(),
            ],
            'case_description' => $study->case_description,
            'signatory' => $letter->signatoryName,
            'created_by' => $study->creator?->name,
            'created_at' => $this->dateTime($study->created_at),
            'disbursement' => $study->disbursed_at === null ? null : [
                'at' => $this->day($study->disbursed_at),
                'by' => $study->disburser?->name,
                'line' => $this->lines->nameOf(BudgetLineRef::charged($study->governorate_id, $study->budget_fund_id, $study->budget_governorate_id)),
            ],
            'rejection' => $study->rejected_at === null ? null : [
                'at' => $this->dateTime($study->rejected_at), 'by' => $study->rejecter?->name, 'reason' => $study->rejection_reason,
            ],
        ];
    }

    /**
     * What the governorate proposed in its letter (#373), shown beside the approved amount and never added to anything.
     *
     * @return array{amount: string, currency: string, currency_label: string}|null
     */
    public function proposed(CaseStudy $study): ?array
    {
        if ($study->proposed_amount === null || $study->proposed_currency === null) {
            return null;
        }

        return [
            'amount' => $study->proposed_amount,
            'currency' => $study->proposed_currency->value,
            'currency_label' => $study->proposed_currency->label(),
        ];
    }

    public function number(CaseStudy $study): string
    {
        return (new OutgoingNumber($study->outgoing_number, $study->outgoing_year))->display();
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, string|null>
     */
    private function person(array $snapshot): array
    {
        $gender = Gender::tryFrom((string) ($snapshot['gender'] ?? ''));
        $marital = MaritalStatus::tryFrom((string) ($snapshot['marital_status'] ?? ''));

        return [
            'full_name' => $snapshot['full_name'] ?? null,
            'national_id' => $snapshot['national_id'] ?? null,
            'id_status' => IdStatus::tryFrom((string) ($snapshot['id_status'] ?? ''))?->label(),
            'gender' => $gender?->label(),
            'birth_date' => $this->plainDate($snapshot['birth_date'] ?? null),
            'marital_status' => $marital?->label($gender),
            'address' => $snapshot['address'] ?? null,
            'phone_primary' => $snapshot['phone_primary'] ?? null,
            'governorate' => $snapshot['governorate'] ?? null,
            'sector' => $snapshot['sector'] ?? null,
            'region' => $snapshot['region'] ?? null,
        ];
    }

    private function plainDate(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? date(self::DATE_FORMAT, (int) strtotime($value)) : null;
    }

    /** A date as shown on the screens (dd-mm-yyyy), or null when there is none. */
    public function date(CarbonInterface|string|null $date): ?string
    {
        return $date === null ? null : Carbon::make($date)?->format(self::DATE_FORMAT);
    }

    /** A moment in the business timezone (dd-mm-yyyy HH:mm), or null when there is none. */
    public function dateTime(CarbonInterface|string|null $moment): ?string
    {
        return $this->inBusinessZone($moment, self::DATE_FORMAT.' H:i');
    }

    /**
     * The day of a moment in the business timezone (dd-mm-yyyy), or null when there is none. A payment shows only its
     * day: when the day was picked (an import, a correction) the stored hour is one nobody entered.
     */
    public function day(CarbonInterface|string|null $moment): ?string
    {
        return $this->inBusinessZone($moment, self::DATE_FORMAT);
    }

    private function inBusinessZone(CarbonInterface|string|null $moment, string $format): ?string
    {
        $moment = $moment === null ? null : Carbon::make($moment);

        return $moment === null ? null : BusinessTime::fromUtc($moment)->format($format);
    }
}
