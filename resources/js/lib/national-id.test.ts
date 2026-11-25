import { describe, expect, it } from 'vitest';
import { hasValidChecksum, inspectNationalId } from '@/lib/national-id';

// Built at run time so no id literal is committed.
function withChecksum(prefix: string): string {
    for (let check = 0; check < 10; check++) {
        if (hasValidChecksum(`${prefix}${check}`)) {
            return `${prefix}${check}`;
        }
    }

    throw new Error('no check digit');
}

describe('inspectNationalId', () => {
    const valid = withChecksum('12345678');

    it('accepts nine digits with a correct check digit', () => {
        expect(inspectNationalId(valid)).toBe('valid');
    });

    it('accepts Arabic-Indic digits and spaces', () => {
        const indic = valid.replace(/\d/g, (digit) =>
            String.fromCharCode(0x0660 + Number(digit)),
        );

        expect(inspectNationalId(` ${indic} `)).toBe('valid');
    });

    it('flags a wrong check digit', () => {
        const wrong = `${valid.slice(0, 8)}${(Number(valid[8]) + 1) % 10}`;

        expect(inspectNationalId(wrong)).toBe('invalid_checksum');
    });

    it('flags a wrong length, letters and a repeated digit', () => {
        expect(inspectNationalId('12345')).toBe('invalid_format');
        expect(inspectNationalId('111111111')).toBe('invalid_format');
        expect(inspectNationalId('12ab45678')).toBe('invalid_format');
    });

    it('reports an empty field as missing', () => {
        expect(inspectNationalId('  ')).toBe('missing');
    });
});
