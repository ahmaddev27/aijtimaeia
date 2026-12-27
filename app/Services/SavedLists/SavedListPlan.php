<?php

namespace App\Services\SavedLists;

use App\Enums\SavedListKind;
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
    ];

    /**
     * @param  list<SavedListVerdict>  $verdicts  one per row of the file, in its order; empty when columns are needed
     * @param  string  $token  tokenFor() of the other arguments and the kind of the list
     */
    public function __construct(
        public string $fileHash,
        public SheetFile $file,
        public array $verdicts,
        public string $token,
    ) {}

    /**
     * The fingerprint of an answer: the save works the plan out again and refuses it when this differs from what the
     * user saw. It is the sha256 of the JSON list [file hash, sheet, kind, chosen columns, ignored count,
     * [[row, outcome, person id, same as row], ...]].
     *
     * @param  list<SavedListVerdict>  $verdicts
     */
    public static function tokenFor(string $fileHash, SheetFile $file, SavedListKind $kind, array $verdicts): string
    {
        $answers = array_map(
            fn (SavedListVerdict $verdict): array => [$verdict->row->row, $verdict->outcome, $verdict->personId, $verdict->sameAsRow],
            $verdicts,
        );

        return hash('sha256', json_encode(
            [$fileHash, $file->sheet, $kind->value, $file->columns->chosen(), $file->ignoredCount, $answers],
            JSON_THROW_ON_ERROR,
        ));
    }

    /**
     * Counts only. rows = linked + added + waiting; a repeated row that follows an added one counts as linked.
     *
     * @return array{rows: int, linked: int, added: int, waiting: int, ignored: int, unread_dates: int, cut: int}
     */
    public function summary(): array
    {
        $outcomes = array_count_values(array_map(fn (SavedListVerdict $verdict): string => $verdict->outcome, $this->verdicts));

        return [
            'rows' => count($this->verdicts),
            'linked' => ($outcomes[SavedListVerdict::LINK] ?? 0) + ($outcomes[SavedListVerdict::SAME] ?? 0),
            'added' => $outcomes[SavedListVerdict::ADD] ?? 0,
            'waiting' => $outcomes[SavedListVerdict::WAIT] ?? 0,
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
        ];

        foreach ($texts as $column => $text) {
            if (mb_strlen((string) $text) > self::LENGTHS[$column]) {
                return true;
            }
        }

        return false;
    }
}
