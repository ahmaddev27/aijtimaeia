<?php

namespace App\Services\SavedLists;

use App\Enums\SavedListWaitReason;
use App\Services\SheetCheck\SheetFile;
use App\Services\SheetCheck\SheetRow;

/** What saving one worksheet would do, worked out without writing anything. */
final readonly class SavedListPlan
{
    /**
     * The longest text each column of `saved_list_rows` keeps, by column name. The planner cuts to these lengths and
     * summary() counts the rows that lose something by it, so both read them here.
     */
    public const LENGTHS = [
        'name' => 190,
        'search_name' => 255,
        'national_id_text' => 40,
        'phone_text' => 60,
        'event_date_text' => 40,
        'task_text' => 150,
        'governorate_text' => 100,
        'phone_secondary_text' => 60,
        'sector_text' => 100,
        'region_text' => 100,
        'gender_text' => 20,
    ];

    /**
     * @param  list<SavedListVerdict>  $verdicts  one per row of the file, in its order; empty when columns are needed
     * @param  string  $token  tokenFor() of the other arguments
     */
    public function __construct(
        public string $fileHash,
        public SheetFile $file,
        public array $verdicts,
        public string $token,
    ) {}

    /**
     * The fingerprint of an answer: the save works the plan out again and refuses it when this differs from what the
     * user saw. It is the sha256 of the JSON list [file hash, sheet, chosen columns, ignored count,
     * [[row, outcome, person id, reason, differing fields], ...]].
     *
     * @param  list<SavedListVerdict>  $verdicts
     */
    public static function tokenFor(string $fileHash, SheetFile $file, array $verdicts): string
    {
        $answers = array_map(
            fn (SavedListVerdict $verdict): array => [
                $verdict->row->row, $verdict->outcome, $verdict->personId, $verdict->reason?->value, $verdict->diff,
            ],
            $verdicts,
        );

        return hash('sha256', json_encode(
            [$fileHash, $file->sheet, $file->columns->chosen(), $file->ignoredCount, $answers],
            JSON_THROW_ON_ERROR,
        ));
    }

    /** The status a row of this answer will have once saved. */
    public static function status(SavedListVerdict $verdict): string
    {
        return match (true) {
            $verdict->outcome === SavedListVerdict::LINK => $verdict->diff === [] ? 'ok' : 'differs',
            $verdict->reason === SavedListWaitReason::NotInStructure => 'missing',
            default => 'choose',
        };
    }

    /**
     * Counts only. rows = ok + differs + missing + choose.
     *
     * @return array{rows: int, ok: int, differs: int, missing: int, choose: int, ignored: int, unread_dates: int, cut: int}
     */
    public function summary(): array
    {
        $statuses = array_count_values(array_map(self::status(...), $this->verdicts));

        return [
            'rows' => count($this->verdicts),
            'ok' => $statuses['ok'] ?? 0,
            'differs' => $statuses['differs'] ?? 0,
            'missing' => $statuses['missing'] ?? 0,
            'choose' => $statuses['choose'] ?? 0,
            'ignored' => $this->file->ignoredCount,
            'unread_dates' => $this->countRows(fn (SheetRow $row): bool => $row->dateText !== null && $row->date === null),
            'cut' => $this->countRows($this->loses(...)),
        ];
    }

    /** @param  callable(SheetRow): bool  $matches */
    private function countRows(callable $matches): int
    {
        return count(array_filter($this->verdicts, fn (SavedListVerdict $verdict): bool => $matches($verdict->row)));
    }

    private function loses(SheetRow $row): bool
    {
        $texts = [
            'name' => $row->name,
            'search_name' => $row->key,
            'national_id_text' => $row->idText,
            'phone_text' => $row->phoneText,
            'event_date_text' => $row->dateText,
            'task_text' => $row->taskText,
            'governorate_text' => $row->governorateText,
            'phone_secondary_text' => $row->phoneSecondaryText,
            'sector_text' => $row->sectorText,
            'region_text' => $row->regionText,
            'gender_text' => $row->genderText,
        ];

        foreach ($texts as $column => $text) {
            if (mb_strlen((string) $text) > self::LENGTHS[$column]) {
                return true;
            }
        }

        return false;
    }
}
