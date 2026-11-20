<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum MaritalStatus: string implements HasArabicLabel
{
    case Married = 'married';
    case Single = 'single';
    case Widowed = 'widowed';
    case Divorced = 'divorced';

    /** The caption follows the person's gender, as in the official letter. */
    public function label(?Gender $gender = null): string
    {
        return match ($gender) {
            Gender::Male => $this->maleLabel(),
            Gender::Female => $this->femaleLabel(),
            null => $this->neutralLabel(),
        };
    }

    private function maleLabel(): string
    {
        return match ($this) {
            self::Married => 'متزوج',
            self::Single => 'أعزب',
            self::Widowed => 'أرمل',
            self::Divorced => 'مطلق',
        };
    }

    private function femaleLabel(): string
    {
        return match ($this) {
            self::Married => 'متزوجة',
            self::Single => 'آنسة',
            self::Widowed => 'أرملة',
            self::Divorced => 'مطلقة',
        };
    }

    private function neutralLabel(): string
    {
        return match ($this) {
            self::Married => 'متزوج/ة',
            self::Single => 'أعزب/آنسة',
            self::Widowed => 'أرمل/ة',
            self::Divorced => 'مطلق/ة',
        };
    }
}
