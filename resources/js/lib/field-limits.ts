/**
 * Character limits of the server's validation rules (`PersonWriteRequest`, `StoreCaseStudyRequest`,
 * `CaseStudyFieldRules`), so a field stops at the limit instead of coming back with a server error.
 * `field-limits.test.ts` fails when a number here drifts from the PHP rule.
 */
export const FIELD_LIMITS = {
    fullName: 190,
    roleTitle: 190,
    address: 255,
    /** The registry `national_id` column; the case-study lookup accepts up to 40. */
    nationalId: 20,
    caseStudyNationalId: 40,
    phone: 20,
    caseStudyPhone: 30,
    taskTitle: 255,
    housingCondition: 255,
    caseDescription: 5000,
    /** The text typed on a letter: a description and the introduction the system adds to it. */
    letterReason: 5100,
    senderName: 150,
    /** `max:99999999` on the outgoing number. */
    outgoingNumber: 8,
} as const;
