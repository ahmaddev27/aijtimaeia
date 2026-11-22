<?php

namespace App\Services\Import;

/** How a row relates to the people already known (docs/DATA_MODEL.md 6.9). */
final readonly class PersonMatch
{
    public const NEW = 'new';

    public const MERGE = 'merge';

    public const DUPLICATE_NOT_MERGED = 'duplicate_not_merged';

    /**
     * @param  ?PersonState  $person  the person to merge into, or the owner of a duplicated id
     * @param  bool  $adoptId  the person had no usable id and the row brings one
     * @param  ?PersonState  $orphan  a person without id found by position whose new id belongs to somebody else
     */
    public function __construct(
        public string $kind,
        public ?PersonState $person = null,
        public bool $adoptId = false,
        public ?PersonState $orphan = null,
    ) {}
}
