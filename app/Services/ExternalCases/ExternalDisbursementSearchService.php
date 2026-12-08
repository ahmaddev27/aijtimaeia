<?php

namespace App\Services\ExternalCases;

use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Support\OutgoingNumberInput;

/**
 * The approval-screen box for the humanitarian section: the case's own outgoing number («15» for the current year or
 * «15/2026»), nothing else. A case of a governorate the user does not reach is simply not found, so the search never
 * confirms that another governorate's number exists.
 */
class ExternalDisbursementSearchService
{
    public function __construct(
        private readonly ExternalCaseRepository $cases,
        private readonly ExternalDisbursementCardService $cards,
    ) {}

    /**
     * The props of the approval screen, in the shape the structure section answers with.
     *
     * @return array{number: string, kind: string, searched: bool, overview: null, card: array<string, mixed>|null, results: null}
     */
    public function screen(string $input, User $viewer): array
    {
        $searched = trim($input) !== '';
        $parsed = OutgoingNumberInput::parse($input);
        $case = $parsed === null ? null : $this->cases->findVisibleByOutgoingNumber($viewer, $parsed->number, $parsed->year);

        return [
            'number' => $input,
            'kind' => $searched ? 'outgoing_number' : 'none',
            'searched' => $searched,
            'overview' => null,
            'card' => $case === null ? null : $this->cards->build($case, $viewer),
            'results' => null,
        ];
    }
}
