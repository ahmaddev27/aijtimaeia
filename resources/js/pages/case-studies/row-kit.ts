import type { ActionRow, RowActionKit } from '@/components/row-actions';
import { edit, letter, show } from '@/routes/case-studies';
import { pdf } from '@/routes/correspondences';
import { letterBlockedReason } from './selection';
import type { SelectableRow } from './selection';

/** A row of the studies list as its icons read it: the selection rules and the icon rules in one row. */
export type StudyActionRow = SelectableRow & ActionRow;

/** The words and places of the studies list's row icons; the icons themselves are shared with the humanitarian list. */
export const studyRowKit: RowActionKit<StudyActionRow> = {
    labels: {
        print: (number) => `طباعة دراسة الحالة ${number}`,
        send: (number) => `إرسال مراسلة للدراسة ${number}`,
        printLetter: (number) => `طباعة مراسلة الدراسة ${number}`,
        edit: (number) => `تعديل دراسة الحالة ${number}`,
        delete: (number) => `حذف دراسة الحالة ${number}`,
    },
    links: {
        print: (id) => letter(id).url,
        edit: (id) => edit(id).url,
        disburse: (id) => show.url(id, { query: { send: 1 } }),
        letterPdf: (letterId) => pdf(letterId).url,
    },
    askBlocked: (row) => letterBlockedReason(row),
    // Edit follows the server's rule (CaseStudyStatus::isEditable): every study but a rejected one.
    changeable: (row) => row.status.value !== 'rejected',
    // Delete takes any status; a disbursed study also needs the permission to revert a disbursement (CaseStudyPolicy::delete).
    deletable: (row, rules) =>
        row.status.value !== 'disbursed' || rules.canDeleteDisbursed === true,
};
