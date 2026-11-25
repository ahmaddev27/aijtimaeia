<?php

namespace App\Services\Import;

use RuntimeException;

/** A refusal or failure of the import whose message is safe to print: it never carries personal data. */
final class ImportException extends RuntimeException
{
    public static function production(): self
    {
        return new self('يُمنع تشغيل الاستيراد في بيئة الإنتاج.');
    }

    public static function locked(): self
    {
        return new self('يعمل استيراد آخر الآن.');
    }

    public static function missingFile(string $source): self
    {
        return new self("الملف المطلوب غير موجود: {$source}.");
    }

    public static function batchFailed(string $source, int $batch): self
    {
        return new self("فشل الاستيراد في الملف {$source} عند الدفعة {$batch}.");
    }

    /** @param  string  $reason  one of the fixed phrases of AliasEntryLoader, never a value from the file */
    public static function aliasFile(string $reason): self
    {
        return new self("ملف الأسماء البديلة غير صالح: {$reason}.");
    }
}
