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
use App\Services\Persons\PersonRoleTitleService;
use App\Services\Word\CorrespondenceWordRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Turns a stored correspondence into its PDF or its Word file. Everything comes from the letter's own columns and its pivot rows, never
 * from the current settings, the person or the study, so a reprint is the same letter (#247) until an edit of one of its
 * studies refreshes it (LetterRefreshService). Two values are the study's own: the governorate of each line of a letter
 * that mixes governorates (decision of 2026-12-22), and the sender, that both kinds of letter name (2026-12-28). One is
 * the registry's: the role of a line of a group letter that was stored without any.
 */
class CorrespondenceDocumentService
{
    public function __construct(
        private readonly CorrespondenceRepository $letters,
        private readonly CorrespondenceRenderer $renderer,
        private readonly CorrespondenceWordRenderer $word,
        private readonly LookupMapCache $lookups,
        private readonly PersonRoleTitleService $roles,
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

        [$governorates, $senders] = $this->origin($letter, $rows);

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
            reason: LetterReason::stored($letter->reason),
            lines: $this->lines($letter, $rows),
            showGovernorate: self::mixesGovernorates($letter, $rows),
            originGovernorates: $governorates,
            originSenders: $senders,
        );
    }

    public function pdf(Correspondence $letter): string
    {
        return $this->renderer->render($this->data($letter));
    }

    public function word(Correspondence $letter): string
    {
        return $this->word->render($this->data($letter));
    }

    /** `correspondence-15-2026.pdf`: the number and year only, never a person's name. */
    public static function fileName(Correspondence $letter, string $extension = 'pdf'): string
    {
        return 'correspondence-'.$letter->outgoing_number.'-'.$letter->outgoing_year.'.'.$extension;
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
     * Who sent the studies of a group letter, each once and in the order of the lines: the governorates apart from the
     * committees and the others. A study without a sender counts for its own governorate.
     *
     * @param  list<array{governorate_id: int|null, sender_name: string|null}>  $rows
     * @return array{0: list<string>, 1: list<string>}
     */
    private function origin(Correspondence $letter, array $rows): array
    {
        if ($letter->kind !== CorrespondenceKind::Group) {
            return [[], []];
        }

        $names = array_map(self::withoutNoun(...), $this->lookups->governorates());
        $governorates = [];
        $senders = [];

        foreach ($rows as $row) {
            $sender = trim((string) $row['sender_name']);
            $governorate = $sender === '' ? ($names[(int) $row['governorate_id']] ?? '') : self::withoutNoun($sender);

            if (in_array($governorate, $names, true)) {
                $governorates[] = $governorate;
            } elseif ($sender !== '') {
                $senders[] = $sender;
            }
        }

        if ($governorates === [] && $senders === [] && filled($letter->governorate_name)) {
            $governorates[] = self::withoutNoun((string) $letter->governorate_name);
        }

        return [array_values(array_unique($governorates)), array_values(array_unique($senders))];
    }

    /**
     * The party an individual letter names between brackets; like in a group letter, a study without a sender counts for
     * its own governorate.
     *
     * @param  array{governorate_id: int|null, sender_name: string|null}  $row
     */
    private function sender(Correspondence $letter, array $row): string
    {
        $sender = trim((string) $row['sender_name']);

        if ($sender !== '' || $letter->kind !== CorrespondenceKind::Individual) {
            return $sender;
        }

        $governorate = $this->lookups->governorates()[(int) $row['governorate_id']] ?? '';

        return $governorate === '' ? '' : 'محافظة '.self::withoutNoun($governorate);
    }

    /** A name may be written «محافظة س»; the letter says the noun once for all of them. */
    private static function withoutNoun(string $sender): string
    {
        return trim((string) preg_replace('/^محافظة\s+/u', '', $sender));
    }

    /**
     * The registry's role of the people whose line and study have none, in one batch. A role emptied by hand stays empty.
     *
     * @param  list<array{task: string|null, person_id: int|null, study_task: string|null}>  $rows
     * @return array<int, string|null>
     */
    private function registryRoles(Correspondence $letter, array $rows): array
    {
        if ($letter->kind !== CorrespondenceKind::Group) {
            return [];
        }

        $missing = array_filter($rows, fn (array $row): bool => $row['task'] === null && blank($row['study_task']));

        return $this->roles->titlesOf(array_values(array_unique(array_filter(array_column($missing, 'person_id')))));
    }

    /**
     * @param  list<array{full_name: string, national_id: string, phone: string, gender: string|null, task: string|null, amount: string, currency: string, governorate_id: int|null, sender_name: string|null, person_id: int|null, study_task: string|null}>  $rows
     * @return list<CorrespondenceLine>
     */
    private function lines(Correspondence $letter, array $rows): array
    {
        $names = self::mixesGovernorates($letter, $rows) ? $this->lookups->governorates() : [];
        $roles = $this->registryRoles($letter, $rows);

        return array_map(fn (array $row): CorrespondenceLine => new CorrespondenceLine(
            name: $row['full_name'],
            nationalId: $row['national_id'],
            phone: $row['phone'],
            gender: Gender::tryFrom((string) $row['gender']),
            task: $row['task'] ?? (filled($row['study_task']) ? $row['study_task'] : ($roles[(int) $row['person_id']] ?? '')),
            amount: $row['amount'],
            currency: Currency::from($row['currency']),
            governorate: $row['governorate_id'] === null ? null : ($names[$row['governorate_id']] ?? null),
            sender: $this->sender($letter, $row),
        ), $rows);
    }
}
