<?php

namespace App\Enums\Contracts;

/**
 * Every backed enum shown to users exposes its Arabic text through label(),
 * so views, exports and PDFs never hard-code enum captions.
 */
interface HasArabicLabel
{
    public function label(): string;
}
