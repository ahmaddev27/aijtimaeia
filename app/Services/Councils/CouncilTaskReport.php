<?php

namespace App\Services\Councils;

/** Totals of persons:fill-council-task; never a name or an id. */
final readonly class CouncilTaskReport
{
    public function __construct(
        public int $withoutTask,
        public int $withOtherTask,
        public bool $taskMissing,
        public bool $dryRun,
    ) {}

    /** @return list<string> */
    public function lines(): array
    {
        return [
            $this->dryRun ? 'تشغيل تجريبي: لم يُكتب شيء.' : 'تمت التعبئة.',
            ($this->dryRun ? 'أعضاء مجالس بلا مهمة: ' : 'أعضاء مجالس أُعطوا المهمة: ').$this->withoutTask,
            'أعضاء مجالس لهم مهمة أخرى (لا تتغيّر): '.$this->withOtherTask,
            ($this->dryRun ? 'ستُنشأ المهمة: ' : 'أُنشئت المهمة: ').($this->taskMissing ? 'نعم' : 'لا'),
        ];
    }
}
