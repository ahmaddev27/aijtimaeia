<?php

namespace App\Services\Councils;

/** The numbers of one run and the serials of the rows that were not written. Never a name, an id or a phone. */
final class CouncilsReport
{
    public const COUNTERS = [
        'rows' => 'عدد الصفوف',
        'valid_ids' => 'صفوف بهوية سليمة',
        'invalid_ids' => 'صفوف بهوية غير صالحة',
        'missing_ids' => 'صفوف بلا هوية',
        'duplicate_ids' => 'صفوف بهوية مكررة في الملف',
        'deleted_people' => 'صفوف لأفراد محذوفين من الهيكل (لا تُكتب)',
        'existing' => 'أفراد موجودون في الهيكل',
        'resolved_by_name' => 'منهم وُجدوا بالاسم لا بالهوية',
        'resolved_by_name_governorate' => 'منهم وُجدوا بالاسم والمحافظة',
        'resolved_by_family_name' => 'منهم وُجدوا بالاسم الأول والعائلة مع الجوال أو الهوية',
        'new' => 'أفراد جدد',
        'new_without_name' => 'جدد بلا اسم (لا يُضافون)',
        'people_created' => 'أفراد يُضافون',
        'created_without_id' => 'منهم بلا هوية صالحة',
        'governorate_by_column' => 'محافظة الجديد من عمود المحافظة',
        'governorate_by_block' => 'محافظة الجديد من كتلة الصفوف',
        'governorate_unresolved' => 'جدد بلا محافظة (بند مراجعة)',
        'governorate_conflicts' => 'موجودون محافظتهم تخالف الكتلة (بند مراجعة)',
        'names_cap_full' => 'أسماء لم تُضف لأن حد الأسماء البديلة ممتلئ',
        'same_person_rows' => 'صفوف تشير إلى شخص سبقها في الملف (بند مراجعة)',
        'names_added' => 'أسماء تُضاف كاسم بديل',
        'phones_changed' => 'جوالات تتغيّر',
        'phones_lost_secondary' => 'منها جوالات ثانوية قديمة تُستبدل',
        'phones_discarded' => 'جوالات الملف غير الصالحة (تُهمل)',
        'addresses_filled' => 'عناوين تُعبّأ',
        'roles_added' => 'أدوار تُضاف',
        'reviews_opened' => 'بنود مراجعة تُفتح',
        'reviews_name_conflict' => 'منها اختلاف اسم',
        'reviews_invalid_id' => 'منها هوية غير صالحة',
        'reviews_missing_id' => 'منها هوية مفقودة',
        'reviews_duplicate_id' => 'منها هوية مكررة باسم مختلف',
        'reviews_governorate_conflict' => 'منها اختلاف محافظة',
        'reviews_lookup_unresolved' => 'منها قيمة غير معروفة',
        'records_written' => 'صفوف مصدر تُسجَّل',
    ];

    /** Counters whose rows are listed by serial, because the owner has to fix or look at them. */
    public const PROBLEMS = ['invalid_ids', 'missing_ids', 'duplicate_ids', 'deleted_people', 'new_without_name', 'created_without_id', 'governorate_unresolved', 'governorate_conflicts', 'same_person_rows'];

    /** @var array<string, int> */
    private array $counters;

    /** @var array<string, list<string>> */
    private array $problems = [];

    private bool $nothingToWrite = false;

    /** @var list<string> */
    private array $warnings = [];

    public function __construct(public readonly bool $dryRun)
    {
        $this->counters = array_fill_keys(array_keys(self::COUNTERS), 0);
    }

    public function count(string $counter, int $by = 1): void
    {
        $this->counters[$counter] += $by;
    }

    /** A real run that found everything already in place wrote nothing, not even a run row. */
    public function nothingToWrite(): void
    {
        $this->nothingToWrite = true;
    }

    public function counter(string $counter): int
    {
        return $this->counters[$counter];
    }

    /** Counts the row under its reason and remembers its label. */
    public function reject(string $reason, CouncilRow $row): void
    {
        $this->count($reason);
        $this->problems[$reason][] = $row->label();
    }

    /** Lists a row under a counter that is already counted by the plan, without rejecting the row. */
    public function flag(string $counter, CouncilRow $row): void
    {
        $this->count($counter);
        $this->problems[$counter][] = $row->label();
    }

    /** A note on the file itself (never a cell value). */
    public function warn(string $warning): void
    {
        $this->warnings[] = $warning;
    }

    /** Sets a counter to what was really written when the plan could not know it. */
    public function set(string $counter, int $value): void
    {
        $this->counters[$counter] = $value;
    }

    /** @return array<string, list<string>> */
    public function problems(): array
    {
        return $this->problems;
    }

    /** @return array{dry_run: bool, counters: array<string, int>, problem_rows: array<string, list<string>>, warnings: list<string>} */
    public function toArray(): array
    {
        return ['dry_run' => $this->dryRun, 'counters' => $this->counters, 'problem_rows' => $this->problems, 'warnings' => $this->warnings];
    }

    /** @return list<string> */
    public function lines(): array
    {
        $lines = [match (true) {
            $this->dryRun => 'تشغيل تجريبي: لم يُكتب شيء.',
            $this->nothingToWrite => 'لا جديد: كل شيء موجود، لم يُكتب شيء.',
            default => 'تم الدمج.',
        }];

        foreach ($this->warnings as $warning) {
            $lines[] = 'تنبيه: '.$warning;
        }

        foreach (self::COUNTERS as $key => $label) {
            $lines[] = $label.': '.$this->counters[$key];
        }

        foreach (self::PROBLEMS as $key) {
            isset($this->problems[$key]) && $lines[] = self::COUNTERS[$key].' (أرقام الصفوف): '.implode('، ', $this->problems[$key]);
        }

        return $lines;
    }
}
