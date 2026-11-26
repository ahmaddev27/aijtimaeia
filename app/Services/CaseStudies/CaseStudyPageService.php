<?php

namespace App\Services\CaseStudies;

use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyRepository;
use Illuminate\Contracts\Config\Repository as Config;

/** What the study page shows: the study from its snapshot, and the person's earlier letters. */
class CaseStudyPageService
{
    public function __construct(
        private readonly CaseStudyRepository $studies,
        private readonly CaseStudyPresenter $presenter,
        private readonly Config $config,
    ) {}

    /** @return array<string, mixed>|null null when the study does not exist or is deleted */
    public function find(int $id): ?array
    {
        $study = $this->studies->findForShow($id);

        if ($study === null) {
            return null;
        }

        return [...$this->presenter->show($study), 'previous_letters' => $this->previousLetters($study)];
    }

    /** @return list<array<string, mixed>> the person's earlier studies, newest first */
    private function previousLetters(CaseStudy $study): array
    {
        $limit = (int) $this->config->get('letter.previous_letters_limit');

        return $this->studies->previousForPerson($study->person_id, $study->id, $limit)
            ->reverse()
            ->map($this->presenter->alertRow(...))
            ->values()
            ->all();
    }
}
