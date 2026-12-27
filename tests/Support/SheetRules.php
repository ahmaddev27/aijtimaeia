<?php

namespace Tests\Support;

use App\Enums\SheetCheckNote;
use App\Services\SheetCheck\SheetEntity;
use App\Services\SheetCheck\SheetKnownEntity;
use App\Services\SheetCheck\SheetPeople;
use App\Services\SheetCheck\SheetReceipt;
use App\Services\SheetCheck\SheetRow;
use App\Services\SheetCheck\SheetRowResolver;
use App\Services\SheetCheck\SheetRowResult;
use App\Support\ArabicNormalizer;

/** Hand-built people and rows for the rules of the sheet check: nothing is read, so the rules alone decide. */
final class SheetRules
{
    public const ID = '900000001'; // @fake-pii

    /** @param  array<string, mixed>  $state */
    public static function person(int $id, string $name, bool $paid = false, array $state = []): SheetKnownEntity
    {
        $receipts = $paid ? [new SheetReceipt(SheetReceipt::STUDY, $id, "{$id}/2026", '2026-03-05', '100.00', 'USD')] : [];
        $entity = new SheetEntity(
            $state['ref'] ?? "p:{$id}",
            $name,
            $state['nationalId'] ?? null,
            $state['governorate'] ?? null,
            $id,
            deleted: $state['deleted'] ?? false,
            receipts: $state['receipts'] ?? $receipts,
            pending: $state['pending'] ?? false,
            hiddenReceipt: $state['hidden'] ?? false,
            offerable: $state['offerable'] ?? true,
        );
        $keys = fn (array $names): array => array_map(ArabicNormalizer::forSearch(...), $names);

        return new SheetKnownEntity($entity, $keys([$name, ...($state['others'] ?? [])]), $keys($state['frozen'] ?? []));
    }

    /** @param  array<string, mixed>  $state */
    public static function row(int $row, ?string $name, ?string $id = null, array $state = []): SheetRow
    {
        return new SheetRow(
            $row,
            null,
            $name,
            ArabicNormalizer::forSearch($name),
            $id,
            $id,
            $state['idState'] ?? ($id === null ? SheetRow::ID_NONE : SheetRow::ID_VALID),
            $state['governorate'] ?? null,
            $state['amount'] ?? null,
            $state['currency'] ?? null,
            $state['date'] ?? null,
            phoneText: $state['phoneText'] ?? null,
            taskText: $state['taskText'] ?? null,
            dateText: $state['dateText'] ?? null,
            governorateText: $state['governorateText'] ?? null,
            sectorText: $state['sectorText'] ?? null,
            regionText: $state['regionText'] ?? null,
            phoneSecondaryText: $state['phoneSecondaryText'] ?? null,
            nameCut: $state['nameCut'] ?? false,
        );
    }

    /**
     * Every person is related to every name of the rows and of each other, so the rules alone decide who matters.
     *
     * @param  list<SheetRow>  $rows
     * @param  list<SheetKnownEntity>  $known
     * @param  array<string, list<string>>  $holders  an ID => refs
     * @param  array<string, list<string>>  $frozenIds  an ID => refs
     * @param  array<string, int>  $more  a name => near people left out
     */
    public static function people(array $rows, array $known, array $holders = [], array $frozenIds = [], array $more = []): SheetPeople
    {
        $byRef = [];
        foreach ($known as $person) {
            $byRef[$person->entity->ref] = $person;
        }

        $keys = [
            ...array_map(fn (SheetRow $row): string => $row->key, $rows),
            ...array_map(fn (SheetKnownEntity $person): string => $person->current(), $known),
        ];
        $related = array_fill_keys(array_filter($keys), array_keys($byRef));

        return new SheetPeople($byRef, $related, $holders, $frozenIds, $more);
    }

    /**
     * @param  list<SheetRow>  $rows
     * @param  list<SheetKnownEntity>  $known
     * @param  array<string, list<string>>  $holders  an ID => refs
     * @param  array<string, list<string>>  $frozenIds  an ID => refs
     * @param  array<int, array{ref: string, token: string}>  $choices
     * @return list<SheetRowResult>
     */
    public static function resolve(array $rows, array $known, array $holders = [], array $frozenIds = [], array $choices = []): array
    {
        return app(SheetRowResolver::class)->resolve($rows, self::people($rows, $known, $holders, $frozenIds), $choices);
    }

    /** @return list<SheetCheckNote> */
    public static function notes(SheetRowResult $result): array
    {
        return array_map(fn (array $note): SheetCheckNote => $note['note'], $result->notes);
    }

    /** @return list<string> */
    public static function refs(SheetRowResult $result): array
    {
        return array_map(fn (array $candidate): string => $candidate['entity']->ref, $result->candidates);
    }

    /**
     * @param  list<SheetRowResult>  $results
     * @return list<int|null> for each row, the row it repeats
     */
    public static function repeats(array $results): array
    {
        return array_map(fn (SheetRowResult $result): ?int => $result->duplicateOf, $results);
    }
}
