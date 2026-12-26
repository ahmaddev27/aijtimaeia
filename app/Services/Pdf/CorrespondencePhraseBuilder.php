<?php

namespace App\Services\Pdf;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Support\ArabicNumberWords;
use App\Support\DecimalAmount;
use App\Support\Money;
use Illuminate\Support\HtmlString;

/**
 * The sentences of the correspondence. Pure text, no I/O, so each one is unit-tested. Numbers sit in LTR isolates
 * through LetterPhraseBuilder, like the case-study letter.
 */
final class CorrespondencePhraseBuilder
{
    public const DEFAULT_REASON = 'ظروف اقتصادية صعبة';

    /** Stands for a value the letter does not have, to be filled by pen. */
    private const DOTS = '........................';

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

    /** «300 شيكل», or «300.50 شيكل» when there is a fraction: two decimals, never one. */
    public function figures(string $amount, Currency $currency): string
    {
        return $this->phrases->money(Money::exact($amount, $currency));
    }

    /**
     * The amount in words with the currency word in the case the number asks for (counted noun and number):
     * 1 «شيكل واحد», 2 «شيكلان», 3 to 10 «شواكل», 11 to 99 «شيكلاً», whole hundreds, thousands and millions «شيكل»,
     * 101 «مائة شيكل وشيكل واحد». A fraction always reads «وخمسون من مئة» after the currency word. Null above 999,999,999.
     */
    public function amountInWords(string $amount, Currency $currency): ?string
    {
        $total = DecimalAmount::toCents($amount);
        [$whole, $cents] = [intdiv($total, 100), $total % 100];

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
            // One and two are never a number before their noun, also after a hundred: the noun itself is repeated.
            $rest <= 2 => $this->countedAmount($whole - $rest, $currency).' و'.$this->countedAmount($rest, $currency),
            $rest >= 3 && $rest <= 10 => ArabicNumberWords::cardinal($whole).' '.$plural,
            default => ArabicNumberWords::cardinal($whole).' '.$accusative,
        };
    }

    /** The last word right before its counted noun: a dual drops its «ن» («مائتا») and «ألفاً» reads «ألف» («عشرون ألف شيكل»). */
    private function constructState(string $words): string
    {
        $forms = ['مائتان' => 'مائتا', 'ألفان' => 'ألفا', 'مليونان' => 'مليونا', 'ألفاً' => 'ألف', 'مليوناً' => 'مليون'];

        foreach ($forms as $absolute => $construct) {
            if (str_ends_with($words, $absolute)) {
                return substr($words, 0, -strlen($absolute)).$construct;
            }
        }

        return $words;
    }

    /** The amount a reader looks for first, so it prints in bold. */
    private function boldFigures(string $amount, Currency $currency): string
    {
        return '<strong>'.$this->figures($amount, $currency).'</strong>';
    }

    /** «300 شيكل (ثلاثمائة شيكل)» with the figures in bold; an amount too large to write stands without the words. */
    private function figuresWithWords(string $amount, Currency $currency): string
    {
        $words = $this->amountInWords($amount, $currency);

        return $this->boldFigures($amount, $currency).($words === null ? '' : ' ('.e($words).')');
    }

    /** «حيث يعاني من»: the words before the text about the person's situation, plain text for the letter and the screen. */
    public function situationIntro(Gender $gender): string
    {
        return 'حيث '.$this->suffers($gender).' من';
    }

    /** «وتقدم بطلب ... والحياتية.»: the words after that text. */
    public function situationOutro(Gender $gender): string
    {
        return sprintf(
            'و%s بطلب مساعدة مالية %s من سد احتياجات %s المعيشية والحياتية.',
            $this->applied($gender),
            $this->toBeAbleTo($gender),
            $this->phrases->family($gender),
        );
    }

    /**
     * The request sentence of the individual letter. Without a reason it stops at «الوضع التالي:», for the dotted
     * lines that the letter prints under it.
     */
    public function individualRequest(CorrespondenceLine $line, string $reason): HtmlString
    {
        $gender = self::genderOf($line);
        $task = trim($line->task);

        return new HtmlString(sprintf(
            'رجاء التكرم بالموافقة على صرف مساعدة مالية بقيمة %s %s/ <strong>%s</strong>%s، %s %s',
            $this->figuresWithWords($line->amount, $line->currency),
            $this->toBrother($gender),
            e($line->name),
            $task === '' ? '' : ' '.e($task),
            $this->situationIntro($gender),
            $reason === '' ? 'الوضع التالي:' : e($reason).' '.$this->situationOutro($gender),
        ));
    }

    /** The end of the request, printed after the dotted lines. */
    public function closingOf(CorrespondenceLine $line): string
    {
        return $this->situationOutro(self::genderOf($line));
    }

    /** An ID or a phone number of the line under the request, or dots when the letter has none. */
    public function numberOrDots(string $value): HtmlString
    {
        return new HtmlString($value === '' ? self::DOTS : $this->phrases->ltr($value));
    }

    /** Some old records have no gender; the letter then speaks of a man, as the forms of the office do. */
    private static function genderOf(CorrespondenceLine $line): Gender
    {
        return $line->gender ?? Gender::Male;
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
