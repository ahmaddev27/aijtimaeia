<?php

namespace App\Services\Import;

use App\Enums\DataReviewType;
use App\Enums\IdStatus;
use App\Enums\RoleSource;

/**
 * The numbers of one run: counters, per sheet figures, review and lookup tallies. Never a name, id or phone.
 */
final class ImportReport
{
    /** Counters mirrored into import_runs (docs/DATA_MODEL.md 6.12). */
    public const COUNTERS = [
        'rows_read', 'rows_skipped_unchanged', 'rows_rejected', 'persons_created', 'persons_merged',
        'duplicate_id_groups', 'invalid_ids', 'missing_ids', 'phones_discarded', 'lookups_created', 'reviews_created',
    ];

    /** Extra figures that are reported but not stored in import_runs columns. */
    public const ALIASES_FROM_FILE = 'aliases_applied_from_file';

    public const UNRESOLVED_ON_KNOWN_FIELD = 'lookup_unresolved_on_known_field';

    /** @var array<string, int> */
    private array $counters;

    /** @var array<string, int> */
    private array $notes = [self::ALIASES_FROM_FILE => 0, self::UNRESOLVED_ON_KNOWN_FIELD => 0];

    /** @var array<string, array{source: string, sheet: string, rows: int, created: int, merged: int, rejected: int, unchanged: int, duplicate_not_merged: int}> */
    private array $sheets = [];

    /** @var array<string, int> */
    private array $reviews = [];

    /** @var array<string, int> */
    private array $lookups = [];

    /** @var array<string, int> */
    private array $idStatuses = [];

    /** @var array<string, list<string>> */
    private array $committees = [];

    private int $rowWarnings = 0;

    private int $duplicateNotMerged = 0;

    public function __construct(public readonly bool $dryRun = false, private readonly ?DiscoveryReport $discovery = null)
    {
        $this->counters = array_fill_keys(self::COUNTERS, 0);
    }

    public function count(string $counter, int $by = 1): void
    {
        $this->counters[$counter] += $by;
    }

    public function note(string $name, int $by = 1): void
    {
        $this->notes[$name] += $by;
    }

    public function noted(string $name): int
    {
        return $this->notes[$name];
    }

    public function counter(string $counter): int
    {
        return $this->counters[$counter];
    }

    /** @return array<string, int> */
    public function counters(): array
    {
        return $this->counters;
    }

    public function row(MappedRow $row, string $outcome): void
    {
        $key = $row->source->value.'|'.$row->sheet;
        $sheet = $this->sheets[$key] ??= [
            'source' => $row->source->value, 'sheet' => $row->sheet, 'rows' => 0, 'created' => 0,
            'merged' => 0, 'rejected' => 0, 'unchanged' => 0, 'duplicate_not_merged' => 0,
        ];
        $sheet['rows']++;
        $sheet[$outcome === SourceRecordDraft::DUPLICATE_NOT_MERGED ? 'duplicate_not_merged' : $outcome]++;
        $this->sheets[$key] = $sheet;
        $this->rowWarnings += count($row->warnings);
        $outcome === SourceRecordDraft::DUPLICATE_NOT_MERGED && $this->duplicateNotMerged++;
    }

    public function review(DataReviewType $type): void
    {
        $this->reviews[$type->value] = ($this->reviews[$type->value] ?? 0) + 1;
        $this->count('reviews_created');
    }

    public function lookupCreated(string $type): void
    {
        $this->lookups[$type] = ($this->lookups[$type] ?? 0) + 1;
        $this->count('lookups_created');
    }

    public function idStatus(IdStatus $status): void
    {
        $this->idStatuses[$status->value] = ($this->idStatuses[$status->value] ?? 0) + 1;
    }

    public function committee(string $sheet, string $name): void
    {
        $known = $this->committees[$sheet] ?? [];
        in_array($name, $known, true) || count($known) >= 5 || $this->committees[$sheet][] = $name;
    }

