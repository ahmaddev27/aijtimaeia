<?php

namespace App\Services\Correspondences;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Models\Correspondence;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Services\Lookups\LookupMapCache;
use App\Services\Pdf\CorrespondenceData;
use App\Services\Pdf\CorrespondenceLine;
use App\Services\Pdf\CorrespondenceRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;

/**
 * Turns a stored correspondence into its PDF. Everything comes from the letter's own snapshot columns, its pivot
 * rows and the person data frozen on each study, never from the current settings or amounts, so a reprint is the
 * same letter (#247). The only live value is the governorate name, read from the cached lookup map.
 */
class CorrespondenceDocumentService
{
    public function __construct(
        private readonly CorrespondenceRepository $letters,
        private readonly CorrespondenceRenderer $renderer,
        private readonly LookupMapCache $lookups,
    ) {}

    /** @throws ModelNotFoundException answers 404 */
    public function find(int $id): Correspondence
    {
        return $this->letters->find($id) ?? throw (new ModelNotFoundException)->setModel(Correspondence::class, [$id]);
    }

    public function data(Correspondence $letter): CorrespondenceData
    {
        return new CorrespondenceData(
            kind: $letter->kind,
            outgoingNumber: $letter->outgoing_number.'/'.$letter->outgoing_year,
            issuedAt: self::moment($letter),
            recipientName: $letter->recipient_name,
            recipientTitle: $letter->recipient_title,
            signatories: $this->signatories($letter),
            currency: $letter->currency,
            totalAmount: $letter->total_amount,
            governorateName: $letter->governorate_id === null ? null : ($this->lookups->governorates()[$letter->governorate_id] ?? null),
            reason: $letter->reason,
            lines: $this->lines($letter),
        );
    }

    public function pdf(Correspondence $letter): string
    {
        return $this->renderer->render($this->data($letter));
    }

    /** `correspondence-15-2026.pdf`: the number and year only, never a person's name. */
    public static function fileName(Correspondence $letter): string
    {
        return 'correspondence-'.$letter->outgoing_number.'-'.$letter->outgoing_year.'.pdf';
    }

    /** The letter date is a calendar day: midnight UTC reads as the same day in the business zone. */
    private static function moment(Correspondence $letter): CarbonImmutable
    {
        /** @var Carbon $date */
        $date = $letter->getAttribute('letter_date');

        return CarbonImmutable::parse($date->toDateString(), 'UTC');
    }

    /** @return list<array{name: string, title: string}> the second signature prints only when its name is filled */
    private function signatories(Correspondence $letter): array
    {
        $signatories = [['name' => $letter->signatory_name, 'title' => $letter->signatory_title]];

        if (trim($letter->second_signatory_name) !== '') {
            $signatories[] = ['name' => $letter->second_signatory_name, 'title' => $letter->second_signatory_title];
        }

        return $signatories;
    }

    /** @return list<CorrespondenceLine> */
    private function lines(Correspondence $letter): array
    {
        return array_map(fn (array $row): CorrespondenceLine => new CorrespondenceLine(
            name: (string) ($row['person_snapshot']['full_name'] ?? ''),
            nationalId: (string) ($row['person_snapshot']['national_id'] ?? ''),
            phone: (string) ($row['person_snapshot']['phone_primary'] ?? ''),
            gender: Gender::tryFrom((string) ($row['person_snapshot']['gender'] ?? '')),
            task: (string) ($row['person_snapshot']['task_title'] ?? ''),
            amount: $row['amount'],
            currency: Currency::from($row['currency']),
        ), $this->letters->lines((int) $letter->getKey()));
    }
}
