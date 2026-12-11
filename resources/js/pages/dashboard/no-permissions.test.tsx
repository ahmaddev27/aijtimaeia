// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import '@/test/dom';
import { NoPermissions } from './no-permissions';

afterEach(cleanup);

describe('NoPermissions', () => {
    it('tells the user the account has no permissions and who to contact', () => {
        render(<NoPermissions />);

        expect(screen.getByText('حسابك لا يملك صلاحيات بعد')).toBeTruthy();
        expect(screen.getByText(/تواصل مع مدير النظام/)).toBeTruthy();
    });
});
