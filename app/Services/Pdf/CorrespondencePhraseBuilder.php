<?php

namespace App\Services\Pdf;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Support\Money;
use Illuminate\Support\HtmlString;

/**
 * The sentences of the correspondence. Pure text, no I/O, so each one is unit-tested. Numbers sit in LTR isolates
 * through LetterPhraseBuilder, like the case-study letter.
 */
final class CorrespondencePhraseBuilder
{
    public const DEFAULT_REASON = 'ظروف اقتصادية صعبة';

    public function __construct(private readonly LetterPhraseBuilder $phrases) {}

    /** «للأخ» / «للأخت». */
    public function toBrother(Gender $gender): string
    {
        return $gender === Gender::Female ? 'للأخت' : 'للأخ';
    }

    /** «يعاني» / «تعاني». */
    public function suffers(Gender $gender): string
    {
        return $gender === Gender::Female ? 'تعاني' : 'يعاني';
    }

    /** «تقدم» / «تقدمت». */
    public function applied(Gender $gender): string
    {
        return $gender === Gender::Female ? 'تقدمت' : 'تقدم';
    }

    /** «ليتمكن» / «لتتمكن». */
    public function toBeAbleTo(Gender $gender): string
    {
        return $gender === Gender::Female ? 'لتتمكن' : 'ليتمكن';
    }

    /** The words before the recipient's name; they stand in their own column so the title starts under the name. */
    public function addresseeSalutation(): string
    {
        return 'الأخ المناضل /';
    }

    public function addresseeName(string $name): string
    {
        return $name.' حفظه الله';
    }

    /** «300 شيكل», or «300.50 شيكل» when there is a fraction: two decimals, never one. */
    public function figures(string $amount, Currency $currency): string
    {
        return $this->phrases->money(Money::exact($amount, $currency));
    }

    /** The amount a reader looks for first, so it prints in bold. */
    private function boldFigures(string $amount, Currency $currency): string
    {
        return '<strong>'.$this->figures($amount, $currency).'</strong>';
    }

    /** The request sentence of the individual letter. */
    public function individualRequest(CorrespondenceLine $line, string $reason): HtmlString
    {
        $gender = $line->gender ?? Gender::Male;
        $task = trim($line->task);

        return new HtmlString(sprintf(
            'رجاء التكرم بالموافقة على صرف مساعدة مالية بقيمة %s %s/ <strong>%s</strong>%s، حيث %s من %s و%s بطلب مساعدة مالية %s من سد احتياجات %s المعيشية والحياتية.',
            $this->boldFigures($line->amount, $line->currency),
            $this->toBrother($gender),
            e($line->name),
            $task === '' ? '' : ' '.e($task),
            $this->suffers($gender),
            e($reason),
            $this->applied($gender),
            $this->toBeAbleTo($gender),
            $this->phrases->family($gender),
        ));
    }

    /** The request sentence of the group letter. */
    public function groupRequest(int $count, ?string $governorateName, string $total, Currency $currency): HtmlString
    {
        $governorate = $governorateName === null || $governorateName === '' ? '' : ' من محافظة '.e($governorateName);

        return new HtmlString(sprintf(
            'رجاء التكرم بالموافقة على صرف مساعدة مالية لعدد %s أخ/وأخت%s الواردة أسماؤهم في الكشف المرفق بحيث يكون إجمالي المبلغ المطلوب %s موضح قيمة الصرف لكل منهم.',
            $this->phrases->ltr((string) $count),
            $governorate,
            $this->boldFigures($total, $currency),
        ));
    }
}
