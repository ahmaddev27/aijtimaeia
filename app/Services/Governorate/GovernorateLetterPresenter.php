<?php

namespace App\Services\Governorate;

use App\Enums\LetterStatus;
use App\Models\GovernorateLetter;

/** Shapes a letter for the pages: the list row, and the page with the frozen names. */
final class GovernorateLetterPresenter
{
    /** @return array<string, mixed> */
    public function row(GovernorateLetter $letter): array
    {
        return [
            'id' => $letter->id,
            'number' => $letter->displayNumber(),
            'letter_date' => $letter->letter_date->toDateString(),
            'governorate' => $letter->governorate_name,
            'account_name' => $letter->account_name,
            'requests_count' => $letter->requests_count,
            'created_at' => $letter->created_at?->toIso8601String(),
        ];
    }

    /**
     * The committee's list row: the status is worked out from the letter and the count of its requests still open.
     *
     * @return array<string, mixed>
     */
    public function incomingRow(GovernorateLetter $letter): array
    {
        $status = $this->status($letter);

        return [
            ...$this->row($letter),
            'status' => $status->value,
            'status_label' => $status->label(),
        ];
    }

    /**
     * The letter page: the names exactly as they were sent. `$processed` maps a request id to whether the committee
     * finished it (the committee page only).
     *
     * @param  array<int, bool>|null  $processed
     * @return array<string, mixed>
     */
    public function detail(GovernorateLetter $letter, ?array $processed = null): array
    {
        return [
            ...$this->row($letter),
            'note' => $letter->note,
            'names' => array_map(fn (array $row, int $index): array => [
                'serial' => $index + 1,
                'request_id' => $row['request_id'],
                'name' => $row['name'],
                'national_id' => $row['national_id'],
                'phone' => $row['phone'],
                'region' => $row['region'],
                'summary' => $row['summary'],
                ...($processed === null ? [] : ['processed' => $processed[$row['request_id']] ?? false]),
            ], $letter->snapshot, array_keys($letter->snapshot)),
        ];
    }

    /** New until someone of the committee opens it; then processing while a request is open, finished when none is. */
    public function status(GovernorateLetter $letter): LetterStatus
    {
        return match (true) {
            $letter->opened_at === null => LetterStatus::New,
            (int) ($letter->getAttribute('open_requests_count') ?? 0) > 0 => LetterStatus::Processing,
            default => LetterStatus::Finished,
        };
    }
}
