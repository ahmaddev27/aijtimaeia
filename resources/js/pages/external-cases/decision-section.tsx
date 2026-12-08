import { useForm } from '@inertiajs/react';
import { Gavel } from 'lucide-react';
import type { FormEvent } from 'react';
import { DetailSection } from '@/components/detail-section';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { actionIcons } from '@/lib/action-icons';
import { decision } from '@/routes/external-cases';

type Choice = 'approved' | 'declined';

type Props = {
    id: number;
    /** The status value now: the button of the decision already taken is not offered again. */
    status: string;
    note: string | null;
};

const CHOICES: {
    value: Choice;
    label: string;
    current: string;
    icon: typeof actionIcons.confirm;
}[] = [
    {
        value: 'approved',
        label: 'اعتماد',
        current: 'governorate_approved',
        icon: actionIcons.confirm,
    },
    {
        value: 'declined',
        label: 'عدم اعتماد',
        current: 'governorate_declined',
        icon: actionIcons.reject,
    },
];

/** The governorate's decision: approve, or decline with a mandatory reason. Shown only while the request is in no batch. */
export function DecisionSection({ id, status, note }: Props) {
    const form = useForm<{ decision: Choice | ''; note: string }>({
        decision: '',
        note: note ?? '',
    });
    const declining = form.data.decision === 'declined';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(decision.url(id), { preserveScroll: true });
    };

    return (
        <DetailSection
            title="قرار المحافظة"
            icon={Gavel}
            className="lg:col-span-2"
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <div
                    role="group"
                    aria-label="قرار المحافظة"
                    className="flex flex-wrap gap-2"
                >
                    {CHOICES.filter((choice) => choice.current !== status).map(
                        (choice) => (
                            <Button
                                key={choice.value}
                                type="button"
                                icon={choice.icon}
                                aria-pressed={
                                    form.data.decision === choice.value
                                }
                                variant={
                                    form.data.decision === choice.value
                                        ? 'default'
                                        : 'outline'
                                }
                                className="min-h-11"
                                onClick={() =>
                                    form.setData('decision', choice.value)
                                }
                            >
                                {choice.label}
                            </Button>
                        ),
                    )}
                </div>
                {form.errors.decision && (
                    <p role="alert" className="text-sm text-destructive">
                        {form.errors.decision}
                    </p>
                )}
                {declining && (
                    <FormField
                        label="سبب عدم الاعتماد"
                        htmlFor="decision-note"
                        hint="يُحفظ السبب في سجل التدقيق، فلا تكتب فيه بيانات شخصية كالهوية أو رقم الهاتف."
                        error={form.errors.note}
                        required
                    >
                        <Textarea
                            id="decision-note"
                            maxLength={500}
                            rows={3}
                            value={form.data.note}
                            onChange={(event) =>
                                form.setData('note', event.target.value)
                            }
                        />
                    </FormField>
                )}
                <div>
                    <Button
                        type="submit"
                        className="min-h-11"
                        icon={actionIcons.save}
                        disabled={form.data.decision === '' || form.processing}
                    >
                        حفظ القرار
                    </Button>
                </div>
            </form>
        </DetailSection>
    );
}
