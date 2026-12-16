import { Form, Head, router, usePage } from '@inertiajs/react';
import { ImageIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ComponentRef, ReactNode } from 'react';
import { AppAlert } from '@/components/app-alert';
import {
    FormActions,
    FormField,
    FormGrid,
    FormSection,
} from '@/components/form-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PageTabs, tabId, tabPanelId } from '@/components/page-tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useConfirm } from '@/hooks/use-confirm';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import {
    firstInvalidTab,
    initialLetterTab,
    LETTER_TABS,
    tabsWithErrors,
} from '@/lib/letter-settings-tabs';
import type { LetterTabKey } from '@/lib/letter-settings-tabs';
import { dashboard } from '@/routes';
import { edit, nextNumber, update } from '@/routes/admin/letter-settings';
import {
    destroy as destroyHeaderImage,
    store as storeHeaderImage,
} from '@/routes/admin/letter-settings/header-image';
import type { BreadcrumbItem } from '@/types';

type Props = {
    settings: {
        signatory_name: string;
        recipient_name: string;
        recipient_title: string;
        second_signatory_name: string;
        second_signatory_title: string;
        header_mode: 'blank' | 'image';
        paper_size: 'A4' | 'A5';
        max_pdf_rows: number;
    };
    /** False while the stored recipient is empty or still the default: no correspondence can be made. */
    recipient_set: boolean;
    has_header_image: boolean;
    next_number: { year: number; next: number };
};

type Errors = Record<string, string | undefined>;

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'إعدادات الكتاب', href: edit() },
];

const FORM_ID = 'letter-settings-form';
const KEEP_STATE = { preserveState: true };
const ID_PREFIX = 'letter';

function HeaderImagePreview({ present }: { present: boolean }) {
    return (
        <div className="flex min-h-32 flex-col items-center justify-center gap-2 rounded-lg border border-dashed bg-muted/30 p-4 text-center text-sm text-muted-foreground">
            <ImageIcon className="size-8" aria-hidden="true" />
            <p>
                {present
                    ? 'توجد صورة ترويسة مرفوعة وتُستخدم عند اختيار «صورة الترويسة».'
                    : 'لم تُرفع صورة ترويسة بعد.'}
            </p>
        </div>
    );
}

function Panel({
    tab,
    active,
    children,
}: {
    tab: LetterTabKey;
    active: LetterTabKey;
    children: ReactNode;
}) {
    return (
        <div
            role="tabpanel"
            id={tabPanelId(ID_PREFIX, tab)}
            aria-labelledby={tabId(ID_PREFIX, tab)}
            hidden={tab !== active}
            className="grid items-start gap-6 lg:grid-cols-2"
        >
            {children}
        </div>
    );
}

// The tab lives in the URL (?tab=) so a reload or a shared link opens the same tab; no new request is made.
function useLetterTab(errors: Errors, pageUrl: string) {
    const [tab, setTabState] = useState<LetterTabKey>(() =>
        initialLetterTab(new URL(pageUrl, 'http://localhost').search, errors),
    );
    const invalidKey = [...tabsWithErrors(errors)].sort().join(',');

    // A failed save keeps the page mounted, so move to the first tab with an error (state adjusted during render).
    const [seenInvalid, setSeenInvalid] = useState(invalidKey);

    if (seenInvalid !== invalidKey) {
        setSeenInvalid(invalidKey);

        const first = firstInvalidTab(errors);

        if (first) {
            setTabState(first);
        }
    }

    // A redirect after a save drops ?tab=; put it back so the URL matches the open tab.
    useEffect(() => {
        const url = new URL(pageUrl, 'http://localhost');

        if (url.searchParams.get('tab') !== tab) {
            url.searchParams.set('tab', tab);
            router.replace({
                url: url.pathname + url.search,
                preserveScroll: true,
                preserveState: true,
            });
        }
    }, [tab, pageUrl]);

    return [tab, (key: string) => setTabState(key as LetterTabKey)] as const;
}

