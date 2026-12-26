import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { ActionIcon } from '@/components/action-icon';
import { FormField } from '@/components/form-field';
import { LtrText } from '@/components/ltr-text';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { FIELD_LIMITS } from '@/lib/field-limits';
import type { LetterValues } from './edit-payload';
import type { LetterEditProps, LetterLine, LetterSentence } from './types';

const MISSING = 'غير مسجّل';

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-1">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="break-words">{children}</dd>
        </div>
    );
}

/** What the letter takes from the record and the study: shown, never typed here. */
function PersonFacts({
    line,
    amountWords,
}: {
    line: LetterLine;
    amountWords: string | null;
}) {
    return (
        <dl className="grid gap-3 rounded-lg border p-4 sm:grid-cols-2">
            <Fact label="الاسم">{line.name}</Fact>
            <Fact label="رقم الهوية">
                <LtrText>{line.national_id || MISSING}</LtrText>
            </Fact>
            <Fact label="رقم الجوال">
                <LtrText>{line.phone || MISSING}</LtrText>
            </Fact>
            <Fact label="المبلغ">
                {line.amount_text}
                {amountWords && ` (${amountWords})`}
            </Fact>
        </dl>
    );
}

function RecordLinks({
    source,
    person,
}: Pick<LetterEditProps, 'source' | 'person'>) {
    return (
        <div className="grid gap-2">
            <p className="text-sm text-muted-foreground">
                الاسم ورقم الهوية ورقم الجوال من سجل الشخص، والمبلغ من الدراسة.
                ما ينقص منها يُطبع نقاطاً للتعبئة بالقلم.
            </p>
            <div className="flex flex-wrap gap-2">
                {source && (
                    <Button asChild variant="outline" className="min-h-11">
                        <Link href={source.url}>
                            <ActionIcon name="view" />
                            {source.label}
                        </Link>
                    </Button>
                )}
                {person && (
                    <Button asChild variant="outline" className="min-h-11">
                        <Link href={person.url}>
                            <ActionIcon name="edit" />
                            استكمال بيانات الشخص
                        </Link>
                    </Button>
                )}
            </div>
            {person && (
                <p className="text-sm text-muted-foreground">
                    بعد حفظها في سجل الشخص تظهر هنا وفي الطباعة.
                </p>
            )}
        </div>
    );
}

/** The text of the letter between the printed words around it. */
function ReasonField({
    sentence,
    value,
    error,
    onChange,
}: {
    sentence: LetterSentence;
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <div className="grid gap-2">
            <p id="letter-before">{sentence.before}</p>
            <FormField
                label="تفاصيل الوضع"
                htmlFor="letter-reason"
                error={error}
                hint="اتركه فارغاً لتُطبع عبارة «الوضع التالي:» وثلاثة أسطر منقّطة للتعبئة بالقلم."
            >
                <Textarea
                    id="letter-reason"
                    aria-describedby="letter-before letter-after"
                    className="min-h-32"
                    maxLength={FIELD_LIMITS.letterReason}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                />
            </FormField>
            <p id="letter-after">{sentence.after}</p>
        </div>
    );
}

type Props = Pick<
    LetterEditProps,
    'letter' | 'sentence' | 'source' | 'person'
> & {
    line: LetterLine;
    values: LetterValues;
    errors: Record<string, string>;
    onReason: (reason: string) => void;
    onRole: (lineId: number, role: string) => void;
};

/** The one person of an individual letter: the facts, the printed text and, for a study, the role. */
export function IndividualFields({
    letter,
    sentence,
    source,
    person,
    line,
    values,
    errors,
    onReason,
    onRole,
}: Props) {
    return (
        <>
            <PersonFacts line={line} amountWords={letter.amount_words} />
            <RecordLinks source={source} person={person} />
            {sentence && (
                <ReasonField
                    sentence={sentence}
                    value={values.reason}
                    error={errors.reason}
                    onChange={onReason}
                />
            )}
            {letter.has_roles && (
                <FormField
                    label="الصفة"
                    htmlFor={`letter-role-${line.id}`}
                    error={errors[`roles.${line.id}`]}
                >
                    <Input
                        id={`letter-role-${line.id}`}
                        className="min-h-11"
                        maxLength={FIELD_LIMITS.taskTitle}
                        value={values.roles[line.id] ?? line.role}
                        onChange={(event) =>
                            onRole(line.id, event.target.value)
                        }
                    />
                </FormField>
            )}
        </>
    );
}
