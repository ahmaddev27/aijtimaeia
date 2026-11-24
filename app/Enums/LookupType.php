<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;
use App\Models\Committee;
use App\Models\Governorate;
use App\Models\OrgTask;
use App\Models\Region;
use App\Models\Sector;
use Illuminate\Database\Eloquent\Model;

/** The five lookup tables; also the `type` of lookup_aliases and the `field` of lookup_unresolved reviews. */
enum LookupType: string implements HasArabicLabel
{
    case Governorate = 'governorate';
    case Sector = 'sector';
    case Region = 'region';
    case OrgTask = 'org_task';
    case Committee = 'committee';

    public function label(): string
    {
        return match ($this) {
            self::Governorate => 'المحافظات',
            self::Sector => 'القواطع',
            self::Region => 'المناطق',
            self::OrgTask => 'المهام',
            self::Committee => 'اللجان',
        };
    }

    public function singularLabel(): string
    {
        return match ($this) {
            self::Governorate => 'محافظة',
            self::Sector => 'قاطع',
            self::Region => 'منطقة',
            self::OrgTask => 'مهمة',
            self::Committee => 'لجنة',
        };
    }

    /** @return class-string<Model> */
    public function modelClass(): string
    {
        return match ($this) {
            self::Governorate => Governorate::class,
            self::Sector => Sector::class,
            self::Region => Region::class,
            self::OrgTask => OrgTask::class,
            self::Committee => Committee::class,
        };
    }

    public function table(): string
    {
        return match ($this) {
            self::Governorate => 'governorates',
            self::Sector => 'sectors',
            self::Region => 'regions',
            self::OrgTask => 'org_tasks',
            self::Committee => 'committees',
        };
    }

    /** The type this one hangs under (its parent), if any. */
    public function parent(): ?self
    {
        return match ($this) {
            self::Sector => self::Governorate,
            self::Region => self::Sector,
            default => null,
        };
    }

    public function child(): ?self
    {
        return match ($this) {
            self::Governorate => self::Sector,
            self::Sector => self::Region,
            default => null,
        };
    }

    public function parentColumn(): ?string
    {
        return match ($this) {
            self::Sector => 'governorate_id',
            self::Region => 'sector_id',
            default => null,
        };
    }

    /** The column of `persons` that holds this lookup, if any. */
    public function personColumn(): ?string
    {
        return match ($this) {
            self::Governorate => 'governorate_id',
            self::Sector => 'sector_id',
            self::Region => 'region_id',
            self::OrgTask => 'org_task_id',
            self::Committee => null,
        };
    }

    /** The column of `person_roles` that holds this lookup, if any. */
    public function roleColumn(): ?string
    {
        return match ($this) {
            self::OrgTask => 'org_task_id',
            self::Committee => 'committee_id',
            default => null,
        };
    }

    public function maxLength(): int
    {
        return match ($this) {
            self::Governorate, self::Sector => 100,
            self::Region, self::Committee => 150,
            self::OrgTask => 190,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
