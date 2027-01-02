<?php

namespace App\Services\Martyrs\Import;

/** Counts and row serials only: the output is read in a terminal, so it never holds a name, an id or a phone. */
final class MartyrImportReport
{
    private const LABELS = [
        'rows' => 'صفوف البيانات',
        'over_limit' => 'خارج حد الرقم المتسلسل',
        'without_name' => 'صفوف بلا اسم',
        'created' => 'سجلات جديدة',
        'created_without_id' => 'منها بلا رقم هوية',
        'skipped_existing_id' => 'متخطاة: رقم الهوية مخزن',
        'skipped_repeated_id' => 'متخطاة: رقم الهوية مكرر في الملف',
        'skipped_same_name' => 'متخطاة: بلا هوية والاسم موجود في المحافظة نفسها',
        'bad_check_digit' => 'هوية برقم تحقق خاطئ (حفظت كما هي)',
        'malformed_id' => 'هوية ليست تسعة أرقام (حفظت كما هي)',
        'unreadable_id' => 'هوية غير مقروءة (لم تحفظ)',
        'unreadable_date' => 'تاريخ غير مقروء أو مستقبلي',
        'unreadable_marital' => 'حالة اجتماعية غير معروفة',
        'invalid_phone' => 'جوال وكيل غير صالح (حفظ كما هو)',
        'unknown_governorate' => 'محافظة غير معروفة',
        'other_rank' => 'مسمى تنظيمي ضمن «أخرى»',
    ];

    /** Keys counted without listing their rows: they are the normal case. */
    private const UNLISTED = ['rows', 'over_limit', 'created', 'other_rank'];

    /** @var array<string, int> */
    private array $counters;

    /** @var array<string, list<string>> */
    private array $refs = [];

    public function __construct(public readonly bool $dryRun)
    {
        $this->counters = array_fill_keys(array_keys(self::LABELS), 0);
    }

    public function add(string $key, ?string $ref = null): void
    {
        $this->counters[$key]++;

        if ($ref !== null && ! in_array($key, self::UNLISTED, true)) {
            $this->refs[$key][] = $ref;
        }
    }

    /** @return array<string, int> */
    public function counters(): array
    {
        return $this->counters;
    }

    /** @return array{dry_run: bool, counters: array<string, int>, rows: array<string, list<string>>} */
    public function toArray(): array
    {
        return ['dry_run' => $this->dryRun, 'counters' => $this->counters, 'rows' => $this->refs];
    }

    /** @return list<string> */
    public function lines(): array
    {
        $lines = $this->dryRun ? ['تجربة: لم يُكتب شيء.'] : [];

        foreach (self::LABELS as $key => $label) {
            $lines[] = $label.': '.$this->counters[$key].(isset($this->refs[$key]) ? ' (الصفوف: '.implode(', ', $this->refs[$key]).')' : '');
        }

        return $lines;
    }
}
