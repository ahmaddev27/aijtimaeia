<?php

namespace App\Services\Martyrs\Import;

use RuntimeException;

/** A reason the file was refused. The message is shown to the operator, so it never carries a value from the file. */
final class MartyrImportException extends RuntimeException
{
    public static function notXlsx(): self
    {
        return new self('الملف يجب أن يكون بصيغة xlsx وقابلاً للقراءة.');
    }

    public static function notOneSheet(): self
    {
        return new self('يجب أن يحتوي الملف على ورقة واحدة فيها بيانات.');
    }

    public static function noHeader(): self
    {
        return new self('لم يُعثر على صف العناوين (الاسم ورقم الهوية) في أول ثمانية صفوف.');
    }

    public static function tooManyRows(): self
    {
        return new self('عدد صفوف الملف أكبر من الحد المسموح.');
    }

    public static function unknownGovernorate(): self
    {
        return new self('رقم المحافظة غير معروف.');
    }

    public static function locked(): self
    {
        return new self('يوجد استيراد آخر قيد التنفيذ.');
    }
}
