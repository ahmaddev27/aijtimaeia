<?php

namespace App\Services\Pdf;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Support\ArabicNumberWords;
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

    public function addressee(string $name): string
    {
        return 'الأخ المناضل / '.$name.' حفظه الله';
    }

    /** «300 شيكل (ثلاثمائة شيكل)»; the words are left out when the amount is too large to write. */
    public function amountWithWords(string $amount, Currency $currency): HtmlString
    {
        $figures = $this->phrases->money(Money::format($amount, $currency));
        $words = $this->amountInWords($amount, $currency);

        return new HtmlString($words === null ? $figures : $figures.' ('.e($words).')');
    }

    /** «ثلاثمائة شيكل»; a fraction reads «وخمسون من مئة». Null above 999,999,999. */
    public function amountInWords(string $amount, Currency $currency): ?string
    {
        [$whole, $fraction] = array_pad(explode('.', trim($amount)), 2, '0');
        $cents = (int) str_pad(substr($fraction, 0, 2), 2, '0');

        if ((int) $whole > ArabicNumberWords::CARDINAL_MAX) {
            return null;
        }

        $words = ArabicNumberWords::cardinal((int) $whole).' '.$currency->label();

        return $cents === 0 ? $words : $words.' و'.ArabicNumberWords::cardinal($cents).' من مئة';
    }

    /** The request sentence of the individual letter. */
    public function individualRequest(CorrespondenceLine $line, string $reason): HtmlString
    {
        $gender = $line->gender ?? Gender::Male;
        $task = trim($line->task);

        return new HtmlString(sprintf(
            'رجاء التكرم بالموافقة على صرف مساعدة مالية بقيمة %s %s/ %s%s، حيث %s من %s و%s بطلب مساعدة مالية %s من سد احتياجات %s المعيشية والحياتية.',
            $this->amountWithWords($line->amount, $line->currency),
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
            $this->phrases->money(Money::format($total, $currency)),
        ));
    }
}
