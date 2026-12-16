<?php

namespace App\Services\Governorate;

use App\Enums\Currency;
use App\Enums\LetterStatus;
use App\Models\GovernorateLetter;

/** Shapes a letter for the pages: the list row, and the page with the frozen names. */
final class GovernorateLetterPresenter
{
    public function __construct(private readonly ProposedTotals $totals) {}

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
     * The letter page: the names exactly as they were sent, each with the amount proposed for it (null on a letter sent
     * before proposals existed) and the totals per currency. `$processed` maps a request id to whether the committee
     * finished it, and `$links` a request id to its study, both the committee page only. `$results` maps a request id to
     * the committee's answer, the governorate page only.
     *
     * @param  array<int, bool>|null  $processed
     * @param  array<int, int>  $links
     * @param  array<int, array{status: string, label: string}|null>|null  $results
     * @return array<string, mixed>
     */
    public function detail(GovernorateLetter $letter, ?array $processed = null, array $links = [], ?array $results = null): array
    {
        return [
            ...$this->row($letter),
            'note' => $letter->note,
            'proposed_totals' => $this->totals->labels($letter->snapshot),
            'names' => array_map(fn (array $row, int $index): array => [
                'serial' => $index + 1,
                'request_id' => $row['request_id'],
                'name' => $row['name'],
                'national_id' => $row['national_id'],
                'phone' => $row['phone'],
                'region' => $row['region'],
                'summary' => $row['summary'],
                'proposed' => $this->proposed($row),
                ...($processed === null ? [] : ['processed' => $processed[$row['request_id']] ?? false]),
                ...($links === [] ? [] : ['study_id' => $links[$row['request_id']] ?? null]),
                ...($results === null ? [] : ['result' => $results[$row['request_id']] ?? null]),
            ], $letter->snapshot, array_keys($letter->snapshot)),
        ];
    }

    /**
     * @param  array<string, mixed>  $row  a frozen snapshot row
     * @return array{amount: string, currency_label: string}|null
     */
    private function proposed(array $row): ?array
    {
        $currency = Currency::tryFrom((string) ($row['proposed_currency'] ?? ''));

        return $currency === null || ! isset($row['proposed_amount'])
            ? null
            : ['amount' => (string) $row['proposed_amount'], 'currency_label' => $currency->label()];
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
