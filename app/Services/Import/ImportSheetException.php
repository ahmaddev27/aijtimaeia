<?php

namespace App\Services\Import;

use RuntimeException;

/**
 * A sheet that cannot be read safely. The import stops instead of importing part of a file.
 */
final class ImportSheetException extends RuntimeException
{
    public static function headerNotFound(string $sheet): self
    {
        return new self("تعذّر العثور على صف العناوين في الورقة «{$sheet}»، ولا استيراد جزئي.");
    }

    public static function fileNotReadable(): self
    {
        return new self('تعذّرت قراءة ملف الإكسل المطلوب.');
    }
}
