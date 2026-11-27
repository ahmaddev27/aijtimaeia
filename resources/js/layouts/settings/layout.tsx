import type { PropsWithChildren, ReactNode } from 'react';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PageTabs } from '@/components/page-tabs';
import type { PageTab } from '@/components/page-tabs';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

const TABS: PageTab[] = [
    { key: 'profile', label: 'الملف الشخصي', href: toUrl(edit()) },
    { key: 'security', label: 'الأمان', href: toUrl(editSecurity()) },
    { key: 'appearance', label: 'المظهر', href: toUrl(editAppearance()) },
];

type Props = PropsWithChildren<{
    /** A page-wide notice shown right under the title, above the tabs and the two columns. */
    notice?: ReactNode;
}>;

/** The title «الإعدادات» with the three pages as tabs, like the letter settings; each page is a column of FormSections. */
export default function SettingsLayout({ children, notice }: Props) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    // When server-side rendering, we only render the layout on the client...
    if (typeof window === 'undefined') {
        return null;
    }

    const active =
        TABS.find((tab) => isCurrentOrParentUrl(tab.href ?? ''))?.key ??
        TABS[0].key;

    return (
        <PageContainer>
            <PageHeader
                title="الإعدادات"
                description="إدارة ملفك الشخصي وإعدادات حسابك"
            />
            {notice}
            <PageTabs tabs={TABS} active={active} label="أقسام الإعدادات" />
            <div className="grid items-start gap-6 lg:grid-cols-2">
                {children}
            </div>
        </PageContainer>
    );
}
