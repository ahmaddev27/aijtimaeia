<?php

namespace App\Services\StructureCheck;

use App\Enums\SavedListWaitReason;
use App\Enums\SheetNameRelation;
use App\Enums\StructureCheckIdState;
use App\Enums\StructureCheckNameState;
use App\Services\SheetCheck\SheetNameMatcher;
use App\Services\SheetCheck\SheetRow;
use App\Support\ArabicNormalizer;

/** The answers about who the row is: its ID and its name. */
final class StructureCheckIdentityReader
{
    public function __construct(private readonly SheetNameMatcher $names) {}

    /**
     * Only holders of the registry count: a person known from somewhere else is never told of.
     *
     * @param  string|null  $registryId  the ID of the person the row is tied to
     * @param  bool  $tied  whether the row is tied to a person
     * @param  bool  $held  whether somebody of the registry holds the row's ID
     */
    public function idState(SheetRow $row, bool $tied, ?string $registryId, ?SavedListWaitReason $reason, bool $held): StructureCheckIdState
    {
        return match (true) {
            $row->idState === SheetRow::ID_NONE => StructureCheckIdState::Missing,
            $tied && $registryId !== null && in_array($registryId, [$row->id, $row->idText], true) => StructureCheckIdState::Found,
            $reason === SavedListWaitReason::IdOtherName => StructureCheckIdState::OtherName,
            in_array($row->idState, [SheetRow::ID_BAD_CHECK, SheetRow::ID_UNUSABLE], true) => StructureCheckIdState::Invalid,
            $held => StructureCheckIdState::Found,
            default => StructureCheckIdState::NotFound,
        };
    }

    public function nameState(?string $written, ?string $registry): StructureCheckNameState
    {
        if ($written === null || $registry === null) {
            return StructureCheckNameState::NotCompared;
        }
        if ($this->squished($written) === $this->squished($registry)) {
            return StructureCheckNameState::Same;
        }
        $mine = ArabicNormalizer::forSearch($written);
        $theirs = ArabicNormalizer::forSearch($registry);
        $spelling = $mine === $theirs
            || in_array($this->names->relation($mine, $theirs), [SheetNameRelation::Exact, SheetNameRelation::Spelling], true);

        return $spelling ? StructureCheckNameState::Spelling : StructureCheckNameState::Different;
    }

    private function squished(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }
}
