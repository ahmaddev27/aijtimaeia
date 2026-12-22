import type { ActionRow, RowActionKit } from '@/components/row-actions';
import { pdf } from '@/routes/correspondences';
import { edit, letter } from '@/routes/external-cases';
import { show as showDisbursement } from '@/routes/external-disbursements';

/** A row of the humanitarian list as its icons read it. */
export type CaseActionRow = ActionRow & {
    /** The server's rule for edit: approved and in no batch. Delete takes any status. */
    editable: boolean;
    /** Why a disbursed case with no letter cannot get one (no gender), or null. */
    send_blocked?: string | null;
};

/** The words and places of the humanitarian list's row icons; the icons themselves are shared with the studies list. */
export const caseRowKit: RowActionKit<CaseActionRow> = {
    labels: {
        print: (number) => `طباعة كتاب الحالة ${number}`,
        send: (number) => `إرسال مراسلة للحالة ${number}`,
        printLetter: (number) => `طباعة مراسلة الحالة ${number}`,
        edit: (number) => `تعديل الحالة ${number}`,
        delete: (number) => `حذف الحالة ${number}`,
    },
    links: {
        print: (id) => letter(id).url,
        edit: (id) => edit(id).url,
        // A case in a batch is disbursed on its approval screen; the letter comes after.
        disburse: (id) => showDisbursement(id).url,
        letterPdf: (letterId) => pdf(letterId).url,
    },
    askBlocked: (row) => row.send_blocked ?? null,
    changeable: (row) => row.editable,
    // Delete takes any status; a disbursed case also needs the permission to revert a disbursement (ExternalCasePolicy::delete).
    deletable: (row, rules) =>
        row.status.value !== 'disbursed' || rules.canDeleteDisbursed === true,
};
