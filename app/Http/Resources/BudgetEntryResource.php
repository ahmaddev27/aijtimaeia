<?php

namespace App\Http\Resources;

use App\Models\GovernorateBudgetEntry;
use App\Support\BusinessTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A line of a governorate's ledger. The sign of the amount says allocation or correction.
 *
 * @mixin GovernorateBudgetEntry
 */
class BudgetEntryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'currency' => $this->currency->value,
            'currency_label' => $this->currency->label(),
            'amount' => $this->amount,
            'is_correction' => str_starts_with($this->amount, '-'),
            'entry_date' => $this->entry_date->format('d-m-Y'),
            'note' => $this->note,
            'creator' => $this->creator?->name,
            'created_at' => $this->created_at === null ? null : BusinessTime::fromUtc($this->created_at)->format('d-m-Y H:i'),
        ];
    }
}
