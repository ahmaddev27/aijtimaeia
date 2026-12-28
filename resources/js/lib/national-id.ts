import { toWesternDigits } from '@/lib/format';

export type IdStatus =
    | 'valid'
    | 'invalid_checksum'
    | 'invalid_format'
    | 'missing';

export const ID_STATUS_LABELS: Record<IdStatus, string> = {
    valid: 'سليمة',
    invalid_checksum: 'خانة تحقق غلط',
    invalid_format: 'صيغة غلط',
    missing: 'مفقودة',
};

const ID_PATTERN = /^\d{9}$/;
const REPEATED_DIGIT = /^(\d)\1+$/;

/** The check digit rule of the server (App\Support\NationalId): weights 1 and 2, digits of a product summed. */
export function hasValidChecksum(nineDigits: string): boolean {
    const sum = [...nineDigits].reduce((total, char, position) => {
        const product = Number(char) * (position % 2 === 0 ? 1 : 2);

        return total + (product > 9 ? product - 9 : product);
    }, 0);

    return sum % 10 === 0;
}

/** An id that lost its leading zeros in Excel, padded back to nine digits as the server's import does. */
export function paddedId(raw: string): string {
    const digits = toWesternDigits(raw).replace(/\s/g, '');

    return /^\d{1,8}$/.test(digits) ? digits.padStart(9, '0') : raw;
}

/** Computes the status of a typed id at once, so the form can warn before anything is saved. */
export function inspectNationalId(raw: string): IdStatus {
    const digits = toWesternDigits(raw).replace(/\s/g, '');

    if (digits === '') {
        return 'missing';
    }

    if (!ID_PATTERN.test(digits) || REPEATED_DIGIT.test(digits)) {
        return 'invalid_format';
    }

    return hasValidChecksum(digits) ? 'valid' : 'invalid_checksum';
}
