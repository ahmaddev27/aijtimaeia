import { AppAlert } from '@/components/app-alert';

/** Shown instead of an empty page to an account that holds no permission yet. */
export function NoPermissions() {
    return (
        <AppAlert tone="info" title="حسابك لا يملك صلاحيات بعد">
            لم تُمنح هذا الحساب أي صلاحية حتى الآن، فلا تظهر له أقسام. تواصل مع
            مدير النظام ليمنحك الصلاحيات المناسبة.
        </AppAlert>
    );
}
