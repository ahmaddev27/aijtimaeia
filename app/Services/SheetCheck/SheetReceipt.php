<?php

namespace App\Services\SheetCheck;

/** One recorded payment of a person: a disbursed case study, or a disbursed humanitarian case. */
final readonly class SheetReceipt
{
    public const STUDY = 'study';

    public const EXTERNAL = 'external';

    /**
     * @param  string  $type  self::STUDY or self::EXTERNAL
     * @param  int  $id  the id of the study or of the case, for the link
     * @param  string  $number  the outgoing number as it is shown
     * @param  string|null  $date  Y-m-d, the business day of the payment
     * @param  string|null  $amount  a decimal string
     * @param  string|null  $currency  a value of App\Enums\Currency
     */
    public function __construct(
        public string $type,
        public int $id,
        public string $number,
        public ?string $date,
        public ?string $amount,
        public ?string $currency,
    ) {}
}
