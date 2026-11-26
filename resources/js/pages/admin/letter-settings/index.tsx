import { Form, Head } from '@inertiajs/react';
import {
    FormActions,
    FormField,
    FormSection,
} from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { actionIcons } from '@/lib/action-icons';
import { dashboard } from '@/routes';
import {
    edit,
    nextNumber,
    update,
} from '@/routes/admin/letter-settings';
import {
    destroy as destroyHeaderImage,
    store as storeHeaderImage,
} from '@/routes/admin/letter-settings/header-image';
import type { BreadcrumbItem } from '@/types';

type Props = {
    settings: {
        recipient_name: string;
        recipient_title: string;
        signatory_name: string;
        header_mode: 'blank' | 'image';
        paper_size: 'A4' | 'A5';
        max_pdf_rows: number;
    };
    has_header_image: boolean;
    next_number: { year: number; next: number };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'الرئيسية', href: dashboard() },
    { title: 'إعدادات الكتاب', href: edit() },
];

const selectClass = 'h-11 md:h-10 rounded-md border bg-background px-3 text-sm';

export default function LetterSettings({
    settings,
    has_header_image: hasHeaderImage,
    next_number: nextNumberInfo,
}: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="إعدادات الكتاب" />

            <div className="max-w-2xl space-y-8 p-4">
                <PageHeader
                    title="إعدادات الكتاب"
                    description="تُطبَّق على الدراسات الجديدة فقط، ولا تتغير الكتب التي أُنشئت سابقاً."
                />

                <Form {...update.form()} className="grid gap-6">
                    {({ errors, processing, recentlySuccessful }) => (
                        <>
                            <FormSection title="بيانات الكتاب">
                                <div className="grid gap-4">
                                    <FormField
                                        label="اسم المرسل إليه"
                                        htmlFor="recipient_name"
                                        error={errors.recipient_name}
                                        required
                                    >
                                        <Input
                                            id="recipient_name"
                                            name="recipient_name"
                                            defaultValue={settings.recipient_name}
                                            maxLength={150}
                                            required
                                        />
                                    </FormField>
                                    <FormField
                                        label="صفة المرسل إليه"
                                        htmlFor="recipient_title"
                                        error={errors.recipient_title}
                                    >
                                        <Input
                                            id="recipient_title"
                                            name="recipient_title"
                                            defaultValue={settings.recipient_title}
                                            maxLength={150}
                                        />
                                    </FormField>
                                    <FormField
                                        label="اسم الموقّع"
                                        htmlFor="signatory_name"
                                        error={errors.signatory_name}
                                        required
                                    >
                                        <Input
                                            id="signatory_name"
                                            name="signatory_name"
                                            defaultValue={settings.signatory_name}
                                            maxLength={150}
                                            required
                                        />
                                    </FormField>
                                    <FormField
                                        label="الترويسة"
                                        htmlFor="header_mode"
                                        error={errors.header_mode}
                                        hint={
                                            hasHeaderImage
                                                ? 'توجد صورة ترويسة مرفوعة.'
                                                : 'ارفع صورة الترويسة أدناه لاستخدام الترويسة بصورة.'
                                        }
                                    >
                                        <select
                                            id="header_mode"
                                            name="header_mode"
                                            className={selectClass}
                                            defaultValue={settings.header_mode}
                                        >
                                            <option value="blank">
                                                ورقة بيضاء (ترويسة مطبوعة مسبقاً)
                                            </option>
                                            <option value="image">صورة الترويسة</option>
                                        </select>
                                    </FormField>
                                    <FormField
                                        label="حجم الورق"
                                        htmlFor="paper_size"
                                        error={errors.paper_size}
                                    >
                                        <select
                                            id="paper_size"
                                            name="paper_size"
                                            className={selectClass}
                                            defaultValue={settings.paper_size}
                                        >
                                            <option value="A4">A4</option>
                                            <option value="A5">A5</option>
                                        </select>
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
                                            type="number"
                                            inputMode="numeric"
                                            min={100}
                                            max={5000}
                                            defaultValue={settings.max_pdf_rows}
                                            required
                                        />
                                    </FormField>
                                </div>
                            </FormSection>
                            <FormActions>
                                <Button
                                    icon={actionIcons.save}
                                    loading={processing}
                                >
                                    حفظ الإعدادات
                                </Button>
                                {recentlySuccessful && (
                                    <span className="text-sm text-muted-foreground">
                                        تم الحفظ.
                                    </span>
                                )}
                            </FormActions>
                        </>
                    )}
                </Form>

                <section className="space-y-4 border-t pt-6">
                    <h2 className="text-lg font-semibold">صورة الترويسة</h2>
                    <Form
                        {...storeHeaderImage.form()}
                        className="space-y-4"
                        resetOnSuccess
                    >
                        {({ errors, processing }) => (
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
                                <Button
                                    icon={actionIcons.upload}
                                    loading={processing}
                                >
                                    رفع الصورة
                                </Button>
                            </>
                        )}
                    </Form>
                    {hasHeaderImage && (
                        <Form {...destroyHeaderImage.form()}>
                            {({ processing }) => (
                                <Button
                                    variant="soft-destructive"
                                    icon={actionIcons.delete}
                                    loading={processing}
                                >
                                    حذف الصورة والعودة إلى الورقة البيضاء
                                </Button>
                            )}
                        </Form>
                    )}
                </section>

                <section className="space-y-4 border-t pt-6">
                    <h2 className="text-lg font-semibold">
                        رقم الصادر التالي
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        رقم الدراسة القادمة لسنة {nextNumberInfo.year} هو{' '}
                        <strong>{nextNumberInfo.next}</strong>. يمكن رفع الرقم
                        فقط، ولا يمكن إنقاصه ولا استخدام رقم سبق استخدامه.
                    </p>
                    <Form {...nextNumber.form()} className="space-y-4">
                        {({ errors, processing, recentlySuccessful }) => (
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
                                <div className="flex items-center gap-3">
                                    <Button
                                        icon={actionIcons.save}
                                        loading={processing}
                                    >
                                        ضبط الرقم
                                    </Button>
                                    {recentlySuccessful && (
                                        <span className="text-sm text-muted-foreground">
                                            تم الضبط.
                                        </span>
                                    )}
                                </div>
                            </>
                        )}
                    </Form>
                </section>
            </div>
        </AppLayout>
    );
}
