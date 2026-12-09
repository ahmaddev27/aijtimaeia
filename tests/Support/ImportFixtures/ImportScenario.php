<?php

namespace Tests\Support\ImportFixtures;

use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

/**
 * A small, exactly known three-file scenario for the merge engine tests. Every number in the tests is derived from
 * the rows built here; ids and phones are generated at runtime, so no literal value is ever committed.
 */
final class ImportScenario
{
    public readonly string $dir;

    public readonly string $idA;

    public readonly string $idB;

    public readonly string $idC;

    public readonly string $idD;

    public readonly string $idE;

    public readonly string $idBadChecksum;

    public readonly string $phoneA;

    public readonly string $phoneA2;

    private readonly FakeWorkbookFactory $factory;

    public function __construct()
    {
        $this->factory = new FakeWorkbookFactory;
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'import-scn-'.bin2hex(random_bytes(5));
        mkdir($this->dir, 0700, true);
        [$this->idA, $this->idB, $this->idC, $this->idD, $this->idE] = array_map(fn () => FakeNationalId::withChecksum(), range(1, 5));
        $this->idBadChecksum = FakeNationalId::withChecksum(false);
        $this->phoneA = FakePhone::local();
        $this->phoneA2 = FakePhone::local();
        $this->build();
    }

    public function cleanup(): void
    {
        $this->factory->cleanup();
        array_map(unlink(...), glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->dir);
    }

    /** @return array<string, string> */
    public function options(array $extra = []): array
    {
        return ['--path' => $this->dir, '--main' => 'main.xlsx', '--allowance' => 'allowance.xlsx', '--leadership' => 'leadership.xlsx', '--format' => 'json', ...$extra];
    }

    public function name(int $n): string
    {
        return FakeWorkbookFactory::fakeName($n);
    }

    private function build(): void
    {
        $this->place('main', $this->factory->write('main', ['البيانات' => $this->mainRows()]));
        $this->place('allowance', $this->factory->write('allowance', ['كشف' => $this->allowanceRows()]));
        $this->place('leadership', $this->factory->write('leadership', ['كلي' => $this->leadershipRows(), 'لجنة 1' => [['لجنة رقم 1'], ...$this->leadershipRows()]]));
    }

    private function place(string $name, string $path): void
    {
        copy($path, $this->dir.DIRECTORY_SEPARATOR.$name.'.xlsx');
    }

    /** @return list<list<mixed>> */
    private function mainRows(): array
    {
        $n = FakeWorkbookFactory::fakeName(...);
        $at = fn (string $sector, string $region, string $gov = 'السهل'): array => ['مهمة 1', 'عضو', $region, $sector, $gov, 'تم التحقق'];

        return [
            ['م', 'الاسم', 'الهوية', 'رقم جوال اساسي', 'رقم جوال تيار', 'المهمة', 'المسمى التنظيمي', 'المنطقة', 'القاطع', 'المحافظة', 'الحالة'],
            [1, $n(1), $this->idA, $this->phoneA, '', ...$at('قاطع 1', 'منطقة 1')],
            [2, $n(2), $this->idB, FakePhone::local(), '', ...$at('قاطع 1', 'منطقة 1')],
            [3, $n(1), $this->idA, $this->phoneA, '', ...$at('قاطع 1', 'منطقة 1')],
            [4, $n(40), $this->idB, FakePhone::local(), '', ...$at('قاطع 1', 'منطقة 1')],
            [5, $n(5), $this->idBadChecksum, 'لا يوجد', '', ...$at('قاطع 2', 'منطقة 2')],
            [6, $n(6), substr($this->idC, 0, 8), FakePhone::local(), '', ...$at('', '')],
            [7, $n(7), '', FakePhone::local(), '', 'مهمة 2', '', '', '', '', ''],
            [8, '', $this->idC, FakePhone::local(), '', ...$at('قاطع 1', 'منطقة 1')],
        ];
    }

    /** @return list<list<mixed>> */
    private function allowanceRows(): array
    {
        $n = FakeWorkbookFactory::fakeName(...);

        return [
            ['الاسم', 'الهوية', 'الجوال', 'المهمة التنظيمية', ''],
            [$n(41), $this->idA, $this->phoneA2, 'أمين سر', ''],
            [$n(2), $this->idB, '', 'مهمة 1', ''],
            [$n(42), $this->idD, FakePhone::local(), 'مهمة جديدة', ''],
        ];
    }

    /** @return list<list<mixed>> */
    private function leadershipRows(): array
    {
        $n = FakeWorkbookFactory::fakeName(...);

        return [
            ['الاسم', 'الهوية', '', 'المسمى التنظيمي', 'الجنس'],
            [$n(1), $this->idA, FakePhone::local(), 'مسؤول', 'أنثى'],
            [$n(43), $this->idE, FakePhone::local(), 'مسؤول', 'ذكر'],
        ];
    }
}