    public function reviewCount(DataReviewType $type): int
    {
        return $this->reviews[$type->value] ?? 0;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'dry_run' => $this->dryRun,
            'counters' => $this->counters,
            'notes' => $this->notes,
            'duplicate_not_merged' => $this->duplicateNotMerged,
            'created_by_source' => $this->createdBySource(),
            'id_statuses' => $this->idStatuses,
            'reviews_by_type' => $this->reviews,
            'lookups_created_by_type' => $this->lookups,
            'sheets' => array_values($this->sheets),
            'sheets_with_discovery_warnings' => $this->sheetsWithWarnings(),
            'row_warnings' => $this->rowWarnings,
            'leadership_sheet_committees' => $this->committees,
        ];
    }

    /** @return array<string, int> */
    private function createdBySource(): array
    {
        $created = array_fill_keys(array_map(fn (RoleSource $s): string => $s->value, [RoleSource::Main, RoleSource::Allowance, RoleSource::Leadership]), 0);

        foreach ($this->sheets as $sheet) {
            $created[$sheet['source']] += $sheet['created'];
        }

        return $created;
    }

    /** @return list<string> sheet names only */
    private function sheetsWithWarnings(): array
    {
        $names = [];

        foreach ($this->discovery?->warnings() ?? [] as $warning) {
            preg_match('/sheet=(.*?)(?: col=\d+)?$/u', $warning, $match) === 1 && $names[$match[1]] = true;
        }

        return array_keys($names);
    }

    /** @return list<string> the printed report: figures and sheet names only */
    public function lines(): array
    {
        $lines = [$this->dryRun ? 'تقرير التشغيل التجريبي (لم يُكتب شيء)' : 'تقرير الاستيراد', 'الملف/الشيت | الصفوف | أنشئ | مدموج | مرفوض | بلا تغيير'];

        foreach ($this->sheets as $sheet) {
            $lines[] = sprintf('%s/%s | %d | %d | %d | %d | %d', $sheet['source'], $sheet['sheet'], $sheet['rows'], $sheet['created'], $sheet['merged'], $sheet['rejected'], $sheet['unchanged']);
        }

        return [...$lines, ...$this->summaryLines()];
    }

    /** @return list<string> */
    private function summaryLines(): array
    {
        $lines = [sprintf('الأشخاص (أُنشئ) | %d', $this->counters['persons_created'])];

        foreach ($this->createdBySource() as $source => $count) {
            $lines[] = "  أُنشئ من {$source} | {$count}";
        }

        foreach (DataReviewType::cases() as $type) {
            $lines[] = sprintf('مراجعات %s | %d', $type->value, $this->reviewCount($type));
        }

        foreach ([
            'مدموج' => 'persons_merged', 'مرفوض' => 'rows_rejected', 'بلا تغيير' => 'rows_skipped_unchanged',
            'مجموعات هوية مكررة' => 'duplicate_id_groups', 'هويات غير صالحة' => 'invalid_ids', 'هويات مفقودة' => 'missing_ids',
            'جوالات مهمَلة' => 'phones_discarded', 'قيم مرجعية منشأة' => 'lookups_created',
        ] as $label => $counter) {
            $lines[] = "{$label} | {$this->counters[$counter]}";
        }

        $lines[] = 'أسماء بديلة طُبّقت من الملف المحلي | '.$this->notes[self::ALIASES_FROM_FILE];
        $lines[] = 'مراجعات قيم مرجعية على حقل يملكه الشخص | '.$this->notes[self::UNRESOLVED_ON_KNOWN_FIELD];
        $lines[] = 'شيتات بتحذيرات اكتشاف | '.count($this->sheetsWithWarnings());

        foreach ($this->committees as $sheet => $names) {
            $lines[] = "لجنة الشيت {$sheet} | ".implode('، ', $names);
        }

        return $lines;
    }
}
