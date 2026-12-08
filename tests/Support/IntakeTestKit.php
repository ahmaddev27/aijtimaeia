<?php

namespace Tests\Support;

use App\Models\Governorate;
use App\Models\GovernorateIntakeQuota;
use App\Models\IntakeTicket;
use App\Models\User;
use App\Support\IntakePeriod;
use Carbon\CarbonImmutable;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Fixtures shared by the intake tests: the secret, users with a permission set, quotas and tickets of the month. */
final class IntakeTestKit
{
    public const KEY = 'test-intake-ticket-key-0123456789abcdef0123456789abcdef';

    public static function useKey(): void
    {
        config(['intake.ticket_key' => self::KEY, 'intake.ticket_days' => 30]);
    }

    /** @param  list<string>  $permissions */
    public static function userWith(array $permissions, ?Governorate $governorate = null): User
    {
        foreach ($permissions as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $role = Role::findOrCreate('intake_'.md5(implode(',', $permissions)), 'web')->syncPermissions($permissions);

        return User::factory()->create(['governorate_id' => $governorate?->id])->assignRole($role);
    }

    /** A manager of every governorate. */
    public static function manager(): User
    {
        return self::userWith(['intake_tickets.manage', 'intake_tickets.set_quota', 'member_requests.all_governorates']);
    }

    /** A manager restricted to the governorate they belong to. */
    public static function scopedManager(Governorate $governorate): User
    {
        return self::userWith(['intake_tickets.manage'], $governorate);
    }

    public static function quota(Governorate $governorate, int $quota, ?CarbonImmutable $period = null): GovernorateIntakeQuota
    {
        return GovernorateIntakeQuota::query()->create([
            'governorate_id' => $governorate->id,
            'period' => IntakePeriod::toDate($period ?? IntakePeriod::current()),
            'quota' => $quota,
        ]);
    }

    /** @param  array<string, mixed>  $state */
    public static function ticket(Governorate $governorate, array $state = [], ?string $code = null): IntakeTicket
    {
        $factory = IntakeTicket::factory()->state(['governorate_id' => $governorate->id, ...$state]);

        return ($code === null ? $factory : $factory->withCode($code))->create();
    }

    /** @return list<list<mixed>> the rows of the first sheet of a streamed workbook */
    public static function sheetRows(string $xlsx): array
    {
        $path = tempnam(sys_get_temp_dir(), 'int');
        file_put_contents($path, $xlsx);
        $reader = new Reader;
        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }

        $reader->close();
        unlink($path);

        return $rows;
    }
}
