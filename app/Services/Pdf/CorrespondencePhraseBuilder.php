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

    /** Singular, dual, plural (genitive) and singular (accusative) of each currency word. */
    private const FORMS = [
        'ILS' => ['شيكل', 'شيكلان', 'شواكل', 'شيكلاً'],
        'USD' => ['دولار', 'دولاران', 'دولارات', 'دولاراً'],
    ];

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

    /** «300 شيكل (ثلاثمائة شيكل)»; the words are left out when the amount is too large to write. */
    public function amountWithWords(string $amount, Currency $currency): HtmlString
    {
        $figures = $this->figures($amount, $currency);
        $words = $this->amountInWords($amount, $currency);

        return new HtmlString($words === null ? $figures : $figures.' ('.e($words).')');
    }

    /** «300 شيكل», or «300.50 شيكل» when there is a fraction: two decimals, never one. */
    public function figures(string $amount, Currency $currency): string
    {
        return $this->phrases->money(Money::exact($amount, $currency));
    }

    /**
     * The amount in words with the currency word in the case the number asks for (counted noun and number):
     * 1 «شيكل واحد», 2 «شيكلان», 3 to 10 «شواكل», 11 to 99 «شيكلاً», whole hundreds, thousands and millions «شيكل».
     * A fraction always reads «وخمسون من مئة» after the currency word. Null above 999,999,999.
     */
    public function amountInWords(string $amount, Currency $currency): ?string
    {
        [$whole, $cents] = $this->split($amount);

        if ($whole > ArabicNumberWords::CARDINAL_MAX) {
            return null;
        }

        $words = $whole === 0 ? ArabicNumberWords::cardinal($cents).' من مئة '.self::FORMS[$currency->value][0] : $this->countedAmount($whole, $currency);

        return $cents === 0 || $whole === 0 ? $words : $words.' و'.ArabicNumberWords::cardinal($cents).' من مئة';
    }

    private function countedAmount(int $whole, Currency $currency): string
    {
        [$singular, $dual, $plural, $accusative] = self::FORMS[$currency->value];
        $rest = $whole % 100;

        return match (true) {
            $whole === 1 => $singular.' واحد',
            $whole === 2 => $dual,
            $rest === 0 => $this->constructState(ArabicNumberWords::cardinal($whole)).' '.$singular,
            $rest >= 3 && $rest <= 10 => ArabicNumberWords::cardinal($whole).' '.$plural,
            default => ArabicNumberWords::cardinal($whole).' '.$accusative,
        };
    }

    /** A dual before the counted noun drops its «ن»: «مائتا» «ألفا» «مليونا». */
    private function constructState(string $words): string
    {
        foreach (['مائتان' => 'مائتا', 'ألفان' => 'ألفا', 'مليونان' => 'مليونا'] as $dual => $construct) {
            if (str_ends_with($words, $dual)) {
                return substr($words, 0, -strlen($dual)).$construct;
            }
        }

        return $words;
    }

    /** @return array{0: int, 1: int} the whole part and the two-digit fraction, from the decimal text without a float */
    private function split(string $amount): array
    {
        [$whole, $fraction] = array_pad(explode('.', trim($amount)), 2, '0');

        return [(int) $whole, (int) str_pad(substr($fraction, 0, 2), 2, '0')];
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
            $this->figures($total, $currency),
        ));
    }
}
