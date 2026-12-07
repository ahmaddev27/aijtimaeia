<?php

namespace App\Services\Intake;

use App\Enums\AuditLogName;
use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\GovernorateIntakeRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupMapCache;
use App\Support\GovernorateAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/** The open/closed switch of each governorate's public request link (FR-INT-08). */
class GovernorateIntakeService
{
    public function __construct(
        private readonly GovernorateIntakeRepository $governorates,
        private readonly AuditLogger $audit,
        private readonly LookupMapCache $lookups,
    ) {}

    /** @return list<array{id: int, name: string, intake_open: bool}> the governorates this user may switch */
    public function controllableBy(User $user): array
    {
        return array_values(array_filter(
            $this->governorates->active(),
            fn (array $governorate): bool => $this->mayControl($user, $governorate['id']),
        ));
    }

    /**
     * @throws AuthorizationException another governorate than the user's own, without all-governorates
     * @throws RecordNotFoundException
     */
    public function setOpen(User $user, int $governorateId, bool $open): void
    {
        $this->mayControl($user, $governorateId) || throw new AuthorizationException;

        DB::transaction(function () use ($governorateId, $open): void {
            $governorate = $this->governorates->lockById($governorateId) ?? throw new RecordNotFoundException;
            $was = (bool) $governorate->intake_open;

            $governorate->forceFill(['intake_open' => $open]);
            $this->governorates->save($governorate);
            $this->audit->updated(AuditLogName::Intake, $governorate, ['intake_open' => $was], ['intake_open' => $open]);

            DB::afterCommit(fn () => $this->lookups->forgetAll());
        });
    }

    private function mayControl(User $user, int $governorateId): bool
    {
        return $user->can(Permission::MemberRequestsToggleIntake->value)
            && GovernorateAccess::permits($user, Permission::MemberRequestsAllGovernorates, $governorateId);
    }
}
