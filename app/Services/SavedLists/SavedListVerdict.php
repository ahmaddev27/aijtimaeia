<?php

namespace App\Services\SavedLists;

use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Services\SheetCheck\SheetRow;

/** What is to be done with one row of the file when the list is saved. */
final readonly class SavedListVerdict
{
    /** Tie the row to a person of the registry: `personId` and `source` are set. */
    public const LINK = 'link';

    /** Add the row to the registry as a new person. */
    public const ADD = 'new';

    /** The same person as an earlier ADD row (`sameAsRow`): tied to whoever that row adds. */
    public const SAME = 'same';

    /** Left for the user: `reason` is set. */
    public const WAIT = 'wait';

    /**
     * @param  self::LINK|self::ADD|self::SAME|self::WAIT  $outcome
     * @param  int|null  $sameAsRow  the Excel row number of the earlier row, not a position in the list
     */
    public function __construct(
        public SheetRow $row,
        public string $outcome,
        public ?int $personId = null,
        public ?SavedListLinkSource $source = null,
        public ?SavedListWaitReason $reason = null,
        public ?int $sameAsRow = null,
    ) {}
}
