<?php

namespace App\Services\CaseStudies;

use App\Enums\CaseStudySenderType;
use App\Enums\HousingType;
use App\Models\CaseStudy;

/**
 * What «صرف جديد» copies from the earlier study (#337): the study's own fields and its sending party, never its
 * number, date, snapshot, governorate or money. It also says whether the source has everything the create form
 * requires, so an imported study that lacks a field goes through the filled form instead.
 */
class RepeatedStudy
{
    /** @return array<string, mixed> the columns of the study, in the form's own value types */
    public function study(CaseStudy $source): array
    {
        $rented = $source->housing_type === HousingType::Rented;

        return [
            'task_title' => $source->task_title,
            'family_size' => $source->family_size,
            'housing_type' => $source->housing_type?->value,
            'housing_condition' => $source->housing_condition,
            'rent_amount' => $rented ? $source->rent_amount : null,
            'rent_currency' => $rented ? $source->rent_currency?->value : null,
            'case_description' => $source->case_description,
        ];
    }

    /** @return array{sender_type: string|null, sender_committee_id: int|null, sender_name: string|null} */
    public function sender(CaseStudy $source): array
    {
        return [
            'sender_type' => $source->sender_type?->value,
            'sender_committee_id' => $source->sender_committee_id,
            'sender_name' => $source->sender_name,
        ];
    }

    /** True when the source passes the create form's required fields, so the dialog can save it as it is. */
    public function isComplete(CaseStudy $source): bool
    {
        return $source->family_size !== null && $source->family_size >= 1 && $source->family_size <= 99
            && $source->housing_type !== null
            && filled($source->case_description)
            && $this->rentIsComplete($source)
            && $this->senderIsComplete($source);
    }

    private function rentIsComplete(CaseStudy $source): bool
    {
        return $source->housing_type !== HousingType::Rented
            || ($source->rent_amount !== null && $source->rent_currency !== null);
    }

    private function senderIsComplete(CaseStudy $source): bool
    {
        return match ($source->sender_type) {
            CaseStudySenderType::Committee => $source->sender_committee_id !== null,
            CaseStudySenderType::Other => filled($source->sender_name),
            null => false,
        };
    }
}
