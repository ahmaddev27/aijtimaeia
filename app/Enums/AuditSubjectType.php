<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;
use App\Models\DataReview;
use App\Models\ImportRun;
use App\Models\Person;
use App\Models\User;

/** The object types the audit screen can filter on; the value is the short key sent in the URL. */
enum AuditSubjectType: string implements HasArabicLabel
{
    case Person = 'person';
    case CaseStudy = 'case_study';
    case User = 'user';
    case ImportRun = 'import_run';
    case DataReview = 'data_review';

    public function label(): string
    {
        return match ($this) {
            self::Person => 'شخص',
            self::CaseStudy => 'دراسة حالة',
            self::User => 'مستخدم',
            self::ImportRun => 'تشغيلة استيراد',
            self::DataReview => 'مراجعة بيانات',
        };
    }

    /** The class stored in `activity_log.subject_type`. */
    public function modelClass(): string
    {
        return match ($this) {
            self::Person => Person::class,
            self::CaseStudy => 'App\Models\CaseStudy',
            self::User => User::class,
            self::ImportRun => ImportRun::class,
            self::DataReview => DataReview::class,
        };
    }

    public static function fromModelClass(?string $class): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->modelClass() === $class) {
                return $case;
            }
        }

        return null;
    }
}
