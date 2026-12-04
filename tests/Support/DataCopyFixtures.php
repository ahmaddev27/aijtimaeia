<?php

namespace Tests\Support;

use App\Enums\Permission;
use App\Models\Committee;
use App\Models\Governorate;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Permission\Models\Permission as PermissionModel;

/** Fake registry data and a reader for the streamed workbook, shared by the data copy tests. */
final class DataCopyFixtures
{
    /** A user holding the permission, with the password confirmation still fresh. */
    public static function copier(): User
    {
        PermissionModel::findOrCreate(Permission::DataExportFull->value, 'web');

        return User::factory()->create()->givePermissionTo(Permission::DataExportFull->value);
    }

    /** @return array<string, int> the rows each table holds after seeding, deleted people left out of `persons` */
    public static function seedRegistry(): array
    {
        $governorate = Governorate::factory()->create();
        $sector = Sector::factory()->create(['governorate_id' => $governorate->id]);
        $region = Region::factory()->create(['sector_id' => $sector->id]);
        $task = OrgTask::factory()->create();
        $committee = Committee::factory()->create(['is_active' => false]);

        $people = Person::factory()->count(3)->create([
            'governorate_id' => $governorate->id, 'sector_id' => $sector->id, 'region_id' => $region->id, 'org_task_id' => $task->id,
        ]);
        PersonRole::factory()->create(['person_id' => $people[0]->id, 'committee_id' => $committee->id]);
        PersonRole::factory()->create(['person_id' => $people[1]->id]);

        $deleted = Person::factory()->create();
        PersonRole::factory()->create(['person_id' => $deleted->id]);
        $deleted->delete();

        return ['persons' => 3, 'person_roles' => 2, 'governorates' => 1, 'sectors' => 1, 'regions' => 1, 'org_tasks' => 1, 'committees' => 1];
    }

    /** @return array<string, list<list<mixed>>> every sheet's rows (the header first), by sheet name, in tab order */
    public static function readWorkbook(string $xlsx): array
    {
        $path = tempnam(sys_get_temp_dir(), 'dcp');
        file_put_contents($path, $xlsx);
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $sheets[$sheet->getName()] = array_map(fn ($row): array => $row->toArray(), iterator_to_array($sheet->getRowIterator(), false));
        }

        $reader->close();
        unlink($path);

        return $sheets;
    }
}
