import { expect, test } from '@playwright/test';
import { password, stateFile } from '../support/accounts';

const WIPE = 'تفريغ سجل التدقيق';

test.describe('wiping the audit log (super admin)', () => {
    test.use({ storageState: stateFile('super') });

    test('asks for the password, then the typed word, then leaves one wipe entry', async ({
        page,
    }) => {
        await page.goto('/admin/audit');
        await page.getByRole('button', { name: WIPE }).click();

        const dialog = page.getByRole('alertdialog');
        await expect(dialog).toContainText('لا يمكن التراجع');
        await expect(dialog.getByRole('button', { name: WIPE })).toBeDisabled();

        await dialog.getByLabel(/للتأكيد اكتب كلمة/).fill('تفريغ');
        await dialog.getByRole('button', { name: WIPE }).click();

        // The session has no fresh password yet: the server sends the user to confirm it first.
        await expect(page).toHaveURL(/confirm-password/);
        await page.locator('#password').fill(password());
        await page.getByRole('button', { name: 'تأكيد كلمة المرور' }).click();
        await expect(page).toHaveURL(/\/admin\/audit/);

        // The dialog reopens by itself; the wipe still waits for one click on its confirm button.
        const reopened = page.getByRole('alertdialog');
        await expect(reopened).toBeVisible();
        await reopened.getByLabel(/للتأكيد اكتب كلمة/).fill('تفريغ');
        await reopened.getByRole('button', { name: WIPE }).click();

        await expect(
            page.getByText(/تم تفريغ سجل التدقيق: حُذف [1-9]\d* قيد/),
        ).toBeVisible();
        // The specs of the other worker write entries of their own meanwhile; those newer than the wipe stay.
        await expect(
            page.locator('tbody tr').filter({ hasText: WIPE }),
        ).toHaveCount(1);
    });
});

test.describe('wiping the audit log without being the super admin', () => {
    test.use({ storageState: stateFile('manager') });

    test('the system manager sees the log but no wipe button, and the action answers 403', async ({
        page,
    }) => {
        await page.goto('/admin/audit');

        await expect(
            page.getByRole('heading', { name: 'سجل التدقيق' }),
        ).toBeVisible();
        await expect(page.getByRole('button', { name: WIPE })).toHaveCount(0);

        const token = decodeURIComponent(
            (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN')
                ?.value ?? '',
        );
        const response = await page.request.delete('/admin/audit', {
            headers: { 'X-XSRF-TOKEN': token, Accept: 'application/json' },
            data: { confirmation: 'تفريغ' },
        });

        expect(response.status()).toBe(403);
    });
});
