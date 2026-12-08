<?php

use App\Enums\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Data only (#254). Every holder of the governorate staff role becomes a governorate account, and the role keeps just
 * the two permissions the portal needs. Safe to run again: a converted account is skipped and a revoked permission
 * is not there to revoke twice. When one governorate has more than one holder, nothing at all is changed.
 */
return new class extends Migration
{
    private const KEPT = ['member_requests.view', 'member_requests.review'];

    private const REVOKED_PREFIXES = ['external_cases.'];

    private const REVOKED_NAMES = ['intake_tickets.manage', 'intake_tickets.set_quota', 'member_requests.toggle_intake'];

    public function up(): void
    {
        DB::transaction(function (): void {
            $holders = $this->holders();
            $this->assertOnePerGovernorate($holders);

            DB::table('users')->whereIn('id', array_column($holders, 'id'))->where('account_type', '!=', 'governorate')
                ->update(['account_type' => 'governorate']);

            $this->trimRolePermissions();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // The accounts stay governorate accounts: turning them back would give the old role its main-panel permissions again.
    public function down(): void {}

    /** @return list<array{id: int, governorate_id: ?int}> */
    private function holders(): array
    {
        return DB::table('users')
            ->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', RoleName::GovernorateStaff->value)
            ->where('roles.guard_name', 'web')
            ->get(['users.id', 'users.governorate_id'])
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'governorate_id' => $row->governorate_id === null ? null : (int) $row->governorate_id])
            ->all();
    }

    /** @param list<array{id: int, governorate_id: ?int}> $holders */
    private function assertOnePerGovernorate(array $holders): void
    {
        $perGovernorate = array_count_values(array_map(fn (array $holder): int => (int) $holder['governorate_id'], $holders));
        $problems = array_filter(
            $holders,
            fn (array $holder): bool => $holder['governorate_id'] === null || $perGovernorate[(int) $holder['governorate_id']] > 1,
        );

        if ($problems !== []) {
            throw new RuntimeException(
                'تعذّر تحويل موظفي المحافظات إلى حسابات محافظات: حساب بلا محافظة أو أكثر من حساب لمحافظة واحدة (أرقام الحسابات: '
                .implode(', ', array_column($problems, 'id')).'). لم يتغير شيء؛ عدّل هذه الحسابات ثم أعد التشغيل.',
            );
        }
    }

    private function trimRolePermissions(): void
    {
        $roles = Role::query()->with('permissions')->where('name', RoleName::GovernorateStaff->value)->where('guard_name', 'web')->get();

        foreach ($roles as $role) {
            $revoke = $role->permissions->filter(fn ($permission): bool => $this->isRevoked($permission->name));

            if ($revoke->isNotEmpty()) {
                $role->revokePermissionTo($revoke->all());
            }
        }
    }

    private function isRevoked(string $name): bool
    {
        if (in_array($name, self::KEPT, true)) {
            return false;
        }

        return in_array($name, self::REVOKED_NAMES, true)
            || array_filter(self::REVOKED_PREFIXES, fn (string $prefix): bool => str_starts_with($name, $prefix)) !== [];
    }
};
