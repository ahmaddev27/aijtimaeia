<?php

namespace App\Services\CaseStudies;

use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Exceptions\InvalidLetterSnapshot;
use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Services\Pdf\CaseStudyLetterRenderer;
use App\Services\Pdf\LetterData;
use App\Services\Pdf\PreviousLetterRow;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Carbon;

/**
 * Turns a stored study into the letter. The person's name, national id, gender and marital status come from the
 * study's frozen `person_snapshot` (keys full_name, national_id, gender, marital_status), never from the live
 * person row, so a printed letter does not change later (FR-LTR-09). The current amount is never read here.
 */
class CaseStudyLetterService
{
    public function __construct(
        private readonly CaseStudyRepository $studies,
        private readonly CaseStudyLetterRenderer $renderer,
        private readonly Config $config,
    ) {}

    public function data(CaseStudy $study): LetterData
    {
        return new LetterData(
            outgoingNumber: self::outgoingNumber($study),
            issuedAt: self::moment($study),
            recipientName: $study->recipient_name,
            recipientTitle: $study->recipient_title,
            signatoryName: $study->signatory_name,
            personName: self::snapshotValue($study, 'full_name'),
            nationalId: self::snapshotValue($study, 'national_id'),
            gender: self::snapshotGender($study),
            maritalStatus: self::snapshotMaritalStatus($study),
            familySize: $study->family_size,
            housingLabel: self::housingLabel($study->housing_type),
            housingCondition: $study->housing_condition,
            rentWithCurrency: $this->rent($study),
            description: $study->case_description,
            task: (string) $study->task_title,
            previousLetters: $this->previousLetters($study),
            birthDate: self::birthDate($study),
            governorate: self::snapshotValue($study, 'governorate') ?: null,
            sector: self::snapshotValue($study, 'sector') ?: null,
        );
    }

    public function pdf(CaseStudy $study): string
    {
        return $this->renderer->render($this->data($study));
    }

    /** `15-2026.pdf`: the number and year only, never the person's name. */
    public static function fileName(CaseStudy $study): string
    {
        return $study->outgoing_number.'-'.$study->outgoing_year.'.pdf';
    }

    private static function outgoingNumber(CaseStudy $study): string
    {
        return $study->outgoing_number.'/'.$study->outgoing_year;
    }

    /** The letter date is a calendar day: midnight UTC reads as the same day in the business zone. */
    private static function moment(CaseStudy $study): CarbonImmutable
    {
        /** @var Carbon $date */
        $date = $study->getAttribute('letter_date');

        return CarbonImmutable::parse($date->toDateString(), 'UTC');
    }

    /** One value of the person data frozen on the study when it was created. */
    private static function snapshotValue(CaseStudy $study, string $key): string
    {
        /** @var array<string, mixed> $snapshot */
        $snapshot = (array) $study->getAttribute('person_snapshot');

        return (string) ($snapshot[$key] ?? '');
    }

    /** The frozen birth date as dd-mm-yyyy; null when it was not recorded or is not a date. */
    private static function birthDate(CaseStudy $study): ?string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', self::snapshotValue($study, 'birth_date'));

        return $date ? $date->format('d-m-Y') : null;
    }

    /**
     * A missing or unknown frozen value stops the letter: guessing «male» or «single» would print a wrong
     * sentence about a real person. The message carries the study id only.
     */
    private static function snapshotGender(CaseStudy $study): Gender
    {
        return Gender::tryFrom(self::snapshotValue($study, 'gender')) ?? throw InvalidLetterSnapshot::for($study, 'gender');
    }

    private static function snapshotMaritalStatus(CaseStudy $study): MaritalStatus
    {
        return MaritalStatus::tryFrom(self::snapshotValue($study, 'marital_status'))
            ?? throw InvalidLetterSnapshot::for($study, 'marital_status');
    }

    /** The place of residence as it reads inside «يسكن في ...». */
    private static function housingLabel(HousingType $type): string
    {
        return match ($type) {
            HousingType::Owned => 'بيت ملك',
            HousingType::Rented => 'بيت إيجار',
            HousingType::DisplacedTent => 'خيمة نزوح',
            HousingType::DisplacedShelter => 'مركز إيواء نزوح',
            HousingType::HostedByRelatives => 'بيت أقارب استضافة',
            HousingType::Destroyed => 'بيت مدمّر',
        };
    }

    private function rent(CaseStudy $study): ?string
    {
        if (! $study->housing_type->requiresRent() || $study->rent_amount === null || $study->rent_currency === null) {
            return null;
        }

        return self::money((string) $study->rent_amount, $study->rent_currency->value);
    }

    /** @return list<PreviousLetterRow> */
    private function previousLetters(CaseStudy $study): array
    {
        $limit = (int) $this->config->get('letter.previous_letters_limit');

        return $this->studies->previousForPerson($study->person_id, $study->id, $limit)
            ->map(fn (CaseStudy $previous): PreviousLetterRow => new PreviousLetterRow(
                name: self::snapshotValue($previous, 'full_name'),
                nationalId: self::snapshotValue($previous, 'national_id'),
                amountWithCurrency: $previous->amount === null || $previous->currency === null ? '—' : self::money((string) $previous->amount, $previous->currency->value),
                issuedAt: self::moment($previous),
                statusLabel: $previous->status->label(),
            ))
            ->all();
    }

    /** One currency per figure, never summed: «150 ILS». */
    private static function money(string $amount, string $currency): string
    {
        $trimmed = str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount;

        return $trimmed.' '.$currency;
    }
}
