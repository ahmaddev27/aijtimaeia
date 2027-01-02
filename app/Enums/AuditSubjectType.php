<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;
use App\Models\BudgetFund;
use App\Models\CaseStudyImport;
use App\Models\Committee;
use App\Models\Correspondence;
use App\Models\DataReview;
use App\Models\DocumentSequence;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use App\Models\GovernorateIntakeQuota;
use App\Models\ImportRun;
use App\Models\IntakeTicket;
use App\Models\Martyr;
use App\Models\MemberRequest;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\Region;
use App\Models\SavedList;
use App\Models\Sector;
use App\Models\Setting;
use App\Models\User;
use Spatie\Permission\Models\Role;

/** The object types the audit screen can filter on; the value is the short key sent in the URL. */
enum AuditSubjectType: string implements HasArabicLabel
{
    case Person = 'person';
    case CaseStudy = 'case_study';
    case Correspondence = 'correspondence';
    case CaseStudyImport = 'case_study_import';
    case ExternalCase = 'external_case';
    case ExternalCaseBatch = 'external_case_batch';
    case ExternalPerson = 'external_person';
    case User = 'user';
    case ImportRun = 'import_run';
    case DataReview = 'data_review';
    case Governorate = 'governorate';
    case Sector = 'sector';
    case Region = 'region';
    case OrgTask = 'org_task';
    case Committee = 'committee';
    case Role = 'role';
    case Setting = 'setting';
    case DocumentSequence = 'document_sequence';
    case IntakeTicket = 'intake_ticket';
    case IntakeQuota = 'intake_quota';
    case MemberRequest = 'member_request';
    case BudgetEntry = 'budget_entry';
    case BudgetFund = 'budget_fund';
    case SavedList = 'saved_list';
    case Martyr = 'martyr';

    public function label(): string
    {
        return match ($this) {
            self::Person => 'شخص',
            self::CaseStudy => 'دراسة حالة',
            self::Correspondence => 'مراسلة',
            self::CaseStudyImport => 'استيراد دراسات حالة',
            self::ExternalCase => 'حالة إنسانية',
            self::ExternalCaseBatch => 'كشف الحالات الإنسانية',
            self::ExternalPerson => 'صاحب حالة إنسانية',
            self::User => 'مستخدم',
            self::ImportRun => 'تشغيلة استيراد',
            self::DataReview => 'مراجعة بيانات',
            self::Governorate => 'محافظة',
            self::Sector => 'قاطع',
            self::Region => 'منطقة',
            self::OrgTask => 'مهمة',
            self::Committee => 'لجنة',
            self::Role => 'دور',
            self::Setting => 'إعداد',
            self::DocumentSequence => 'عدّاد الصادر',
            self::IntakeTicket => 'تذكرة طلب',
            self::IntakeQuota => 'حصة شهرية',
            self::MemberRequest => 'طلب عضو',
            self::BudgetEntry => 'حركة موازنة',
            self::BudgetFund => 'صندوق موازنة',
            self::SavedList => 'كشف محفوظ',
            self::Martyr => 'سجل شهيد',
        };
    }

    /** The class stored in `activity_log.subject_type`. */
    public function modelClass(): string
    {
        return match ($this) {
            self::Person => Person::class,
            self::CaseStudy => 'App\Models\CaseStudy',
            self::Correspondence => Correspondence::class,
            self::CaseStudyImport => CaseStudyImport::class,
            self::ExternalCase => ExternalCase::class,
            self::ExternalCaseBatch => ExternalCaseBatch::class,
            self::ExternalPerson => ExternalPerson::class,
            self::User => User::class,
            self::ImportRun => ImportRun::class,
            self::DataReview => DataReview::class,
            self::Governorate => Governorate::class,
            self::Sector => Sector::class,
            self::Region => Region::class,
            self::OrgTask => OrgTask::class,
            self::Committee => Committee::class,
            self::Role => Role::class,
            self::Setting => Setting::class,
            self::DocumentSequence => DocumentSequence::class,
            self::IntakeTicket => IntakeTicket::class,
            self::IntakeQuota => GovernorateIntakeQuota::class,
            self::MemberRequest => MemberRequest::class,
            self::BudgetEntry => GovernorateBudgetEntry::class,
            self::BudgetFund => BudgetFund::class,
            self::SavedList => SavedList::class,
            self::Martyr => Martyr::class,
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
