import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { AppAlert } from '@/components/app-alert';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form-field';
import { ListTable, Td, Th } from '@/components/list-table';
import { LtrText } from '@/components/ltr-text';
import { MobileList } from '@/components/mobile-list';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/hooks/use-confirm';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { formatDate } from '@/lib/format';
import { create, index, store } from '@/routes/governorate/letters';
import type { BreadcrumbItem } from '@/types';
import { MAX_LETTER_REQUESTS, NOTE_MAX } from './types';
import type { SendableRequest } from './types';

type Props = { requests: SendableRequest[] };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الكتب المرسلة', href: index() },
    { title: 'كتاب جديد', href: create() },
];

export default function GovernorateLettersCreate({ requests }: Props) {
    const confirm = useConfirm();
    const form = useForm<{ request_ids: number[]; note: string }>({
        request_ids: [],
        note: '',
    });
    const chosen = form.data.request_ids;
    const allChosen = requests.length > 0 && chosen.length === requests.length;
    const overLimit = chosen.length > MAX_LETTER_REQUESTS;

    const toggle = (id: number, checked: boolean) =>
        form.setData(
            'request_ids',
            checked ? [...chosen, id] : chosen.filter((other) => other !== id),
        );

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        const confirmed = await confirm({
            title: `إرسال كتاب بـ ${chosen.length} طلب إلى اللجنة؟`,
            description: 'سيُرسل الكتاب ولا يمكن تعديله بعد الإرسال',
            confirmLabel: 'إرسال للجنة',
            confirmIcon: actionIcons.confirm,
            tone: 'warning',
        });

        if (confirmed) {
            form.post(store.url());
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="كتاب جديد" />
            <PageContainer>
                <PageHeader
                    title="كتاب جديد"
                    description={`اختر الطلبات المقبولة التي لم تُرسل بعد (حتى ${MAX_LETTER_REQUESTS} طلب في الكتاب الواحد).`}
                />

                {requests.length === 0 ? (
                    <EmptyState
                        kind="none"
                        title="لا توجد طلبات مقبولة بانتظار الإرسال"
                        description="اقبل الطلبات من صفحة طلبات المساعدة أولاً، ثم عد لإنشاء الكتاب."
                    />
                ) : (
                    <form onSubmit={submit} className="flex flex-col gap-4">
                        <ListTable>
                            <thead>
                                <tr>
                                    <Th className="w-12">
                                        <Checkbox
                                            aria-label="تحديد كل الطلبات"
                                            checked={allChosen}
                                            onCheckedChange={(value) =>
                                                form.setData(
                                                    'request_ids',
                                                    value === true
                                                        ? requests.map(
                                                              (row) => row.id,
                                                          )
                                                        : [],
                                                )
                                            }
                                        />
                                    </Th>
                                    <Th className="min-w-56">الاسم</Th>
                                    <Th>الهاتف</Th>
                                    <Th>عدد أفراد الأسرة</Th>
                                    <Th>تاريخ الطلب</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {requests.map((row) => (
                                    <tr key={row.id} className="border-t">
                                        <Td>
                                            <Checkbox
                                                aria-label={`تحديد ${row.full_name}`}
                                                checked={chosen.includes(
                                                    row.id,
                                                )}
                                                onCheckedChange={(value) =>
                                                    toggle(
                                                        row.id,
                                                        value === true,
                                                    )
                                                }
                                            />
                                        </Td>
                                        <Td>{row.full_name}</Td>
                                        <Td>
                                            {row.phone ? (
                                                <LtrText>{row.phone}</LtrText>
                                            ) : (
                                                '—'
                                            )}
                                        </Td>
                                        <Td>
                                            <LtrText>
                                                {String(row.family_size)}
                                            </LtrText>
                                        </Td>
                                        <Td>
                                            <LtrText>
                                                {formatDate(row.created_at)}
                                            </LtrText>
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </ListTable>
                        <MobileList
                            items={requests}
                            renderItem={(row) => (
                                <li
                                    key={row.id}
                                    className="flex items-start gap-3 rounded-xl border p-4"
                                >
                                    <Checkbox
                                        className="mt-1 size-6"
                                        aria-label={`تحديد ${row.full_name}`}
                                        checked={chosen.includes(row.id)}
                                        onCheckedChange={(value) =>
                                            toggle(row.id, value === true)
                                        }
                                    />
                                    <div className="flex flex-col gap-1">
                                        <span className="font-bold">
                                            {row.full_name}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            عدد أفراد الأسرة:{' '}
                                            <LtrText>
                                                {String(row.family_size)}
                                            </LtrText>
                                        </span>
                                    </div>
                                </li>
                            )}
                            className="flex flex-col gap-3"
                        />

                        {(overLimit || form.errors.request_ids) && (
                            <AppAlert tone="error">
                                {form.errors.request_ids ??
                                    `لا يمكن أن يزيد الكتاب عن ${MAX_LETTER_REQUESTS} طلب.`}
                            </AppAlert>
                        )}

                        <FormField
                            label="ملاحظة للجنة (اختياري)"
                            error={form.errors.note}
                            hint={`${form.data.note.length} / ${NOTE_MAX}`}
                        >
                            {(id) => (
                                <Textarea
                                    id={id}
                                    rows={4}
                                    maxLength={NOTE_MAX}
                                    value={form.data.note}
                                    onChange={(event) =>
                                        form.setData('note', event.target.value)
                                    }
                                />
                            )}
                        </FormField>

                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="submit"
                                className="min-h-11"
                                icon={actionIcons.confirm}
                                loading={form.processing}
                                disabled={
                                    chosen.length === 0 ||
                                    overLimit ||
                                    form.processing
                                }
                            >
                                إرسال للجنة ({chosen.length})
                            </Button>
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link href={index()}>
                                    <ActionIcon name="cancel" />
                                    إلغاء
                                </Link>
                            </Button>
                        </div>
                    </form>
                )}
            </PageContainer>
        </AppLayout>
    );
}
