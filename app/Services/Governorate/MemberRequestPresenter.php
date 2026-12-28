<?php

namespace App\Services\Governorate;

use App\Enums\MemberRequestStatus;
use App\Models\MemberRequest;
use App\Services\Lookups\LookupMapCache;

/** Shapes a request for the portal: the list row, and the read-only page with the person's id number and region. */
final class MemberRequestPresenter
{
    public function __construct(private readonly LookupMapCache $lookups) {}

    /** @return array<string, mixed> */
    public function row(MemberRequest $request): array
    {
        return [
            'id' => $request->id,
            'full_name' => $request->full_name,
            'phone' => $request->phone_primary,
            'family_size' => $request->family_size,
            'status' => $request->status->value,
            'status_label' => $request->status->label(),
            'source' => $request->source->value,
            'source_label' => $request->source->label(),
            'sent' => $request->letter_id !== null,
            'created_at' => $request->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(MemberRequest $request): array
    {
        $regionId = $request->person?->region_id;

        return [
            ...$this->row($request),
            'national_id' => $request->person->national_id ?? $request->person?->national_id_raw,
            'region' => $regionId === null ? null : ($this->lookups->regions()[$regionId][0] ?? null),
            'gender_label' => $request->gender->label(),
            'birth_date' => $request->birth_date?->format('Y-m-d'),
            'marital_status_label' => $request->marital_status->label(),
            'address' => $request->address,
            'task_title' => $request->task_title,
            'housing_type_label' => $request->housing_type->label(),
            'housing_condition' => $request->housing_condition,
            'rent_amount' => $request->rent_amount,
            'rent_currency' => $request->rent_currency?->value,
            'case_description' => $request->case_description,
            'rejection_reason' => $request->rejection_reason,
            'letter_id' => $request->letter_id,
            'can_decide' => $request->letter_id === null && $request->status === MemberRequestStatus::Pending,
            'reviewed_at' => $request->reviewed_at?->toIso8601String(),
        ];
    }
}
