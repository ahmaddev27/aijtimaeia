<?php

namespace App\Services\SavedLists;

use App\Enums\SheetNameRelation;
use App\Services\SheetCheck\SheetCandidateMatcher;
use App\Services\SheetCheck\SheetKnownEntity;
use App\Services\SheetCheck\SheetNameMatcher;
use App\Services\SheetCheck\SheetPeople;
use App\Services\SheetCheck\SheetRow;
use App\Support\NationalId;
use App\Support\PhoneNormalizer;

/**
 * When the name of a row may be tied to a person, and when a person forbids calling the row's person absent. Rows are
 * added in one go without anybody reading them, so every doubt leaves a row waiting.
 */
final class SavedListNameRules
{
    /** Words of nobody's name, in the search form: «شهيد مجهول الهوية», «لم يتم التعرف عليه». */
    private const UNKNOWN = '/(?:^| )(?:مجهول|مجهوله|مجهولين|غير|لم|لا|بلا|بدون)(?: |$)/u';

    /** In the search form: «زوجة سامر خالد» tells of somebody without giving a name. */
    private const RELATIVE = '/^(?:طفل|طفله|اطفال|اطفاله|رضيع|رضيعه|ابن|ابنه|ابنته|بنت|ابنا|اولاد|اولاده'
        .'|زوجه|زوجته|زوجها|ارمله|ارملته|والد|والده|والدته|ابوالشهيد|شقيق|شقيقه|شقيقته|اخ|اخت|اسره|اسرته|ورثه) /u';

    /** «أم الشهيد سامر خالد» tells of her by him. */
    private const TOLD_BY_A_MARTYR = '/ (?:الشهيد|الشهيده) /u';

    public function __construct(
        private readonly SheetNameMatcher $names,
        private readonly SheetCandidateMatcher $candidates,
    ) {}

    /** Whether the text stands where a name should without being one: «شهر يناير 2024», «ملاحظة: …». */
    public function namesNobody(SheetRow $row): bool
    {
        return preg_match('/[\d:]/u', (string) $row->name) === 1
            || array_any(
                [self::UNKNOWN, self::RELATIVE, self::TOLD_BY_A_MARTYR],
                fn (string $words): bool => preg_match($words, $row->key) === 1,
            );
    }

    /** Whether the holder of the row's ID goes by the row's name, well enough to be tied to it. */
    public function fits(SheetRow $row, SheetKnownEntity $known): bool
    {
        return array_any($known->names, fn (string $name): bool => match ($this->names->relation($row->key, $name)) {
            SheetNameRelation::Exact => true,
            SheetNameRelation::SameWords, SheetNameRelation::Spelling, SheetNameRelation::Contained => $this->sameStart($row->key, $name),
            default => false,
        });
    }

    /**
     * The people who are not deleted and go by exactly this name, registry and humanitarian alike.
     *
     * @return list<SheetKnownEntity>
     */
    public function exactLiving(string $key, SheetPeople $people): array
    {
        return array_values(array_filter(
            $people->related($key),
            fn (SheetKnownEntity $known): bool => ! $known->entity->deleted
                && array_any($known->names, fn (string $name): bool => $this->names->relation($key, $name) === SheetNameRelation::Exact),
        ));
    }

    /**
     * Everybody who may be the person of the row.
     *
     * @return list<SheetKnownEntity>
     */
    public function blockers(SheetRow $row, SheetPeople $people): array
    {
        $blockers = [];
        foreach ($this->candidates->matches($row, $row->key, $people) as $ref => $match) {
            $known = $people->get($ref);
            if ($this->relationBlocks($match->relation, $row->key, $known) && ! $this->ruledOut($row, $known)) {
                $blockers[] = $known;
            }
        }

        return $blockers;
    }

    /** Two IDs that cannot be one person's, and first names that are not one either. */
    public function ruledOut(SheetRow $row, SheetKnownEntity $known): bool
    {
        return $this->toldApart($row, $this->soundPersonId($known), $known->names);
    }

    /** @param  list<string>  $otherNames */
    public function toldApart(SheetRow $row, ?string $otherId, array $otherNames): bool
    {
        $first = array_slice($this->names->words($row->key), 0, 1);

        return $this->idsDiffer($this->soundId($row), $otherId)
            && array_all($otherNames, fn (string $name): bool => array_slice($this->names->words($name), 0, 1) !== $first);
    }

    /** @return list<string> the phones of both cells */
    public function phones(SheetRow $row): array
    {
        return [...PhoneNormalizer::extract($row->phoneText), ...PhoneNormalizer::extract($row->phoneSecondaryText)];
    }

    /** The ID of the row when its check digit fits. */
    public function soundId(SheetRow $row): ?string
    {
        return in_array($row->idState, [SheetRow::ID_VALID, SheetRow::ID_PADDED], true) ? $row->id : null;
    }

    public function soundPersonId(SheetKnownEntity $known): ?string
    {
        $id = (string) $known->entity->nationalId;

        return NationalId::hasValidChecksum($id) ? $id : null;
    }

    public function idsDiffer(?string $one, ?string $other): bool
    {
        return $one !== null && $other !== null && $one !== $other;
    }

    private function relationBlocks(SheetNameRelation $relation, string $key, SheetKnownEntity $known): bool
    {
        return match ($relation) {
            SheetNameRelation::Exact, SheetNameRelation::SameWords, SheetNameRelation::Spelling,
            SheetNameRelation::Contained, SheetNameRelation::OldName, SheetNameRelation::OldId => true,
            SheetNameRelation::FirstLast => array_any($known->allNames(), fn (string $name): bool => $this->sameStart($key, $name)
                && $this->names->relation($key, $name) === SheetNameRelation::FirstLast),
            // The same first two names with another family name may be one person.
            SheetNameRelation::Similar => array_any($known->allNames(), fn (string $name): bool => $this->sameStart($key, $name)
                && $this->names->similar($key, $name)),
            default => false,
        };
    }

    /** Whether the first two words of two names are equal, each in its place. */
    private function sameStart(string $one, string $other): bool
    {
        return array_slice($this->names->words($one), 0, 2) === array_slice($this->names->words($other), 0, 2);
    }
}
