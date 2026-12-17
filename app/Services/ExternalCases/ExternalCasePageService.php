<?php

namespace App\Services\ExternalCases;

use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\Correspondences\ExternalCaseLetterStateService;
use Illuminate\Contracts\Config\Repository as Config;

/** What the request page shows: the request from its snapshot and the person's other requests the user may reach. */
class ExternalCasePageService
{
    public function __construct(
        private readonly ExternalCaseRepository $cases,
        private readonly ExternalCasePresenter $presenter,
        private readonly Config $config,
        private readonly ExternalCaseLetterStateService $letters,
    ) {}

    /** @return array{case: array<string, mixed>, previous_cases: list<array<string, mixed>>, correspondence: array<string, mixed>|null} */
    public function show(ExternalCase $case, User $user): array
    {
        $case->load(['batch:id,batch_number,batch_year', 'creator:id,name', 'disburser:id,name', 'rejecter:id,name']);
        $limit = (int) $this->config->get('letter.previous_letters_limit');

        return [
            'case' => $this->presenter->show($case),
            'correspondence' => $this->letters->build($case, $user),
            'previous_cases' => $this->cases->ofPerson($case->external_person_id, $case->id, $limit, $user)
                ->map($this->presenter->alertRow(...))->values()->all(),
        ];
    }
}
