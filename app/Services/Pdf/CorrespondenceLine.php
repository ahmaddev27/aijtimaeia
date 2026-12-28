<?php

namespace App\Services\Pdf;

use App\Enums\Currency;
use App\Enums\Gender;

/** One study of a correspondence as the letter prints it: the person's frozen data and the amount kept with the letter. */
final readonly class CorrespondenceLine
{
    public function __construct(
        public string $name,
        public string $nationalId,
        public string $phone,
        public ?Gender $gender,
        public string $task,
        public string $amount,
        public Currency $currency,
        public ?string $governorate = null,
        /** Who sent the study («الجهة المرسلة»); a humanitarian case has none. */
        public ?string $sender = null,
    ) {}
}
