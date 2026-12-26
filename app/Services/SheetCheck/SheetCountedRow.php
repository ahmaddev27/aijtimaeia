<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetCheckNote;

/**
 * A row that counts a person, with what the rows that repeat it have said so far. A new row must fit all of them, or two
 * people would meet in a row that names neither an ID nor a governorate.
 */
final class SheetCountedRow
{
    /** How many ways of writing one person are remembered. */
    private const NAMES = 10;

    /** @var array<array-key, true> */
    private array $ids = [];

    /** @var array<array-key, true> the IDs that stood beside their holder's own name */
    private array $holderIds = [];

    /** @var array<int, true> */
    private array $governorates = [];

    /** @var array<array-key, string> a name without spaces => the name */
    private array $names = [];

    public function __construct(private readonly SheetDraftEntity $first)
    {
        $this->learn($first);
    }

    public function number(): int
    {
        return $this->first->row->row;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_values($this->names);
    }

    /** Marks a later row as the same person. A row the user decided teaches nothing: it may have named somebody else. */
    public function repeat(SheetDraftEntity $later): void
    {
        $later->duplicateOf = $this->number();
        $this->first->duplicateRows[] = $later->row->row;
        if ($later->matchedBy !== SheetRowResult::BY_CHOICE) {
            $this->learn($later);
        }
    }

    /** Whether nothing says that a later row tied to the same person may mean somebody else. */
    public function isRepeatedBy(SheetDraftEntity $later): bool
    {
        return (self::namesItsHolder($later) && isset($this->holderIds[(string) $later->row->id])) || $this->isWrittenLike($later->row);
    }

    /** The same name, with neither another ID nor another governorate; a missing one contradicts nothing. */
    public function isWrittenLike(SheetRow $row): bool
    {
        return isset($this->names[SheetNameMatcher::solid($row->key)])
            && self::fits($row->id, $this->ids)
            && self::fits($row->governorateId, $this->governorates);
    }

    private function learn(SheetDraftEntity $draft): void
    {
        $row = $draft->row;
        if ($row->id !== null) {
            $this->ids[$row->id] = true;
        }

        if (self::namesItsHolder($draft)) {
            $this->holderIds[(string) $row->id] = true;
        }

        if ($row->governorateId !== null) {
            $this->governorates[$row->governorateId] = true;
        }

        if ($row->key !== '' && count($this->names) < self::NAMES) {
            $this->names[SheetNameMatcher::solid($row->key)] = $row->key;
        }
    }

    /** An ID beside a name that is not its holder's may be a relative's, so there it proves nothing about another row. */
    private static function namesItsHolder(SheetDraftEntity $draft): bool
    {
        return $draft->matchedBy === SheetRowResult::BY_ID && ! $draft->has(SheetCheckNote::NameDiffers);
    }

    /** @param  array<array-key, true>  $known */
    private static function fits(string|int|null $value, array $known): bool
    {
        return $value === null || $known === [] || isset($known[$value]);
    }
}
