import { Head, router } from '@inertiajs/react';
import { FormField } from '@/components/form-field';
import { OptionSelect } from '@/components/option-select';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { useBusy } from '@/hooks/use-busy';
import AppLayout from '@/layouts/app-layout';
import { home } from '@/routes/governorate';
import { index as lettersIndex } from '@/routes/governorate/letters';
import { index as requestsIndex } from '@/routes/governorate/member-requests';
import type { BreadcrumbItem } from '@/types';
import { BudgetCard, Count, Grid, Money, Section, Stat } from './home-parts';
import type { HomeProps } from './home-types';

const TITLE = 'الرئيسية';

const breadcrumbs: BreadcrumbItem[] = [{ title: TITLE, href: home() }];

type Query = { year: number; month: number };

function MonthPicker({
    props,
    disabled,
    onChange,
}: {
    props: HomeProps;
    disabled: boolean;
    onChange: (query: Query) => void;
}) {
    const { period, options } = props;
    const current: Query = { year: period.year, month: period.month };

    return (
        <div
            role="group"
            aria-label="الشهر المعروض"
            className="grid gap-4 sm:max-w-md sm:grid-cols-2"
        >
            <FormField label="الشهر" htmlFor="home-month">
                <OptionSelect
                    id="home-month"
                    label="الشهر"
                    value={String(period.month)}
                    disabled={disabled}
                    emptyLabel={null}
                    options={options.months.map((m) => ({
                        value: String(m.value),
                        label: m.label,
                    }))}
                    onValueChange={(value) =>
                        onChange({ ...current, month: Number(value) })
                    }
                />
            </FormField>
            <FormField label="السنة" htmlFor="home-year">
                <OptionSelect
                    id="home-year"
                    label="السنة"
                    value={String(period.year)}
                    disabled={disabled}
                    emptyLabel={null}
                    options={options.years.map((y) => ({
                        value: String(y),
                        label: String(y),
                    }))}
                    onValueChange={(value) =>
                        onChange({ ...current, year: Number(value) })
                    }
                />
            </FormField>
        </div>
    );
}

function RequestsSection({ props }: { props: HomeProps }) {
    const { requests, period, links } = props;
    const open = (query: Record<string, string>) =>
        links.requests
            ? requestsIndex.url({
                  query: {
                      ...query,
                      date_from: period.from,
                      date_to: period.to,
                  },
              })
            : undefined;

    return (
        <Section title="الطلبات">
            <Grid>
                <Stat
                    title="طلبات الرابط"
                    value={<Count value={requests.link.total} />}
                    href={open({ source: 'link' })}
                />
                <Stat
                    title="بانتظار المراجعة"
                    value={<Count value={requests.link.pending} />}
                    href={open({ source: 'link', status: 'pending' })}
                />
                <Stat
                    title="مقبولة"
                    value={<Count value={requests.link.approved} />}
                    href={open({ source: 'link', status: 'approved' })}
                />
                <Stat
                    title="مرفوضة"
                    value={<Count value={requests.link.rejected} />}
                    href={open({ source: 'link', status: 'rejected' })}
                />
                <Stat
                    title="مضافة يدوياً"
                    value={<Count value={requests.manual} />}
                    href={open({ source: 'manual' })}
                />
                <Stat
                    title="مضافة بالاستيراد"
                    value={<Count value={requests.import} />}
                    href={open({ source: 'import' })}
                />
            </Grid>
        </Section>
    );
}

function LettersSection({ props }: { props: HomeProps }) {
    const href = props.links.letters ? lettersIndex.url() : undefined;

    return (
        <Section title="الكتب المرسلة للجنة">
            <Grid>
                <Stat
                    title="عدد الكتب"
                    value={<Count value={props.letters.letters} />}
                    href={href}
                />
                <Stat
                    title="عدد الطلبات فيها"
                    value={<Count value={props.letters.requests} />}
                    href={href}
                />
            </Grid>
        </Section>
    );
}

function CommitteeSection({ props }: { props: HomeProps }) {
    const { committee } = props;

    return (
        <Section title="عند اللجنة" note={props.notes.committee}>
            <Grid>
                <Stat
                    title="قيد الانتظار"
                    value={<Count value={committee.pending} />}
                    hint="من طلبات كتب هذا الشهر"
                />
                <Stat
                    title="تم الصرف"
                    value={<Count value={committee.disbursed} />}
                />
                <Stat
                    title="مرفوضة"
                    value={<Count value={committee.rejected} />}
                />
                {committee.disbursed_amounts.map((paid) => (
                    <Stat
                        key={paid.currency}
                        title={`المصروف بال${paid.label} من كتب هذا الشهر`}
                        value={
                            <Money amount={paid.amount} label={paid.label} />
                        }
                    />
                ))}
            </Grid>
        </Section>
    );
}

export default function GovernorateHome(props: HomeProps) {
    const { busy, handlers } = useBusy();
    const { period } = props;

    const visit = (query: Query) =>
        router.get(home.url(), query, {
            preserveState: true,
            preserveScroll: true,
            ...handlers,
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={TITLE} />
            <PageContainer>
                <PageHeader
                    title={TITLE}
                    description={`أرقام شهر ${period.name} ${period.year} لمحافظتك.`}
                />
                <MonthPicker
                    props={props}
                    disabled={busy}
                    onChange={visit}
                />
                <RequestsSection props={props} />
                <LettersSection props={props} />
                <CommitteeSection props={props} />
                <Section title="الموازنة">
                    <div className="grid gap-3 md:grid-cols-2">
                        {props.budget.map((line) => (
                            <BudgetCard key={line.currency} line={line} />
                        ))}
                    </div>
                </Section>
            </PageContainer>
        </AppLayout>
    );
}
