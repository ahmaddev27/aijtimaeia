<?php

namespace App\Services\ExternalCases;

use App\Models\ExternalCase;
use App\Repositories\Contracts\ExternalPersonRepository;
use App\Services\Correspondences\ExternalCaseLetterStateService;
use App\Services\Lookups\LookupMapCache;

/**
 * Shapes a page, or a chunk of an export, of requests into the rows the list shows. Names come from the cached
 * governorate map and one `whereIn` for the people of the whole chunk, never a JOIN or a query per row.
 */
class ExternalCaseListRows
{
    public function __construct(
        private readonly ExternalPersonRepository $persons,
        private readonly ExternalCasePresenter $presenter,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * @param  array<int, ExternalCase>  $cases
     * @return list<array<string, mixed>>
     */
    public function present(array $cases): array
    {
        $names = $this->persons->namesByIds(array_values(array_unique(array_map(fn (ExternalCase $c): int => $c->external_person_id, $cases))));
        $governorates = $this->lookups->governorates();

        return array_map(fn (ExternalCase $case): array => [
            'id' => $case->id,
            'number' => $this->presenter->number($case),
            'person_name' => $names[$case->external_person_id] ?? null,
            'governorate' => $governorates[$case->governorate_id] ?? null,
            'letter_date' => $this->presenter->date($case->letter_date),
            'amount' => $case->amount,
            'currency' => $case->currency?->value,
            'currency_label' => $case->currency?->label(),
            'status' => ['value' => $case->status->value, 'label' => $case->status->label()],
            'created_at' => $this->presenter->dateTime($case->created_at),
            // Whatever the status: a rejected case keeps its batch, and the delete dialog warns about it.
            'in_batch' => $case->batch_id !== null,
            // The server's own rule for edit: approved and in no batch (delete takes any status).
            'editable' => $case->isEditable(),
            // Only the letter icon reads it: a letter needs the person's gender.
            'gender_known' => ExternalCaseLetterStateService::hasGender((array) $case->person_snapshot),
        ], array_values($cases));
    }
}
