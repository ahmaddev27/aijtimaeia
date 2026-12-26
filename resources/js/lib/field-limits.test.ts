import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { FIELD_LIMITS } from './field-limits';

const php = (file: string) =>
    readFileSync(resolve(process.cwd(), file), 'utf8');

/** The `max:` of the rule written as `'key' => [..., 'max:N']`. */
function maxOf(source: string, key: string): number {
    const line = source
        .split('\n')
        .find((row) => row.includes(`'${key}' =>`) && row.includes("'max:"));
    const match = line?.match(/'max:(\d+)'/);

    if (!match) {
        throw new Error(`no max rule for ${key}`);
    }

    return Number(match[1]);
}

describe('FIELD_LIMITS', () => {
    const person = php('app/Http/Requests/Persons/PersonWriteRequest.php');
    const fields = php('app/Services/CaseStudies/CaseStudyFieldRules.php');
    const letter = php(
        'app/Http/Requests/Admin/LetterSettings/NextOutgoingNumberRequest.php',
    );

    it('matches the person rules', () => {
        expect(FIELD_LIMITS.fullName).toBe(maxOf(person, 'full_name'));
        expect(FIELD_LIMITS.address).toBe(maxOf(person, 'address'));
        expect(FIELD_LIMITS.nationalId).toBe(maxOf(person, 'national_id'));
        expect(FIELD_LIMITS.phone).toBe(maxOf(person, 'phone_primary'));
        expect(FIELD_LIMITS.phone).toBe(maxOf(person, 'phone_secondary'));
    });

    it('matches the case-study rules', () => {
        expect(FIELD_LIMITS.fullName).toBe(maxOf(fields, 'full_name'));
        expect(FIELD_LIMITS.address).toBe(maxOf(fields, 'address'));
        expect(FIELD_LIMITS.caseStudyNationalId).toBe(
            maxOf(fields, 'national_id'),
        );
        expect(FIELD_LIMITS.caseStudyPhone).toBe(maxOf(fields, 'phone_primary'));
        expect(FIELD_LIMITS.taskTitle).toBe(maxOf(fields, 'task_title'));
        expect(FIELD_LIMITS.housingCondition).toBe(
            maxOf(fields, 'housing_condition'),
        );
        expect(FIELD_LIMITS.caseDescription).toBe(
            maxOf(fields, 'case_description'),
        );
        expect(FIELD_LIMITS.senderName).toBe(maxOf(fields, 'sender_name'));
    });

    it('matches the rules of a letter edit', () => {
        const edit = php(
            'app/Http/Requests/Correspondences/UpdateCorrespondenceRequest.php',
        );

        expect(FIELD_LIMITS.letterReason).toBe(maxOf(edit, 'reason'));
        expect(FIELD_LIMITS.taskTitle).toBe(maxOf(edit, 'roles.*'));
    });

    it('holds the outgoing number to the digits of its maximum', () => {
        expect(letter).toContain("'max:99999999'");
        expect(FIELD_LIMITS.outgoingNumber).toBe(String(99999999).length);
    });
});
