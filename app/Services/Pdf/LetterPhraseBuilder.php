<?php

namespace App\Services\Pdf;

use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Support\ArabicNumberWords;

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

    /** First point: who the person is, the marital status and the family size in words. */
    public function identity(string $name, string $nationalId, Gender $gender, MaritalStatus $status, int $familySize): string
    {
        return sprintf(
            '%s %s، هوية رقم %s، %s، %s مكونة من %s.',
            $this->brother($gender),
            $name,
            $nationalId,
            $this->marital($gender, $status),
            $this->family($gender),
            ArabicNumberWords::members($familySize, genitive: true),
        );
    }

    /** Second point: the housing, with the condition when it was entered. */
    public function housing(Gender $gender, string $housingLabel, ?string $condition): string
    {
        $verb = $gender === Gender::Female ? 'تسكن' : 'يسكن';
        $sentence = sprintf('%s %s في %s', $this->mentioned($gender), $verb, $housingLabel);
        $condition = trim((string) $condition);

        return $condition === '' ? $sentence.'.' : sprintf('%s (%s).', $sentence, $condition);
    }

    /** Only for a tenant: the monthly rent with its currency. */
    public function rent(Gender $gender, string $amountWithCurrency): string
    {
        $verb = $gender === Gender::Female ? 'وتدفع' : 'ويدفع';

        return sprintf('%s إيجاراً شهرياً قدره %s.', $verb, $amountWithCurrency);
    }

    /** Lead-in of the free-text case description. */
    public function descriptionLead(Gender $gender): string
    {
        return sprintf('%s %s الحالة التالية:', $this->mentioned($gender), $this->owner($gender));
    }
}
