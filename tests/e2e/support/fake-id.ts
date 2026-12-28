/** Luhn-style check of the nine-digit national id (a port of App\Support\NationalId::hasValidChecksum). */
export function hasValidChecksum(nineDigits: string): boolean {
    if (!/^\d{9}$/.test(nineDigits)) {
        return false;
    }

    const sum = [...nineDigits].reduce((total, char, position) => {
        const product = Number(char) * (position % 2 === 0 ? 1 : 2);

        return total + (product > 9 ? product - 9 : product);
    }, 0);

    return sum % 10 === 0;
}

/** A fresh fake id with a correct check digit, built at run time so no literal id is ever written (like FakeNationalId). */
export function fakeNationalId(): string {
    const body = Array.from({ length: 8 }, () =>
        Math.floor(Math.random() * 10),
    ).join('');

    for (let check = 0; check < 10; check++) {
        const id = `${body}${check}`;

        if (hasValidChecksum(id) && new Set(id).size > 1) {
            return id;
        }
    }

    return fakeNationalId();
}

/** A fresh fake id whose check digit is off, as an id copied from an old card can be. */
export function fakeNationalIdWithWrongDigit(): string {
    const id = fakeNationalId();

    return `${id.slice(0, 8)}${(Number(id[8]) + 1) % 10}`;
}
