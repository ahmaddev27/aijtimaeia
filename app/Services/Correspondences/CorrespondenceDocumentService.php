<?php

namespace App\Services\Correspondences;

use App\Enums\CorrespondenceKind;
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
use Illuminate\Support\Facades\DB;

/**
 * Turns a stored correspondence into its PDF. Everything comes from the letter's own columns and its pivot rows, never
 * from the current settings, the person or the study, so a reprint is the same letter (#247) until an edit of one of its
 * studies refreshes it (LetterRefreshService). The one exception is the governorate of each line of a letter that mixes
 * governorates (decision of 2026-12-22), which is the study's own and does not change once it is disbursed.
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
        $id = (int) $letter->getKey();

        // One snapshot of both tables: an edit of a study writes its row and the total, and a PDF must not mix old and new.
        [$letter, $rows] = DB::transaction(fn (): array => [$this->find($id), $this->letters->lines($id)]);

        return new CorrespondenceData(
            kind: $letter->kind,
            outgoingNumber: $letter->outgoing_number.'/'.$letter->outgoing_year,
            issuedAt: self::moment($letter),
            recipientName: $letter->recipient_name,
            recipientTitle: $letter->recipient_title,
            signatoryName: $letter->signatory_name,
            signatoryTitle: $letter->signatory_title,
            currency: $letter->currency,
            totalAmount: $letter->total_amount,
            governorateName: $letter->governorate_name,
            reason: $letter->reason,
            lines: $this->lines($letter, $rows),
            showGovernorate: self::mixesGovernorates($letter, $rows),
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

    /**
     * A group letter lists its governorate per line only when its studies come from at least two different ones: no
     * governorate, or one governorate beside studies with none, is not a mix.
     *
     * @param  list<array{governorate_id: int|null}>  $rows
     */
    private static function mixesGovernorates(Correspondence $letter, array $rows): bool
    {
        $known = array_unique(array_filter(array_column($rows, 'governorate_id'), fn (?int $id): bool => $id !== null));

        return $letter->kind === CorrespondenceKind::Group && count($known) >= 2;
    }

    /**
     * @param  list<array{full_name: string, national_id: string, phone: string, gender: string|null, task: string, amount: string, currency: string, governorate_id: int|null}>  $rows
     * @return list<CorrespondenceLine>
     */
    private function lines(Correspondence $letter, array $rows): array
    {
        $names = self::mixesGovernorates($letter, $rows) ? $this->lookups->governorates() : [];

        return array_map(fn (array $row): CorrespondenceLine => new CorrespondenceLine(
            name: $row['full_name'],
            nationalId: $row['national_id'],
            phone: $row['phone'],
            gender: Gender::tryFrom((string) $row['gender']),
            task: $row['task'],
            amount: $row['amount'],
            currency: Currency::from($row['currency']),
            governorate: $row['governorate_id'] === null ? null : ($names[$row['governorate_id']] ?? null),
        ), $rows);
    }
}
