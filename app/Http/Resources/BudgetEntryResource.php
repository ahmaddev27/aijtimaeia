<?php

namespace App\Http\Resources;

use App\Models\GovernorateBudgetEntry;
use App\Services\Budgets\BudgetMonth;
use App\Support\BusinessTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A line of the ledger of a governorate or a fund. The sign of the amount says amount or correction.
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
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'month_label' => BudgetMonth::ofDate($this->budget_month->toDateString())->name().' '.$this->budget_month->year,
            'amount' => $this->amount,
            'is_correction' => str_starts_with($this->amount, '-'),
            'entry_date' => $this->entry_date->format('d-m-Y'),
            'note' => $this->note,
            'creator' => $this->creator?->name,
            'created_at' => $this->created_at === null ? null : BusinessTime::fromUtc($this->created_at)->format('d-m-Y H:i'),
        ];
    }
}
