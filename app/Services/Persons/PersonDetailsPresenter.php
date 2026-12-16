<?php

namespace App\Services\Persons;

use App\Enums\DataReviewType;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\SourceRecord;
use App\Services\Lookups\LookupMapCache;

/** Shapes the models of the details page into plain arrays for Inertia; lookup names come from the cached maps. */
class PersonDetailsPresenter
{
    public function __construct(private readonly LookupMapCache $lookups) {}

    /**
     * @param  array<string, int>  $openReviews  open review type value => count
     * @return array<string, mixed>
     */
    public function person(Person $person, array $openReviews = []): array
    {
        return [
            'id' => $person->id,
            'full_name' => $person->full_name,
            'other_names' => $person->other_names ?? [],
            'national_id' => $person->national_id,
            'national_id_raw' => $person->national_id === null ? $person->national_id_raw : null,
            'id_status' => ['value' => $person->id_status->value, 'label' => $person->id_status->label()],
            'needs_review' => $person->id_status->needsReview() || (bool) $person->getAttribute('has_open_review'),
            'review_reasons' => $this->reviewReasons($person, $openReviews),
            'gender' => $person->gender?->label(),
            'birth_date' => $person->birth_date?->format('d-m-Y'),
            'marital_status' => $person->marital_status?->label($person->gender),
            'address' => $person->address,
            'phone_primary' => $person->phone_primary,
            'phone_secondary' => $person->phone_secondary,
            'governorate' => $this->lookups->governorates()[$person->governorate_id] ?? null,
            'sector' => $this->lookups->sectors()[$person->sector_id][0] ?? null,
            'region' => $this->lookups->regions()[$person->region_id][0] ?? null,
            'org_task' => $this->lookups->orgTasks()[$person->org_task_id] ?? null,
            'is_verified' => $person->is_verified,
            'is_leadership' => $person->is_leadership,
            'in_allowance_list' => $person->in_allowance_list,
            'source' => $person->source->label(),
            'created_at' => $person->created_at?->format('d-m-Y H:i'),
            'updated_at' => $person->updated_at?->format('d-m-Y H:i'),
        ];
    }

    /**
     * Why the person needs review, in words: the ID status when it is not valid, then each open review type with its
     * count. Labels and counts only; the conflicting values never leave the review screen.
     *
     * @param  array<string, int>  $openReviews
     * @return list<array{type: string, label: string, count: int}>
     */
    public function reviewReasons(Person $person, array $openReviews): array
    {
        $reasons = [];

        if ($person->id_status->needsReview()) {
            $label = __('persons.review.id_status', ['status' => $person->id_status->label()]);
            $reasons[] = ['type' => 'id_status', 'label' => $label, 'count' => 1];
        }

        foreach ($openReviews as $type => $count) {
            $reasons[] = [
                'type' => (string) $type,
                'label' => DataReviewType::tryFrom((string) $type)?->label() ?? (string) $type,
                'count' => $count,
            ];
        }

        return $reasons;
    }

    /**
     * @return array<string, mixed>
     */
    public function role(PersonRole $role): array
    {
        return [
            'id' => $role->id,
            'title' => $role->title,
            'source' => $role->source->label(),
            'org_task' => $this->lookups->orgTasks()[$role->org_task_id] ?? null,
            'committee' => $this->lookups->committees()[$role->committee_id] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function source(SourceRecord $record): array
    {
        return [
            'id' => $record->id,
            'source' => $record->source->label(),
            'file' => $record->source_file,
            'sheet' => $record->sheet_name,
            'row' => $record->row_number,
            'outcome' => $record->outcome,
            'fields' => $record->raw_data ?? [],
            'at' => $record->created_at?->format('Y-m-d H:i'),
        ];
    }
}
