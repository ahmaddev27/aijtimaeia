// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { businessTimeZone } from '@/lib/business-time-zone';

afterEach(() => {
    document.head.innerHTML = '';
});

describe('businessTimeZone', () => {
    it('reads the zone the server put in the meta tag', () => {
        document.head.innerHTML =
            '<meta name="business-timezone" content="Europe/Bucharest">';

        expect(businessTimeZone()).toBe('Europe/Bucharest');
    });

    it('falls back to UTC without the tag', () => {
        expect(businessTimeZone()).toBe('UTC');
    });
});
