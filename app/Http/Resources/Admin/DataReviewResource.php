<?php

namespace App\Http\Resources\Admin;

use App\Models\DataReview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DataReview
 */
class DataReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => ['value' => $this->type->value, 'label' => $this->type->label()],
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'field' => $this->field,
            'field_label' => $this->field === null ? null : trans('data_reviews.fields.'.$this->field),
            'existing_value' => $this->displayValue($this->existing_value),
            'incoming_value' => $this->displayValue($this->incoming_value),
            'existing_source' => $this->existing_source?->label(),
            'incoming_source' => $this->incoming_source?->label(),
            'person' => $this->person === null ? null : ['id' => $this->person->id, 'name' => $this->person->full_name],
            'resolution' => $this->resolution,
            'resolution_note' => $this->resolution_note,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
        ];
    }
}
