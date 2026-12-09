<?php

namespace Tests\Support\ImportFixtures;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

/**
 * Writes fake xlsx workbooks into a temp folder at test time and removes them afterwards.
 * No workbook is ever committed and no real file is read.
 */
final class FakeWorkbookFactory
{
    public const COMMITTEES = 20;

    private const FIRST_NAMES = ['أحمد', 'محمود', 'خالد', 'سامي', 'ياسر', 'منى', 'ليلى', 'هدى', 'سعاد', 'رنا'];

    private const FAMILIES = ['الصفدي', 'النجار', 'حمدان', 'الخطيب', 'عودة', 'البرغوثي', 'شاهين', 'قاسم'];

    private const ARABIC_DIGITS = ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩'];

    private string $dir;

    public function __construct()
    {
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fake-workbooks-'.bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);
    }

    public function cleanup(): void
    {
        foreach (glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            unlink($file);
        }
        is_dir($this->dir) && rmdir($this->dir);
    }

    /**
     * @param  array<string, list<list<mixed>>>  $sheets  sheet name => rows
     */
    public function write(string $name, array $sheets): string
    {
        $path = $this->dir.DIRECTORY_SEPARATOR.$name.'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $first = true;

        foreach ($sheets as $sheetName => $rows) {
            $first ? $first = false : $writer->addNewSheetAndMakeItCurrent();
            $writer->getCurrentSheet()->setName((string) $sheetName);
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues($row));
            }
        }

        $writer->close();

        return $path;
    }

    public static function fakeName(int $seed): string
    {
        $first = self::FIRST_NAMES[$seed % count(self::FIRST_NAMES)];
        $father = self::FIRST_NAMES[($seed * 3 + 1) % count(self::FIRST_NAMES)];

        return $first.' '.$father.' '.self::FAMILIES[$seed % count(self::FAMILIES)].' '.$seed;
    }

    /** Main file: one sheet, header on row 1, then the hard id and phone cases. */
    public function mainWorkbook(int $people = 30): string
    {
        $rows = [['م', 'الاسم', 'الهوية', 'رقم جوال اساسي', 'رقم جوال تيار', 'المهمة', 'المسمى التنظيمي', 'المنطقة', 'القاطع', 'المحافظة', 'الحالة']];

        for ($i = 1; $i <= $people; $i++) {
            $rows[] = [$i, self::fakeName($i), FakeNationalId::withChecksum(), FakePhone::local(), FakePhone::local(), 'مهمة '.($i % 4), 'عضو', 'منطقة '.($i % 3), 'قاطع '.($i % 5), 'السهل', $i % 2 ? 'تم التحقق' : 'غير محقق'];
        }

        return $this->write('main', ['البيانات' => [...$rows, ...$this->hardCases()]]);
    }

    /** @return list<list<mixed>> */
    private function hardCases(): array
    {
        $id = FakeNationalId::withChecksum();
        $phone = FakePhone::local();
        $hindiPhone = strtr($phone, self::ARABIC_DIGITS);
        $noZeroPhone = substr($phone, 1);
        $blank = ['', '', '', '', '', ''];

        return [
            [100, self::fakeName(100), '30', '', 'لم تستلم', ...$blank],
            [101, self::fakeName(101), '#VALUE!', $hindiPhone, $noZeroPhone, ...$blank],
            [102, self::fakeName(102), substr($id, 0, 8), FakePhone::local(), '', ...$blank],
            [103, self::fakeName(103), $id.'1', FakePhone::local(), '', ...$blank],
            [104, self::fakeName(104), FakeNationalId::withChecksum(false), FakePhone::local(), '', ...$blank],
            [105, self::fakeName(105), $id, FakePhone::local(), '', ...$blank],
            [106, self::fakeName(105), $id, FakePhone::local(), '', ...$blank],
            [107, self::fakeName(107), $id, FakePhone::local(), '', ...$blank],
            [108, self::fakeName(108), '', FakePhone::local(), '', 'مهمة 1', '', '', '', '', ''],
        ];
    }

    /** Allowance file: the committee sits in a column with no title. */
    public function allowanceWorkbook(int $people = 25): string
    {
        $rows = [['الاسم', 'الهوية', 'الجوال', 'المهمة التنظيمية', '']];

        for ($i = 1; $i <= $people; $i++) {
            $rows[] = [self::fakeName($i), FakeNationalId::withChecksum(), FakePhone::local(), 'أمين سر', 'لجنة '.($i % 4 + 1)];
        }

        return $this->write('allowance', ['كشف' => $rows]);
    }

    /**
     * Leadership file: "كلي" plus the committee sheets. Layouts rotate through the hard cases:
     * a title row above the header, the header on row 2 or 3, "رقم الوطنية" with "الهوية" or alone,
     * an untitled phone column and a repeated "المسمى التنظيمي".
     */
    public function leadershipWorkbook(int $perSheet = 6): string
    {
        $sheets = ['كلي' => $this->committeeRows(0, $perSheet, 'with_id', false)];

        for ($n = 1; $n <= self::COMMITTEES; $n++) {
            $kind = ['with_id', 'alone', 'untitled'][$n % 3];
            $sheets['لجنة '.$n] = $this->committeeRows($n, $perSheet, $kind, $n % 2 === 0);
        }

        return $this->write('leadership', $sheets);
    }

    /** @return list<list<mixed>> */
    private function committeeRows(int $n, int $count, string $kind, bool $thirdRow): array
    {
        $header = match ($kind) {
            'with_id' => ['الاسم', 'الهوية', 'رقم الوطنية', 'المسمى التنظيمي', 'المسمى التنظيمي', 'الجنس'],
            'alone' => ['الاسم', 'رقم الوطنية', 'المسمى التنظيمي', 'الجنس'],
            default => ['الاسم', 'الهوية', '', 'المسمى التنظيمي', 'الجنس'],
        };
        $rows = $n === 0 ? [] : [['لجنة رقم '.$n]];
        $thirdRow && $rows[] = [' '];
        $rows[] = $header;

        for ($i = 1; $i <= $count; $i++) {
            $rows[] = $this->leadershipPerson($kind, $n * 100 + $i);
        }

        return $rows;
    }

    /** @return list<mixed> */
    private function leadershipPerson(string $kind, int $seed): array
    {
        $gender = $seed % 2 ? 'ذكر' : 'أنثى';
        $phone = FakePhone::local();

        return match ($kind) {
            'with_id' => [self::fakeName($seed), FakeNationalId::withChecksum(), $phone, 'مسؤول', 'عضو', $gender],
            'alone' => [self::fakeName($seed), $phone, 'مسؤول', $gender],
            default => [self::fakeName($seed), FakeNationalId::withChecksum(), $phone, 'مسؤول', $gender],
        };
    }

    /** A large single-sheet file for the memory test. */
    public function bigWorkbook(int $rows): string
    {
        $path = $this->dir.DIRECTORY_SEPARATOR.'big.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['الاسم', 'الهوية', 'الجوال', 'المهمة']));

        for ($i = 1; $i <= $rows; $i++) {
            $writer->addRow(Row::fromValues([
                'شخص تجريبي '.$i,
                '4'.str_pad((string) $i, 8, '0', STR_PAD_LEFT),
                '0599'.str_pad((string) $i, 6, '0', STR_PAD_LEFT),
                'مهمة '.($i % 7),
            ]));
        }

        $writer->close();

        return $path;
    }
}
