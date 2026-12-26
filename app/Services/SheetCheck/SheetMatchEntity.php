<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetNameRelation;

/** One person as one row of the sheet sees them. */
final readonly class SheetMatchEntity
{
    /**
     * @param  bool  $old  a name kept only in their paid records fits the row
     * @param  bool  $sameFirst  the one-letter difference is not in the first word, which would make it a brother
     */
    public function __construct(
        public SheetEntity $entity,
        public SheetNameRelation $relation,
        public bool $old = false,
        public bool $sameFirst = false,
    ) {}

    public function exact(): bool
    {
        return $this->relation === SheetNameRelation::Exact;
    }

    /** Someone who only looks like the row, without being one of the near names. */
    public function similar(): bool
    {
        return $this->relation === SheetNameRelation::Similar;
    }

    /** A paid person related this way forbids a silent «لم يستلم» for somebody else. */
    public function guards(): bool
    {
        return $this->old || match ($this->relation) {
            SheetNameRelation::Exact, SheetNameRelation::SameWords, SheetNameRelation::Contained,
            SheetNameRelation::OldName, SheetNameRelation::OldId => true,
            SheetNameRelation::Spelling => $this->sameFirst,
            default => false,
        };
    }

    /** Paid, but only in records this user may not see: nothing of them leaves the server. */
    public function hidden(): bool
    {
        return ! $this->entity->offerable && $this->entity->paid();
    }
}
