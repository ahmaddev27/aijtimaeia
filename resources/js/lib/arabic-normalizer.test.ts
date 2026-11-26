import { describe, expect, it } from 'vitest';
import { normalizeArabic } from '@/lib/arabic-normalizer';

/** The same cases as tests/Unit/Support/ArabicNormalizerTest.php (forSearch). */
const cases: [string, string][] = [
    ['  محمد   أحمد ', 'محمد احمد'],
    ['م\u064Fح\u064Eم\u064E\u0651د', 'محمد'],
    ['عل\u0650ي\u0651', 'علي'],
    ['مح\u0640\u0640\u0640مد', 'محمد'],
    ['إبراهيم', 'ابراهيم'],
    ['ابراهيم', 'ابراهيم'],
    ['آمنة', 'امنه'],
    ['فاطمة', 'فاطمه'],
    ['موسى', 'موسي'],
    ['مرأة', 'مراه'],
    ['مراة', 'مراه'],
    ['مؤمن', 'مومن'],
    ['مومن', 'مومن'],
    ['هيئة', 'هييه'],
    ['شيء', 'شي'],
    ['عبد الرحمن', 'عبدالرحمن'],
    ['عبد  الله محمد', 'عبدالله محمد'],
    ['عبدالله', 'عبدالله'],
    ['عبدالرحمن', 'عبدالرحمن'],
    ['عبد ربه', 'عبد ربه'],
    ['عبد ال', 'عبد ال'],
    ['أبو علي', 'ابوعلي'],
    ['أبوعلي', 'ابوعلي'],
    ['ابو', 'ابو'],
    ['أبو عبد الله', 'ابوعبدالله'],
    ['أبو عين', 'ابوعين'],
    ['أبوعين', 'ابوعين'],
    ['محمد\u200F أحمد', 'محمد احمد'],
    ['محمد\u00A0أحمد', 'محمد احمد'],
    ['محمد\u200Dأحمد', 'محمداحمد'],
    ['علي١٢', 'علي12'],
    ['علي۱۲', 'علي12'],
    ['محمد-أحمد', 'محمد احمد'],
    ['محمد (أبو علي)', 'محمد ابوعلي'],
    ['MOHAMMAD Ali', 'mohammad ali'],
    ['\uFEFB', 'لا'],
    ['ایک', 'ايك'],
    ['', ''],
    ['ابو ابو علي', 'ابوابو علي'],
];

describe('normalizeArabic', () => {
    it.each(cases)('normalizes %j to %j', (input, expected) => {
        expect(normalizeArabic(input)).toBe(expected);
    });

    it.each(cases)('is idempotent for %j', (input) => {
        const once = normalizeArabic(input);

        expect(normalizeArabic(once)).toBe(once);
    });

    it('accepts any type without throwing', () => {
        expect(normalizeArabic(null)).toBe('');
        expect(normalizeArabic(12)).toBe('12');
        expect(normalizeArabic(1.5)).toBe('1 5');
        expect(normalizeArabic(true)).toBe('');
        expect(normalizeArabic([])).toBe('');
    });
});
