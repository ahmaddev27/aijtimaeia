<?php

namespace App\Services\Import\CaseStudies;

/**
 * Converts the cells of one row of the case-study template (keyed by column key) into a CaseImportRow, collecting the
 * errors of each cell. The type of the file decides what the money columns mean: a file of disbursed studies needs the
 * amount and its currency and may name the budget line, a file of pending ones must leave all three empty.
 */
class CaseImportTemplateRowParser
{
    use ParsesCells;

    private const MONEY_KEYS = ['amount', 'currency', 'disbursement_source'];

    public function __construct(private readonly CaseImportLookups $lookups) {}

    /** @param  array<string, mixed>  $cells */
    public function parse(int $number, array $cells, CaseImportMode $mode): CaseImportRow
    {
        $issues = [];
        $id = CaseImportConverter::nationalId($cells['national_id'] ?? null);
        CaseImportConverter::isEmpty($cells['national_id'] ?? null) && $issues[] = $this->required($number, 'national_id');

        $person = $this->person($number, $cells, $issues);
        $study = $this->money($number, $cells, $mode, $issues);
        $sender = $this->sender($number, $cells, $issues);

        return new CaseImportRow($number, $id, $person, $study, $issues, $sender, $sender === null ? null : $this->lookups->senderKind($sender));
    }

    /**
     * @param  array<string, mixed>  $cells
     * @param  list<CaseImportIssue>  $issues
     * @return array{sender_type: string, sender_committee_id: int|null, sender_name: string}|null
     */
    private function sender(int $number, array $cells, array &$issues): ?array
    {
        $text = $this->requireValue($number, 'sender', $this->take($number, 'sender', CaseImportConverter::sender($cells['sender'] ?? null), $issues), $issues);
        $sender = $text === null ? null : $this->lookups->sender($text);
        $text !== null && $sender === null && $issues[] = CaseImportIssue::forColumn($number, 'sender', (string) __('case_study_import.errors.sender_ambiguous'));

        return $sender;
    }

    /**
     * @param  array<string, mixed>  $cells
     * @param  list<CaseImportIssue>  $issues
     * @return array<string, mixed>
     */
    private function person(int $number, array $cells, array &$issues): array
    {
        $values = [
            'full_name' => $this->take($number, 'full_name', CaseImportConverter::text($cells['full_name'] ?? null, 190), $issues),
            'gender' => $this->take($number, 'gender', CaseImportConverter::gender($cells['gender'] ?? null), $issues),
            'marital_status' => $this->take($number, 'marital_status', CaseImportConverter::maritalStatus($cells['marital_status'] ?? null), $issues),
            'phone_primary' => $this->take($number, 'phone_primary', CaseImportConverter::phone($cells['phone_primary'] ?? null), $issues),
            'governorate_id' => $this->governorate($number, $cells, $issues),
        ];

        return array_filter($values, fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $cells
     * @param  list<CaseImportIssue>  $issues
     */
    private function governorate(int $number, array $cells, array &$issues): ?int
    {
        $text = CaseImportConverter::text($cells['governorate'] ?? null, 190);
        $text->failed() && $issues[] = CaseImportIssue::forColumn($number, 'governorate', (string) $text->error);
        $found = $this->lookups->resolve($text->value, null, null);

        foreach ($found['errors'] as $key => $message) {
            $issues[] = CaseImportIssue::forColumn($number, $key, $message);
        }

        return $this->requireValue($number, 'governorate', $found['governorate_id'], $issues);
    }

    /**
     * @param  array<string, mixed>  $cells
     * @param  list<CaseImportIssue>  $issues
     * @return array{amount: string|null, currency: string|null, budget_fund_id: int|null, budget_governorate_id: int|null}
     */
    private function money(int $number, array $cells, CaseImportMode $mode, array &$issues): array
    {
        if (! $mode->disbursed()) {
            $this->refuseMoney($number, $cells, $issues);

            return ['amount' => null, 'currency' => null, 'budget_fund_id' => null, 'budget_governorate_id' => null];
        }

        $amount = $this->takeRequired($number, 'amount', $cells, CaseImportConverter::amount(...), $issues);
        $currency = $this->take($number, 'currency', CaseImportConverter::currency($cells['currency'] ?? null), $issues);

        return [
            'amount' => $this->requireValue($number, 'amount', $amount, $issues),
            'currency' => $this->requireValue($number, 'currency', $currency, $issues),
            ...$this->budgetLine($number, $cells, $issues),
        ];
    }

    /**
     * A pending study has no amount yet: the committee records it at the disbursement, so a value here is a mistake.
     *
     * @param  array<string, mixed>  $cells
     * @param  list<CaseImportIssue>  $issues
     */
    private function refuseMoney(int $number, array $cells, array &$issues): void
    {
        foreach (self::MONEY_KEYS as $key) {
            CaseImportConverter::isEmpty($cells[$key] ?? null)
                || $issues[] = CaseImportIssue::forColumn($number, $key, (string) __('case_study_import.errors.pending_no_money'));
        }
    }

    /**
     * An empty cell charges the study's own governorate (both ids null); a name is a fund or another governorate.
     *
     * @param  array<string, mixed>  $cells
     * @param  list<CaseImportIssue>  $issues
     * @return array{budget_fund_id: int|null, budget_governorate_id: int|null}
     */
    private function budgetLine(int $number, array $cells, array &$issues): array
    {
        $none = ['budget_fund_id' => null, 'budget_governorate_id' => null];
        $text = $this->take($number, 'disbursement_source', CaseImportConverter::text($cells['disbursement_source'] ?? null, 190), $issues);
        $line = $text === null ? $none : $this->lookups->budgetSource($text);
        $line === null && $issues[] = CaseImportIssue::forColumn($number, 'disbursement_source', (string) __('case_study_import.errors.unknown_budget_source'));

        return $line ?? $none;
    }
}
