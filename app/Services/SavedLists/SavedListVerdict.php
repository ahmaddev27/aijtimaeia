<?php

namespace App\Services\SavedLists;

use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Services\SheetCheck\SheetRow;

/** What one row of the file is to the registry. Saving a list writes nothing there. */
final readonly class SavedListVerdict
{
    /** The row is tied to a person of the registry: `personId` and `source` are set. */
    public const LINK = 'link';

    /** Left for the user: `reason` is set. */
    public const WAIT = 'wait';

    /**
     * @param  self::LINK|self::WAIT  $outcome
     * @param  list<string>  $diff  the fields in which a linked row and its person differ
     */
    public function __construct(
        public SheetRow $row,
        public string $outcome,
        public ?int $personId = null,
        public ?SavedListLinkSource $source = null,
        public ?SavedListWaitReason $reason = null,
        public array $diff = [],
    ) {}

    /** @param  list<string>  $diff */
    public function differing(array $diff): self
    {
        return new self($this->row, $this->outcome, $this->personId, $this->source, $this->reason, $diff);
    }
}
