<?php

namespace App\Services\Pdf;

use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Support\ArabicNumberWords;
use Illuminate\Support\HtmlString;

/**
 * The gender- and marital-status-dependent sentences of the case-study letter
 * (FR-LTR-03 to FR-LTR-05). Pure text, no I/O, so each sentence is unit-tested.
 */
final class LetterPhraseBuilder
{
    /** «الأخ» / «الأخت». */
    public function brother(Gender $gender): string
    {
        return $gender === Gender::Female ? 'الأخت' : 'الأخ';
    }

    /** «المذكور» / «المذكورة». */
    public function mentioned(Gender $gender): string
    {
        return $gender === Gender::Female ? 'المذكورة' : 'المذكور';
    }

    /** «صاحب» / «صاحبة». */
    public function owner(Gender $gender): string
    {
        return $gender === Gender::Female ? 'صاحبة' : 'صاحب';
    }

    /** «أسرته» / «أسرتها». */
    public function family(Gender $gender): string
    {
        return $gender === Gender::Female ? 'أسرتها' : 'أسرته';
    }

    /** «متزوج» / «آنسة» / «أرملة» / «مطلق» ... by gender. */
    public function marital(Gender $gender, MaritalStatus $status): string
    {
        return $status->label($gender);
    }

    /**
     * Identity bullet. Every part but the name is optional, so a missing birth date, id, governorate, sector or
     * family size (a study from the Excel import has none) leaves its words out instead of printing a hole. Numbers sit in an LTR isolate.
     */
    public function identity(
        string $name,
        Gender $gender,
        ?int $familySize,
        ?string $birthDate = null,
        ?string $nationalId = null,
        ?string $governorate = null,
        ?string $sector = null,
    ): HtmlString {
        $owner = $this->owner($gender);
        $main = array_filter([
            $this->brother($gender).' '.$this->mentioned($gender),
            $birthDate ? 'من مواليد عام '.$this->ltr($birthDate) : null,
            $nationalId ? $owner.' رقم هوية '.$this->ltr($nationalId) : null,
            $governorate ? 'من محافظة '.e($governorate) : null,
        ]);
        $parts = [
            implode(' ', $main),
            $sector ? e($sector) : null,
            $familySize === null ? null : sprintf('و%s مكونة من %s', $this->family($gender), ArabicNumberWords::members($familySize, genitive: true)),
        ];

        return new HtmlString(implode('، ', array_filter($parts)).'.');
    }

    /** Marital status and housing bullet: the housing, the rent (a tenant only) and the condition only when recorded. */
    public function residence(
        Gender $gender,
        MaritalStatus $status,
        ?string $housingLabel,
        ?string $rentWithCurrency,
        ?string $condition,
    ): HtmlString {
        $verb = $gender === Gender::Female ? 'تسكن' : 'يسكن';
        $marital = $this->marital($gender, $status);
        $parts = [$housingLabel === null ? $marital : sprintf('%s و%s في %s', $marital, $verb, e($housingLabel))];
        if ($rentWithCurrency) {
            $parts[] = $this->rent($gender, $rentWithCurrency);
        }
        if (trim((string) $condition) !== '') {
            $parts[] = 'وحالة المسكن '.e(trim((string) $condition));
        }

        return new HtmlString(implode(' ', $parts).'.');
    }

    /** Only for a tenant: the monthly rent with its currency. */
    private function rent(Gender $gender, string $amountWithCurrency): string
    {
        $verb = $gender === Gender::Female ? 'وتدفع' : 'ويدفع';

        return sprintf('%s إيجاراً شهرياً قدره %s', $verb, $this->money($amountWithCurrency));
    }

    /** A number group (date, id, amount, phone) kept left-to-right inside the right-to-left text. */
    public function ltr(string $value): string
    {
        return '<span dir="ltr">'.e($value).'</span>';
    }

    /** «400 شيكل»: the digits stay left-to-right, the currency word stays in the right-to-left flow. */
    public function money(string $amountWithCurrency): string
    {
        if (preg_match('/^(\S+) (.+)$/u', $amountWithCurrency, $parts) !== 1) {
            return e($amountWithCurrency);
        }

        return $this->ltr($parts[1]).' '.e($parts[2]);
    }
}
