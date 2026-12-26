<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetCheckReason;

/** One human as the check knows them: a person of the registry, or one known only from humanitarian cases. */
final readonly class SheetEntity
{
    /**
     * @param  string  $ref  «p:<persons.id>» or «e:<external_persons.id>»
     * @param  int|null  $personId  null for a person known only from humanitarian cases
     * @param  list<SheetReceipt>  $receipts  the payments this user may see, oldest first
     * @param  bool  $hiddenReceipt  there is a payment this user may not see
     * @param  bool  $offerable  false: known only from records this user may not see, so nothing of them may leave the server
     */
    public function __construct(
        public string $ref,
        public string $name,
        public ?string $nationalId,
        public ?int $governorateId,
        public ?int $personId,
        public bool $deleted = false,
        public array $receipts = [],
        public bool $pending = false,
        public bool $rejected = false,
        public bool $hiddenReceipt = false,
        public bool $offerable = true,
    ) {}

    public function received(): bool
    {
        return $this->receipts !== [];
    }

    /** Also a payment that this user may not see: such a person must never read as «لم يستلم». */
    public function paid(): bool
    {
        return $this->received() || $this->hiddenReceipt;
    }

    public function reason(): SheetCheckReason
    {
        return match (true) {
            $this->pending => SheetCheckReason::Pending,
            $this->rejected => SheetCheckReason::Rejected,
            default => SheetCheckReason::NoStudy,
        };
    }
}
