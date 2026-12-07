<?php

namespace App\Http\Resources\Admin;

use App\Enums\IntakeTicketDisplayStatus;
use App\Models\IntakeTicket;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row of the ticket list. It never carries the number: the number is fetched on demand by the audited reveal route.
 *
 * @mixin IntakeTicket
 */
class IntakeTicketResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $status = IntakeTicketDisplayStatus::of($this->status, $this->expires_at, CarbonImmutable::now());

        return [
            'id' => $this->id,
            'governorate_id' => $this->governorate_id,
            'status' => ['value' => $status->value, 'label' => $status->label()],
            'expires_at' => $this->display($this->expires_at),
            'used_at' => $this->display($this->used_at),
            'revoked_at' => $this->display($this->revoked_at),
            'failed_attempts' => $this->failed_attempts,
            'note' => $this->note,
        ];
    }

    private function display(?CarbonInterface $moment): ?string
    {
        return $moment === null ? null : BusinessTime::fromUtc($moment)->format('d-m-Y H:i');
    }
}
