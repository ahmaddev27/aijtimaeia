import { PageTabs } from '@/components/page-tabs';

export type LookupTab = { value: string; label: string };

type Props = {
    tabs: LookupTab[];
    active: string;
    hrefFor: (type: string) => string;
};

/** The five lookup tables as links, so every tab is a normal page load with its own URL. */
export function LookupTabs({ tabs, active, hrefFor }: Props) {
    return (
        <PageTabs
            label="الجداول المرجعية"
            active={active}
            tabs={tabs.map((tab) => ({
                key: tab.value,
                label: tab.label,
                href: hrefFor(tab.value),
            }))}
        />
    );
}
