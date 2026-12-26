<?php

namespace App\Services\Correspondences;

use App\Enums\CorrespondenceKind;
use App\Support\CurrentLetter;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** One letter a study is in, read together with the study's own row on it: what an edit of the study needs to know of it. */
final readonly class StudyCorrespondence
{
    /**
     * @param  string  $number  «number/year»
     * @param  int  $lineId  the pivot row that holds `$line`
     */
    public function __construct(
        public int $id,
        public string $number,
        public CorrespondenceKind $kind,
        public string $currency,
        public string $totalAmount,
        public ?string $reason,
        public CarbonImmutable $createdAt,
        public CarbonImmutable $updatedAt,
        public int $lineId,
        public StudyLetterLine $line,
    ) {}

    /** Whether the letter belongs to a payment made at this moment. */
    public function covers(?CarbonInterface $paidAt): bool
    {
        return CurrentLetter::covers($paidAt, $this->kind, $this->createdAt, $this->updatedAt);
    }

    /** A group letter speaks for other studies too, so its currency and its day are not this study's alone. */
    public function isShared(): bool
    {
        return $this->kind === CorrespondenceKind::Group;
    }
}
