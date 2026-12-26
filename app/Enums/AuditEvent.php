<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** The `event` values of the audit trail: what happened to the subject. */
enum AuditEvent: string implements HasArabicLabel
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Restored = 'restored';
    case StatusChanged = 'status_changed';
    case Viewed = 'viewed';
    case Exported = 'exported';
    case Imported = 'imported';
    case Login = 'login';
    case LoginFailed = 'login_failed';
    case Logout = 'logout';
    case Lockout = 'lockout';
    case Deactivated = 'deactivated';
    case Activated = 'activated';
    case PasswordReset = 'password_reset';
    case PasswordChanged = 'password_changed';
    // The next two are no longer written (#380); they stay so old audit rows keep their Arabic label and filter.
    case TwoFactorReset = 'two_factor_reset';
    case TwoFactorExempted = 'two_factor_exempted';
    case RolesChanged = 'roles_changed';
    case PermissionsChanged = 'permissions_changed';
    case Resolved = 'resolved';
    case Started = 'started';
    case Finished = 'finished';
    case Wiped = 'wiped';
    case Checked = 'checked';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'إنشاء',
            self::Updated => 'تعديل',
            self::Deleted => 'حذف',
            self::Restored => 'استعادة',
            self::StatusChanged => 'تغيير حالة',
            self::Viewed => 'عرض',
            self::Exported => 'تصدير',
            self::Imported => 'استيراد',
            self::Login => 'دخول',
            self::LoginFailed => 'محاولة دخول فاشلة',
            self::Logout => 'خروج',
            self::Lockout => 'قفل بعد محاولات فاشلة',
            self::Deactivated => 'تعطيل',
            self::Activated => 'تفعيل',
            self::PasswordReset => 'إعادة كلمة المرور',
            self::PasswordChanged => 'تغيير كلمة المرور',
            self::TwoFactorReset => 'إعادة المصادقة الثنائية',
            self::TwoFactorExempted => 'إعفاء من المصادقة الثنائية',
            self::RolesChanged => 'تغيير الأدوار',
            self::PermissionsChanged => 'تغيير الصلاحيات',
            self::Resolved => 'حل',
            self::Started => 'بداية',
            self::Finished => 'نهاية',
            self::Wiped => 'تفريغ سجل التدقيق',
            self::Checked => 'فحص كشف',
        };
    }
}
