<?php

namespace Database\Seeders\Performance;

use Faker\Generator;

/**
 * Builds four-part fake Arabic names. Common given names repeat often and the family name repeats even more,
 * which mirrors the duplication a real registry has and keeps FULLTEXT and LIKE benchmarks honest.
 */
final class ArabicNameGenerator
{
    private const MALE = ['أحمد', 'محمد', 'محمود', 'خالد', 'يوسف', 'إبراهيم', 'عمر', 'علي', 'حسن', 'سامي', 'ناصر', 'ماجد', 'رائد', 'بلال', 'زياد', 'هاني', 'وائل', 'سليم', 'جميل', 'فادي'];

    private const FEMALE = ['فاطمة', 'عائشة', 'مريم', 'خديجة', 'سعاد', 'هدى', 'نور', 'رنا', 'سمر', 'ليلى', 'أمل', 'إيمان', 'سلمى', 'هبة', 'دعاء', 'ريم', 'منى', 'آلاء', 'ابتسام', 'شيماء'];

    private const FAMILIES = ['الأسدي', 'النجار', 'الحداد', 'السقا', 'العطار', 'البنا', 'الخطيب', 'الصباغ', 'المصري', 'الشامي', 'القاضي', 'الدباغ', 'الزعيم', 'الفران', 'الحلبي', 'الكرمي', 'الطحان', 'البيطار', 'الصايغ', 'العلمي', 'الجمال', 'الرفاعي', 'الهندي', 'التميمي', 'الغول'];

    public function __construct(private readonly Generator $faker) {}

    public function make(bool $female): string
    {
        return implode(' ', [
            $this->skewed($female ? self::FEMALE : self::MALE),
            $this->skewed(self::MALE),
            $this->skewed(self::MALE),
            $this->skewed(self::FAMILIES),
        ]);
    }

    /**
     * Squaring a uniform draw puts most picks on the first entries, like a real name frequency curve.
     *
     * @param  list<string>  $pool
     */
    private function skewed(array $pool): string
    {
        $draw = $this->faker->numberBetween(0, 9999) / 10000;

        return $pool[(int) floor($draw * $draw * count($pool))];
    }
}