export default function LetterSettings({
    settings,
    recipient_set: recipientSet,
    has_header_image: hasHeaderImage,
    next_number: nextNumberInfo,
}: Props) {
    const page = usePage();
    const confirm = useConfirm();
    const nextNumberForm = useRef<ComponentRef<typeof Form>>(null);
    const errors = page.props.errors as Errors;
    const [tab, setTab] = useLetterTab(errors, page.url);
    const invalid = tabsWithErrors(errors);
    const tabs = LETTER_TABS.map((item) => ({
        ...item,
        invalid: invalid.has(item.key),
    }));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="إعدادات الكتاب" />

            <PageContainer>
                <PageHeader
                    title="إعدادات الكتاب"
                    description="تُطبَّق على كل الكتب عند تنزيلها، بما فيها الكتب السابقة."
                />

                <PageTabs
                    tabs={tabs}
                    active={tab}
                    label="أقسام إعدادات الكتاب"
                    onChange={setTab}
                    idPrefix={ID_PREFIX}
                />

                {/* Every tab's fields belong to the one save form below through the `form` attribute, so one save sends them all. */}
                <Panel tab="signatory" active={tab}>
                    <FormSection
                        title="الموقّع"
                        description="الاسم الذي يظهر في ختام الكتاب."
                    >
                        <FormGrid>
                            <FormField
                                label="اسم الموقّع"
                                htmlFor="signatory_name"
                                error={errors.signatory_name}
                                required
                            >
                                <Input
                                    id="signatory_name"
                                    name="signatory_name"
                                    form={FORM_ID}
                                    defaultValue={settings.signatory_name}
                                    maxLength={150}
                                    required
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>
                </Panel>

                <Panel tab="correspondence" active={tab}>
                    <FormSection
                        title="المرسل إليه في المراسلة"
                        description="يُطبع في المراسلة فقط، ولا يظهر في كتاب دراسة الحالة."
                    >
                        {!recipientSet && (
                            <AppAlert
                                tone="warning"
                                title="المرسل إليه غير محدد بعد"
                            >
                                القيمة الظاهرة أدناه افتراضية وليست محفوظة. لا
                                يمكن إنشاء أي مراسلة قبل كتابة اسم المرسل إليه
                                وحفظه.
                            </AppAlert>
                        )}
                        <FormGrid>
                            <FormField
                                label="اسم المرسل إليه في المراسلة"
                                htmlFor="recipient_name"
                                error={errors.recipient_name}
                                required
                            >
                                <Input
                                    id="recipient_name"
                                    name="recipient_name"
                                    form={FORM_ID}
                                    defaultValue={settings.recipient_name}
                                    maxLength={150}
                                    required
                                />
                            </FormField>
                            <FormField
                                label="مسمى المرسل إليه"
                                htmlFor="recipient_title"
                                error={errors.recipient_title}
                            >
                                <Input
                                    id="recipient_title"
                                    name="recipient_title"
                                    form={FORM_ID}
                                    defaultValue={settings.recipient_title}
                                    maxLength={150}
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>
                    <FormSection
                        title="الموقّع الثاني (اختياري)"
                        description="الموقّع الأول هو اسم الموقّع بمسمى «أمين سر لجنة الشؤون الاجتماعية». اترك الاسم فارغاً لتوقيع واحد."
                    >
                        <FormGrid>
                            <FormField
                                label="اسم الموقّع الثاني"
                                htmlFor="second_signatory_name"
                                error={errors.second_signatory_name}
                            >
                                <Input
                                    id="second_signatory_name"
                                    name="second_signatory_name"
                                    form={FORM_ID}
                                    defaultValue={
                                        settings.second_signatory_name
                                    }
                                    maxLength={150}
                                />
                            </FormField>
                            <FormField
                                label="مسمى الموقّع الثاني"
                                htmlFor="second_signatory_title"
                                error={errors.second_signatory_title}
                            >
                                <Input
                                    id="second_signatory_title"
                                    name="second_signatory_title"
                                    form={FORM_ID}
                                    defaultValue={
                                        settings.second_signatory_title
                                    }
                                    maxLength={150}
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>
                </Panel>

                <Panel tab="paper" active={tab}>
                    <FormSection
                        title="الورق والترويسة"
                        description="شكل الورقة وحجمها وعدد صفوف ملف PDF."
                    >
                        <FormGrid>
                            <FormField
                                label="الترويسة"
                                htmlFor="header_mode"
                                error={errors.header_mode}
                                hint={
                                    hasHeaderImage
                                        ? 'توجد صورة ترويسة مرفوعة. اختر الورقة البيضاء إذا كنت تطبع على ورق مُروَّس.'
                                        : 'ارفع صورة الترويسة أدناه فتُطبع في كل الكتب تلقائياً.'
                                }
                                wide
                            >
                                <Select
                                    // An upload or a removal changes the mode on the server; the key makes the list follow it.
                                    key={settings.header_mode}
                                    name="header_mode"
                                    form={FORM_ID}
                                    defaultValue={settings.header_mode}
                                >
                                    <SelectTrigger id="header_mode">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="blank">
                                            ورقة بيضاء (ترويسة مطبوعة مسبقاً)
                                        </SelectItem>
                                        <SelectItem value="image">
                                            صورة الترويسة
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField
                                label="حجم الورق"
                                htmlFor="paper_size"
                                error={errors.paper_size}
                            >
                                <Select
                                    name="paper_size"
                                    form={FORM_ID}
                                    defaultValue={settings.paper_size}
                                >
                                    <SelectTrigger id="paper_size">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="A4">A4</SelectItem>
                                        <SelectItem value="A5">A5</SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField
                                label="الحد الأقصى لصفوف ملف PDF"
                                htmlFor="max_pdf_rows"
                                error={errors.max_pdf_rows}
                                hint="من 100 إلى 5000."
                                required
                            >
                                <Input
                                    id="max_pdf_rows"
                                    name="max_pdf_rows"
                                    form={FORM_ID}
                                    type="number"
                                    inputMode="numeric"
                                    min={100}
                                    max={5000}
                                    defaultValue={settings.max_pdf_rows}
                                    required
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>

                    <FormSection
                        title="صورة الترويسة"
                        description="تُطبع في كل الكتب فور رفعها. تُرفع وتُحذف بشكل مستقل عن زر حفظ الإعدادات."
                    >
                        {/* preserveState: the unsaved edits of the main form sit in uncontrolled fields; a remount would bring back the saved values. */}
                        <HeaderImagePreview present={hasHeaderImage} />
                        <Form
                            {...storeHeaderImage.form()}
                            options={KEEP_STATE}
                            className="grid gap-4"
                            resetOnSuccess
                        >
                            {({ processing }) => (
                                <>
                                    <FormField
                                        label="ملف PNG أو JPG (حتى 1 ميغابايت)"
                                        htmlFor="image"
                                        error={errors.image}
                                        required
                                    >
                                        <Input
                                            id="image"
                                            name="image"
                                            type="file"
                                            accept="image/png,image/jpeg"
                                            required
                                        />
                                    </FormField>
                                    <FormActions>
                                        <Button
                                            icon={actionIcons.upload}
                                            loading={processing}
                                        >
                                            رفع الصورة
                                        </Button>
                                    </FormActions>
                                </>
                            )}
                        </Form>
                        {hasHeaderImage && (
                            <Form
                                {...destroyHeaderImage.form()}
                                options={KEEP_STATE}
                            >
                                {({ processing, submit }) => (
                                    <Button
                                        type="button"
                                        icon={actionIcons.delete}
                                        variant="secondary"
                                        loading={processing}
                                        onClick={async () => {
                                            if (
                                                await confirm({
                                                    title: 'حذف صورة الترويسة',
                                                    description:
                                                        'ستُحذف الصورة وتعود الرسائل إلى الورقة البيضاء. يمكنك رفع صورة جديدة لاحقاً.',
                                                    confirmLabel: 'حذف الصورة',
                                                    tone: 'destructive',
                                                })
                                            ) {
                                                submit();
                                            }
                                        }}
                                    >
                                        حذف الصورة والعودة إلى الورقة البيضاء
                                    </Button>
                                )}
                            </Form>
                        )}
                    </FormSection>
                </Panel>

                <Panel tab="number" active={tab}>
                    <FormSection
                        title="رقم الصادر التالي"
                        description={`رقم الدراسة القادمة لسنة ${nextNumberInfo.year} هو ${nextNumberInfo.next}. يمكن رفع الرقم فقط، ولا يمكن إنقاصه ولا استخدام رقم سبق استخدامه.`}
                    >
                        <Form
                            {...nextNumber.form()}
                            ref={nextNumberForm}
                            options={KEEP_STATE}
                            className="grid gap-4"
                            onSubmitCapture={(event) => {
                                // Capture phase: Enter and the button both stop here until the user agrees.
                                event.preventDefault();
                                event.stopPropagation();
                                void confirm({
                                    title: 'رفع رقم الصادر التالي؟',
                                    description:
                                        'لا يمكن إنقاص الرقم بعد رفعه، ولن يُستخدم أي رقم أقل منه مرة أخرى.',
                                    confirmLabel: 'رفع الرقم',
                                    tone: 'warning',
                                }).then((ok) => {
                                    if (ok) {
                                        nextNumberForm.current?.submit();
                                    }
                                });
                            }}
                        >
                            {({ processing, recentlySuccessful }) => (
                                <>
                                    <FormField
                                        label="رقم الصادر التالي"
                                        htmlFor="next_number"
                                        error={errors.next_number}
                                        required
                                    >
                                        <Input
                                            id="next_number"
                                            name="next_number"
                                            inputMode="numeric"
                                            dir="ltr"
                                            className="text-start"
                                            required
                                        />
                                    </FormField>
                                    <FormActions>
                                        {recentlySuccessful && (
                                            <span className="text-sm text-muted-foreground">
                                                تم الضبط.
                                            </span>
                                        )}
                                        <Button
                                            icon={actionIcons.apply}
                                            loading={processing}
                                        >
                                            ضبط الرقم
                                        </Button>
                                    </FormActions>
                                </>
                            )}
                        </Form>
                    </FormSection>
                </Panel>

                {/* noValidate: a required field in a hidden tab would block the submit without a message; the server validates and the tab shows a dot. */}
                <Form {...update.form()} id={FORM_ID} noValidate>
                    {({ processing, recentlySuccessful }) => (
                        <FormActions sticky>
                            {recentlySuccessful && (
                                <span className="text-sm text-muted-foreground">
                                    تم الحفظ.
                                </span>
                            )}
                            <Button
                                icon={actionIcons.save}
                                loading={processing}
                            >
                                حفظ الإعدادات
                            </Button>
                        </FormActions>
                    )}
                </Form>
            </PageContainer>
        </AppLayout>
    );
}
