<?php

namespace App\Services\ExternalCases;

use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Models\ExternalCase;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\CaseStudies\CaseStudyLetterService;
use App\Services\Pdf\CaseStudyLetterRenderer;
use App\Services\Pdf\LetterData;
use App\Services\Pdf\PreviousLetterRow;
use App\Services\SettingsService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Validation\ValidationException;

/**
 * Turns a request into the case-study letter template's data. The person comes from the frozen `person_snapshot`,
 * the recipient and the signatory from the current letter settings, the number from the external series, and the
 * «المهمة» line is left out (the task is empty). The previous-letters table lists the same person's other requests.
 */
class ExternalCaseLetterService
{
    public function __construct(
        private readonly ExternalCaseRepository $cases,
        private readonly CaseStudyLetterRenderer $renderer,
        private readonly Config $config,
        private readonly SettingsService $settings,
    ) {}

    public function data(ExternalCase $case): LetterData
    {
        $letter = $this->settings->letter();

        return new LetterData(
            outgoingNumber: $case->outgoing_number.'/'.$case->outgoing_year,
            issuedAt: self::moment($case),
            recipientName: $letter->recipientName,
            recipientTitle: $letter->recipientTitle,
            signatoryName: $letter->signatoryName,
            personName: self::value($case, 'full_name'),
            nationalId: self::value($case, 'national_id'),
            gender: Gender::tryFrom(self::value($case, 'gender')) ?? throw self::incomplete(),
            maritalStatus: MaritalStatus::tryFrom(self::value($case, 'marital_status')) ?? throw self::incomplete(),
            familySize: $case->family_size,
            housingLabel: CaseStudyLetterService::housingLabel($case->housing_type),
            housingCondition: $case->housing_condition,
            rentWithCurrency: $this->rent($case),
            description: $case->case_description,
            task: '',
            previousLetters: $this->previousLetters($case),
            birthDate: self::birthDate($case),
            governorate: self::value($case, 'governorate') ?: null,
        );
    }

    public function pdf(ExternalCase $case): string
    {
        return $this->renderer->render($this->data($case));
    }

    /** `15-2026.pdf`: the number and year only, never the person's name. */
    public static function fileName(ExternalCase $case): string
    {
        return $case->outgoing_number.'-'.$case->outgoing_year.'.pdf';
    }

    private static function incomplete(): ValidationException
    {
        return ValidationException::withMessages(['letter' => __('external_cases.errors.letter_incomplete')]);
    }

    /** The letter date is a calendar day: midnight UTC reads as the same day in the business zone. */
    private static function moment(ExternalCase $case): CarbonImmutable
    {
        return CarbonImmutable::parse($case->letter_date->toDateString(), 'UTC');
    }

    private static function value(ExternalCase $case, string $key): string
    {
        return (string) (((array) $case->person_snapshot)[$key] ?? '');
    }

    private static function birthDate(ExternalCase $case): ?string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', self::value($case, 'birth_date'));

        return $date ? $date->format('d-m-Y') : null;
    }

    private function rent(ExternalCase $case): ?string
    {
        if (! $case->housing_type->requiresRent() || $case->rent_amount === null || $case->rent_currency === null) {
            return null;
        }

        return Money::format($case->rent_amount, $case->rent_currency);
    }

    /** @return list<PreviousLetterRow> */
    private function previousLetters(ExternalCase $case): array
    {
        $limit = (int) $this->config->get('letter.previous_letters_limit');

        return $this->cases->ofPerson($case->external_person_id, $case->id, $limit)
            ->map(fn (ExternalCase $previous): PreviousLetterRow => new PreviousLetterRow(
                name: self::value($previous, 'full_name'),
                nationalId: self::value($previous, 'national_id'),
                amountWithCurrency: Money::format($previous->amount, $previous->currency),
                issuedAt: self::moment($previous),
                statusLabel: $previous->status->label(),
            ))
            ->all();
    }
}
