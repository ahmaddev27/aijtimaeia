<?php

namespace App\Services\CaseStudies;

use App\Enums\CaseStudySenderType;
use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Services\Lookups\LookupMapCache;

/**
 * What `case-studies/create?from=<id>` opens with (#337): the person as the `?person=` link prefills them, plus the
 * fields and the sending party of the earlier study. The form's own rules apply on save, so a committee that was
 * deactivated since is left empty here (the save refuses it).
 */
class CaseStudyRepeatFormService
{
    public function __construct(
        private readonly CaseStudyRepository $studies,
        private readonly CasePersonLookupService $lookup,
        private readonly RepeatedStudyFields $fields,
        private readonly CaseStudyPresenter $presenter,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * @return array{prefill: array<string, mixed>, source: array<string, mixed>}|null null when the study does not exist or is deleted
     */
    public function build(int $studyId): ?array
    {
        $source = $this->studies->findForRepeat($studyId);
        $prefill = $source === null ? null : $this->lookup->byPersonId((int) $source->person_id);

        if ($source === null || $prefill === null) {
            return null;
        }

        return [
            'prefill' => $prefill,
            'source' => [
                'id' => $source->getKey(),
                'number' => $this->presenter->number($source),
                'study' => $this->formStrings($this->fields->study($source)),
                'sender' => $this->formStrings($this->sender($source)),
            ],
        ];
    }

    /** @return array{sender_type: string|null, sender_committee_id: int|null, sender_name: string|null} */
    private function sender(CaseStudy $source): array
    {
        $sender = $this->fields->sender($source);
        $inactive = $source->sender_type === CaseStudySenderType::Committee
            && ! isset($this->lookups->activeCommittees()[$source->sender_committee_id]);

        return $inactive ? [...$sender, 'sender_committee_id' => null] : $sender;
    }

    /**
     * The form keeps every value as text, an empty one as an empty string.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private function formStrings(array $values): array
    {
        return array_map(fn (mixed $value): string => $value === null ? '' : (string) $value, $values);
    }
}
