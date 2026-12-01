<?php

namespace Database\Seeders\Performance;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\HousingType;
use Carbon\CarbonImmutable;

/**
 * Turns a running index into a fake case-study row. Statuses and currencies follow the index, so the counts are exact
 * for a given total: half pending, 35% disbursed, 15% rejected, and USD and ILS alternate. Outgoing numbers count up
 * per year exactly like OutgoingNumberService does, and lastNumbers() tells the seeder where each year's sequence ends.
 */
final class CaseStudyRowGenerator
{
    private const FIRST_DAY = '2025-01-01';

    private const SPAN_DAYS = 690;

    /** @var array<int, int> */
    private array $lastNumbers = [];

    public function __construct(
        private readonly PersonSnapshotRow $snapshots,
        private readonly int $personCount,
        private readonly int $createdBy,
    ) {}

    /** The person a study at this index belongs to; the seeder loads these persons once per batch. */
    public function personIdFor(int $index): int
    {
        return $index % $this->personCount + 1;
    }

    /**
     * @param  array<string, mixed>  $person  the persons-table row of personIdFor($index), with PersonSnapshotRow::COLUMNS
     * @return array<string, mixed>
     */
    public function row(int $index, array $person): array
    {
        $personId = $this->personIdFor($index);
        $day = CarbonImmutable::parse(self::FIRST_DAY)->addDays($index * 7 % self::SPAN_DAYS);
        $status = $this->status($index);
        $createdAt = $day->setTime(8, 0);
        $closedAt = $createdAt->addDays(2);

        return [
            'person_id' => $personId,
            'outgoing_number' => $this->nextNumber($day->year),
            'outgoing_year' => $day->year,
            'letter_date' => $day->toDateString(),
            'person_snapshot' => json_encode($this->snapshots->make($person), JSON_UNESCAPED_UNICODE),
            'governorate_id' => $person['governorate_id'] ?? null,
            'task_title' => $this->snapshots->taskTitle($person),
            'family_size' => $index % 9 + 1,
            'housing_type' => HousingType::Owned->value,
            'case_description' => 'وصف تجريبي للحالة',
            'amount' => $status === CaseStudyStatus::Disbursed ? $index % 500 + 50 : null,
            'currency' => $status === CaseStudyStatus::Disbursed ? ($index % 2 === 0 ? Currency::Usd : Currency::Ils)->value : null,
            'status' => $status->value,
            'disbursed_at' => $status === CaseStudyStatus::Disbursed ? $closedAt : null,
            'rejected_at' => $status === CaseStudyStatus::Rejected ? $closedAt : null,
            'rejection_reason' => $status === CaseStudyStatus::Rejected ? 'سبب تجريبي' : null,
            'created_by' => $this->createdBy,
            'updated_by' => $this->createdBy,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ];
    }

    /** @return array<int, int> year => last outgoing number handed out */
    public function lastNumbers(): array
    {
        return $this->lastNumbers;
    }

    private function status(int $index): CaseStudyStatus
    {
        return match (true) {
            $index % 20 < 10 => CaseStudyStatus::Pending,
            $index % 20 < 17 => CaseStudyStatus::Disbursed,
            default => CaseStudyStatus::Rejected,
        };
    }

    private function nextNumber(int $year): int
    {
        return $this->lastNumbers[$year] = ($this->lastNumbers[$year] ?? 0) + 1;
    }
}
