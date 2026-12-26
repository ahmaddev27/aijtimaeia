<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetCheckNote;

/**
 * The answer for every row, from what the finder knows. It reads nothing. A row that is not safe to answer asks the
 * user: a person who was paid never reads as «لم يستلم» unasked, and nobody reads as paid because a namesake was.
 */
final class SheetRowResolver
{
    public function __construct(
        private readonly SheetIdResolver $ids,
        private readonly SheetNameResolver $names,
        private readonly SheetChoiceResolver $choices,
        private readonly SheetCandidateMatcher $candidates,
        private readonly SheetGuardResolver $guard,
        private readonly SheetReceiptMatcher $receipts,
    ) {}

    /**
     * @param  list<SheetRow>  $rows  in the order of the file
     * @param  array<int, array{ref: string, token: string}>  $choices  by Excel row
     * @return list<SheetRowResult>
     */
    public function resolve(array $rows, SheetPeople $people, array $choices): array
    {
        $duplicates = new SheetDuplicateResolver($this->candidates, $this->guard);
        $drafts = [];
        foreach ($rows as $row) {
            $draft = $this->decide($row, $people);
            $duplicates->question($draft, $people);
            $this->choices->apply($draft, $choices[$row->row] ?? null);
            $draft->seal();
            $duplicates->claim($draft);
            $drafts[] = $draft;
        }

        return array_map(function (SheetDraftEntity $draft) use ($duplicates): SheetRowResult {
            $duplicates->label($draft);
            $this->receipts->check($draft);

            return $draft->toResult();
        }, $drafts);
    }

    /** By the ID when somebody holds it, else by the name. */
    private function decide(SheetRow $row, SheetPeople $people): SheetDraftEntity
    {
        $draft = new SheetDraftEntity($row);
        if ($row->idState === SheetRow::ID_PADDED) {
            $draft->note(SheetCheckNote::IdPadded);
        }

        // A hidden person who was never paid is as good as unknown: nothing about them can matter.
        $holders = $row->id === null ? [] : array_values(array_filter(
            $people->holders($row->id),
            fn (SheetKnownEntity $known): bool => $known->entity->offerable || $known->entity->paid(),
        ));

        if ($holders === []) {
            $this->names->resolve($draft, $people);
        } else {
            $this->ids->resolve($draft, $holders, $people);
        }

        $draft->seal();

        return $draft;
    }
}
