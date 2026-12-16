<?php

namespace App\Services\Import\CaseStudies;

use App\Enums\HousingType;

/** Converts the cells of one row (keyed by column key) into a CaseImportRow, collecting the errors of each cell. */
class CaseImportRowParser
{
    public function __construct(private readonly CaseImportLookups $lookups) {}

    /**
     * @param  array<string, mixed>  $cells
     * @param  bool  $withSender  the case-study import has a sender column; the governorate's file has none
     */
    public function parse(int $number, array $cells, bool $withSender = false): CaseImportRow
    {
        $issues = [];
        $id = CaseImportConverter::nationalId($cells['national_id'] ?? null);
        CaseImportConverter::isEmpty($cells['national_id'] ?? null) && $issues[] = $this->required($number, 'national_id');

        $person = $this->person($number, $cells, $issues);
        $study = $this->study($number, $cells, $issues);

        $sender = $withSender ? $this->sender($number, $cells, $issues) : null;

        return new CaseImportRow($number, $id, $person, $study, $issues, $sender);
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
            'birth_date' => $this->take($number, 'birth_date', CaseImportConverter::date($cells['birth_date'] ?? null), $issues),
            'marital_status' => $this->take($number, 'marital_status', CaseImportConverter::maritalStatus($cells['marital_status'] ?? null), $issues),
            'address' => $this->take($number, 'address', CaseImportConverter::text($cells['address'] ?? null, 255), $issues),
            'phone_primary' => $this->take($number, 'phone_primary', CaseImportConverter::phone($cells['phone_primary'] ?? null), $issues),
        ];

        return array_filter([...$values, ...$this->place($number, $cells, $issues)], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $cells
     * @param  list<CaseImportIssue>  $issues
     * @return array<string, int|null>
     */
    private function place(int $number, array $cells, array &$issues): array
    {
        $text = fn (string $key): ?string => CaseImportConverter::text($cells[$key] ?? null, 190)->value;
        $found = $this->lookups->resolve($text('governorate'), $text('sector'), $text('region'));

        foreach ($found['errors'] as $key => $message) {
            $issues[] = CaseImportIssue::forColumn($number, $key, $message);
        }

        return ['governorate_id' => $found['governorate_id'], 'sector_id' => $found['sector_id'], 'region_id' => $found['region_id']];
    }

    /**
     * @param  array<string, mixed>  $cells
     * @param  list<CaseImportIssue>  $issues
     * @return array<string, mixed>
     */
    private function study(int $number, array $cells, array &$issues): array
    {
        $housing = $this->requireValue($number, 'housing_type', $this->take($number, 'housing_type', CaseImportConverter::housingType($cells['housing_type'] ?? null), $issues), $issues);

        return [
            'task_title' => $this->take($number, 'task_title', CaseImportConverter::text($cells['task_title'] ?? null, 255), $issues),
            'family_size' => $this->requireValue($number, 'family_size', $this->takeRequired($number, 'family_size', $cells, CaseImportConverter::familySize(...), $issues), $issues),
            'housing_type' => $housing,
            'housing_condition' => $this->take($number, 'housing_condition', CaseImportConverter::text($cells['housing_condition'] ?? null, 255), $issues),
            'case_description' => $this->requireValue($number, 'case_description', $this->take($number, 'case_description', CaseImportConverter::text($cells['case_description'] ?? null, 5000), $issues), $issues),
            ...$this->rent($number, $cells, $housing, $issues),
        ];
    }

    /**
     * @param  array<string, mixed>  $cells
     * @param  list<CaseImportIssue>  $issues
     * @return array{rent_amount: string|null, rent_currency: string|null}
     */
    private function rent(int $number, array $cells, mixed $housing, array &$issues): array
    {
        $rented = $housing === HousingType::Rented->value;
        $amount = $this->takeRequired($number, 'rent_amount', $cells, CaseImportConverter::amount(...), $issues);
        $currency = $this->take($number, 'rent_currency', CaseImportConverter::currency($cells['rent_currency'] ?? null), $issues);

        foreach (['rent_amount' => $amount, 'rent_currency' => $currency] as $key => $value) {
            if ($rented && $value === null && CaseImportConverter::isEmpty($cells[$key] ?? null)) {
                $issues[] = $this->required($number, $key);
            }
            if (! $rented && ($value !== null || ! CaseImportConverter::isEmpty($cells[$key] ?? null))) {
                $issues[] = CaseImportIssue::forColumn($number, $key, (string) __('case_study_import.errors.rent_not_allowed'));
            }
        }

        return ['rent_amount' => $rented ? $amount : null, 'rent_currency' => $rented ? $currency : null];
    }

    /**
     * Applies a converter that does not accept an empty cell: an empty cell gives null without an error.
     *
     * @param  array<string, mixed>  $cells
     * @param  callable(mixed): CellResult  $convert
     * @param  list<CaseImportIssue>  $issues
     */
    private function takeRequired(int $number, string $key, array $cells, callable $convert, array &$issues): mixed
    {
        $cell = $cells[$key] ?? null;

        return CaseImportConverter::isEmpty($cell) ? null : $this->take($number, $key, $convert($cell), $issues);
    }

    /** @param  list<CaseImportIssue>  $issues */
    private function take(int $number, string $key, CellResult $result, array &$issues): mixed
    {
        $result->failed() && $issues[] = CaseImportIssue::forColumn($number, $key, (string) $result->error);

        return $result->value;
    }

    /** @param  list<CaseImportIssue>  $issues */
    private function requireValue(int $number, string $key, mixed $value, array &$issues): mixed
    {
        $value === null && ! $this->hasIssue($issues, $number, $key) && $issues[] = $this->required($number, $key);

        return $value;
    }

    /** @param  list<CaseImportIssue>  $issues */
    private function hasIssue(array $issues, int $number, string $key): bool
    {
        foreach ($issues as $issue) {
            if ($issue->row === $number && $issue->column === CaseImportColumns::HEADERS[$key]) {
                return true;
            }
        }

        return false;
    }

    private function required(int $number, string $key): CaseImportIssue
    {
        return CaseImportIssue::forColumn($number, $key, (string) __('case_study_import.errors.required'));
    }
}
