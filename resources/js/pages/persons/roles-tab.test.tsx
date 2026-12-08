// @vitest-environment jsdom
import '@/test/dom';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { RolesTab } from '@/pages/persons/roles-tab';
import type { PersonRole } from '@/pages/persons/roles-tab';
import { inertia, resetInertia, setPageProps } from '@/test/inertia';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

const ROLES: PersonRole[] = [
    {
        id: 3,
        title: 'عضو',
        source: 'هيئة قيادة الساحة',
        org_task: null,
        committee: 'لجنة اختبار',
    },
];

const COMMITTEES = [{ id: 5, name: 'لجنة اختبار' }];

function setup(canManage: boolean, errors: Record<string, string> = {}) {
    setPageProps({ errors });

    return render(
        <RolesTab
            personId={7}
            roles={ROLES}
            committees={COMMITTEES}
            canManage={canManage}
        />,
    );
}

beforeEach(resetInertia);
afterEach(cleanup);

describe('RolesTab', () => {
    it('hides the add and delete buttons without persons.update', () => {
        setup(false);

        expect(screen.getByText('عضو')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'إضافة دور' })).toBeNull();
        expect(screen.queryByRole('button', { name: /حذف/ })).toBeNull();
    });

    it('posts the new role with its title', () => {
        setup(true);

        fireEvent.click(screen.getByRole('button', { name: 'إضافة دور' }));
        fireEvent.change(screen.getByLabelText(/المسمى التنظيمي/), {
            target: { value: 'أمين سر' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'حفظ' }));

        expect(inertia.router.post).toHaveBeenCalledTimes(1);
        const [url, data] = inertia.router.post.mock.calls[0];

        expect(url).toContain('/persons/7/roles');
        expect(data).toEqual({ title: 'أمين سر', committee_id: null });
    });

    it('shows the server error under the title', () => {
        setup(true, { title: 'هذا الدور مسجل لهذا الشخص من قبل.' });

        fireEvent.click(screen.getByRole('button', { name: 'إضافة دور' }));
        expect(
            screen.queryByText('هذا الدور مسجل لهذا الشخص من قبل.'),
        ).toBeNull();
        fireEvent.change(screen.getByLabelText(/المسمى التنظيمي/), {
            target: { value: 'أمين سر' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'حفظ' }));

        expect(
            screen.getByText('هذا الدور مسجل لهذا الشخص من قبل.'),
        ).toBeTruthy();
    });

    it('empties the title when the dialog is cancelled and reopened', () => {
        setup(true);

        fireEvent.click(screen.getByRole('button', { name: 'إضافة دور' }));
        fireEvent.change(screen.getByLabelText(/المسمى التنظيمي/), {
            target: { value: 'نص مؤقت' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'إلغاء' }));
        fireEvent.click(screen.getByRole('button', { name: 'إضافة دور' }));

        expect(
            (screen.getByLabelText(/المسمى التنظيمي/) as HTMLInputElement)
                .value,
        ).toBe('');
    });

    it('asks before it deletes and deletes only on confirm', () => {
        setup(true);

        fireEvent.click(screen.getByRole('button', { name: /حذف الدور/ }));
        expect(inertia.router.delete).not.toHaveBeenCalled();

        fireEvent.click(screen.getByRole('button', { name: 'حذف' }));

        expect(inertia.router.delete).toHaveBeenCalledTimes(1);
        expect(inertia.router.delete.mock.calls[0][0]).toContain(
            '/persons/7/roles/3',
        );
    });

    it('does not delete when the confirmation is cancelled', () => {
        setup(true);

        fireEvent.click(screen.getByRole('button', { name: /حذف الدور/ }));
        fireEvent.click(screen.getByRole('button', { name: 'إلغاء' }));

        expect(inertia.router.delete).not.toHaveBeenCalled();
    });
});
