<?php

namespace App\Services\Intake;

use App\Enums\AuditLogName;
use App\Models\GovernorateIntakeQuota;
use App\Models\User;
use App\Repositories\Contracts\IntakeQuotaRepository;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Services\Audit\AuditLogger;
use App\Support\IntakePeriod;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The monthly number of tickets a governorate may have (FR-INT-02). */
class IntakeQuotaService
{
    public function __construct(
        private readonly IntakeQuotaRepository $quotas,
        private readonly IntakeTicketRepository $tickets,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Sets the quota of a month. It cannot drop below the tickets already generated for that month, revoked ones
     * included: a revoked ticket stays counted so revoking never opens a way around the quota.
     *
     * @throws ValidationException
     * @throws AuthorizationException a governorate the actor does not reach
     */
    public function set(User $actor, int $governorateId, CarbonImmutable $period, int $quota): GovernorateIntakeQuota
    {
        IntakeAccess::authorize($actor, $governorateId);
        IntakePeriod::isPlannable($period) || throw ValidationException::withMessages(['period' => __('intake.errors.period_not_plannable')]);

        return DB::transaction(function () use ($actor, $governorateId, $period, $quota): GovernorateIntakeQuota {
            $date = IntakePeriod::toDate($period);
            $previous = $this->quotas->lockFor($governorateId, $date);
            $oldQuota = $previous?->quota;
            $generated = $this->tickets->countGenerated($governorateId, $date);

            $quota >= $generated || throw ValidationException::withMessages([
                'quota' => __('intake.errors.quota_below_generated', ['generated' => $generated]),
            ]);

            $saved = $this->quotas->save($governorateId, $date, $quota, (int) $actor->getKey());
            $this->record($saved, $oldQuota, $quota, $date);

            return $saved;
        });
    }

    private function record(GovernorateIntakeQuota $saved, ?int $oldQuota, int $quota, string $date): void
    {
        if ($oldQuota === null) {
            $this->audit->created(AuditLogName::Intake, $saved, ['governorate_id' => $saved->governorate_id, 'period' => $date, 'quota' => $quota]);

            return;
        }

        $this->audit->updated(AuditLogName::Intake, $saved, ['quota' => $oldQuota], ['quota' => $quota]);
    }
}
