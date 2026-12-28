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

    public const BLESSING = 'حفظه الله';

    public const CLOSING = 'وتفضلوا بقبول فائق الاحترام';

    public const GROUP_GREETING = 'تحية الوطن وبعد،،';

    public const GROUP_SUBJECT = 'الموضوع: مساعدات مالية';

    public const INDIVIDUAL_GREETING = 'تحية الوطن وبعد ،،،،';

    public const INDIVIDUAL_SUBJECT = 'الموضوع/ مساعدة مالية';

    /** Stands for a value the letter does not have, to be filled by pen. */
    private const DOTS = '........................';

    public function __construct(private readonly LetterPhraseBuilder $phrases) {}

    /** «للأخ» / «للأخت». */
    public function toBrother(Gender $gender): string
    {
        return $gender === Gender::Female ? 'للأخت' : 'للأخ';
    }

    /** The words before the recipient's name; they stand in their own column so the title starts under the name. */
    public function addresseeSalutation(): string
    {
        return 'الأخ المناضل /';
    }

    public function addresseeName(string $name): string
    {
        return $name.' '.self::BLESSING;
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

    /** The first line of the individual request: the amount, underlined as on the office's own form. */
    public function amountRequest(CorrespondenceLine $line): HtmlString
    {
        return new HtmlString('نأمل منكم الموافقة على صرف مساعدة مالية بقيمة <u>'.$this->boldFigures($line->amount, $line->currency).'</u>');
    }

    /** «حيث أن الأخ المذكور ... حيث أنه يمر»: the words before the text about the person's situation, for the letter and the screen. */
    public function situationIntro(Gender $gender): string
    {
        return $gender === Gender::Female
            ? 'حيث أن الأخت المذكورة بحاجة إلى مساعدة مالية حيث أنها تمر'
            : 'حيث أن الأخ المذكور بحاجة إلى مساعدة مالية حيث أنه يمر';
    }

    /**
     * The rest of the individual request: who it is for, who sent the study between brackets, and the situation. Without
     * a reason it stops at «الوضع التالي:», for the dotted lines that the letter prints under it.
     */
    public function personRequest(CorrespondenceLine $line, string $reason): HtmlString
    {
        $gender = self::genderOf($line);
        $sender = trim((string) $line->sender);

        return new HtmlString(sprintf(
            '%s / <strong>%s</strong> %s هوية رقم / %s ، رقم الجوال / %s ،%s %s ب%s',
            $this->toBrother($gender),
            e($line->name),
            $gender === Gender::Female ? 'صاحبة' : 'صاحب',
            $this->numberOrDots($line->nationalId),
            $this->numberOrDots($line->phone),
            $sender === '' ? '' : ' ( '.e($sender).' )',
            $this->situationIntro($gender),
            $reason === '' ? 'الوضع التالي:' : e($reason).'.',
        ));
    }

    /** An ID or a phone number of the request, or dots when the letter has none. */
    public function numberOrDots(string $value): HtmlString
    {
        return new HtmlString($value === '' ? self::DOTS : $this->phrases->ltr($value));
    }

    /** Some old records have no gender; the letter then speaks of a man, as the forms of the office do. */
    private static function genderOf(CorrespondenceLine $line): Gender
    {
        return $line->gender ?? Gender::Male;
    }

    /** The request sentence of the group letter; it names who sent the studies right after «الواردة أسماؤهم». */
    public function groupRequest(CorrespondenceData $data): HtmlString
    {
        $origin = $this->origin($data->originGovernorates, $data->originSenders);

        return new HtmlString(sprintf(
            'رجاء التكرم بالموافقة على صرف مساعدة مالية لعدد %s أخ/وأخت الواردة أسماؤهم%s في الكشف المرفق بحيث يكون إجمالي المبلغ المطلوب %s موضح قيمة الصرف لكل منهم.',
            $this->phrases->ltr((string) count($data->lines)),
            $origin === '' ? '' : ' من '.e($origin),
            $this->boldFigures($data->totalAmount, $data->currency),
        ));
    }

    /**
     * «محافظة س», «محافظتي س وص», «محافظات س وص وع», then the committees and other senders as they are written.
     *
     * @param  list<string>  $governorates
     * @param  list<string>  $senders
     */
    private function origin(array $governorates, array $senders): string
    {
        $noun = match (count($governorates)) {
            0 => '',
            1 => 'محافظة ',
            2 => 'محافظتي ',
            default => 'محافظات ',
        };

        return $noun.implode(' و', [...$governorates, ...$senders]);
    }
}
