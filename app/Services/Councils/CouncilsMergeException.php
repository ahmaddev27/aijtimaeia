<?php

namespace App\Services\Councils;

use RuntimeException;

/** A refusal whose message is safe to print: it never carries a name, an id or a phone of the file. */
final class CouncilsMergeException extends RuntimeException
{
    public static function fileNotReadable(): self
    {
        return new self('تعذّرت قراءة الملف: تأكد أنه ملف إكسل بصيغة xlsx وفيه بيانات.');
    }

    /** @param  list<string>  $labels  the names of the missing columns, never a value of the file */
    public static function missingColumns(array $labels): self
    {
        return new self('أعمدة ناقصة في الملف: '.implode('، ', $labels).'.');
    }

    public static function tooManyRows(int $limit): self
    {
        return new self("عدد الصفوف أكبر من الحد المسموح ({$limit}).");
    }

    public static function unsupportedSource(): self
    {
        return new self('المصدر المدعوم هنا هو councils فقط.');
    }

    public static function locked(): self
    {
        return new self('يعمل استيراد أو دمج آخر الآن.');
    }
}
