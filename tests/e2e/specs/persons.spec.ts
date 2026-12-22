import { expect, test } from '@playwright/test';
import { stateFile } from '../support/accounts';
import { seed } from '../support/data';
import { expectFound, personLink, searchPersons } from '../support/persons';

const data = seed();

test.describe('persons search and details (researcher)', () => {
    test.use({ storageState: stateFile('researcher') });

    test('finds a person by national id', async ({ page }) => {
        const person = data.persons.hamza;

        await searchPersons(page, person.national_id);

        await expectFound(page, person.name);
        await expect(personLink(page, data.persons.second.name)).toHaveCount(0);
    });

    test('typing an id digit by digit with pauses still ends on the person, with no stale error', async ({
        page,
    }) => {
        const person = data.persons.hamza;
        await page.goto('/persons');
        const box = page.locator('#person-search');

        // Each pause is longer than the debounce, so every partial number is sent to the server.
        let typed = 0;

        for (const digit of person.national_id) {
            await box.pressSequentially(digit);
            typed += 1;
            await page.waitForTimeout(400);

            // From the third digit on, the person is already in the results (the start of the id).
            if (typed >= 3) {
                await expectFound(page, person.name);
            }
        }

        await expectFound(page, person.name);
        await expect(box).toHaveValue(person.national_id);
        await expect(
            page.getByText('عدد الأرقام أكبر من المسموح: اكتب حتى 12 رقماً لرقم الهوية، أو رقم جوال.'),
        ).toHaveCount(0);
    });

    test('finds a person by name in any word order, with hamza folding', async ({
        page,
    }) => {
        // The seeded name is «إبراهيم سامر النموذجي»: typed without the hamza, in a different order.
        await searchPersons(page, 'سامر ابراهيم');
        await expectFound(page, data.persons.hamza.name);

        await page.locator('#person-search').fill('النموذجي ابراهيم');
        await expectFound(page, data.persons.hamza.name);
    });

    test('finds an «ابو» family name by its second part', async ({ page }) => {
        // The seeded name is «جميل نبيل ابو ظريف»: first name plus the part after «ابو» must find it.
        await searchPersons(page, 'جميل ظريف');
        await expectFound(page, data.persons.abu.name);

        await page.locator('#person-search').fill('جميل ابو ظريف');
        await expectFound(page, data.persons.abu.name);
    });

    test('finds a person by a spelling of the name that only another file holds', async ({
        page,
    }) => {
        const person = data.persons.second;

        await searchPersons(page, 'ليلى المسجلة بالكشف');

        await expectFound(page, person.name);
        await expect(
            page
                .getByText('ورد أيضاً باسم: اسماء ليلى المسجلة بالكشف')
                .first(),
        ).toBeVisible();
    });

    test('one or two digits search nothing and ask for three', async ({
        page,
    }) => {
        await searchPersons(page, data.persons.hamza.national_id.slice(0, 2));

        await expect(page.getByText('اكتب 3 أرقام على الأقل.')).toBeVisible();
        await expect(personLink(page, data.persons.hamza.name)).toHaveCount(0);
    });

    test('finds a person by phone', async ({ page }) => {
        const person = data.persons.second;

        await searchPersons(page, person.phone);

        await expectFound(page, person.name);
    });

    test('a query that matches nobody shows the empty state', async ({
        page,
    }) => {
        await searchPersons(page, 'اسم لا يطابق أحداً');

        await expect(page.getByText('لا توجد نتائج مطابقة')).toBeVisible();
    });

    test('the governorate filter narrows the results', async ({ page }) => {
        await page.goto('/persons');
        await page.getByLabel('المحافظة').first().click();
        await page.getByRole('option', { name: data.governorates.a }).click();

        await expectFound(page, data.persons.hamza.name);
        await expect(personLink(page, data.persons.create.name)).toHaveCount(0);
    });

    test('opens the details page from the results', async ({ page }) => {
        const person = data.persons.hamza;

        await searchPersons(page, person.national_id);
        await personLink(page, person.name).click();

        await expect(page).toHaveURL(new RegExp(`/persons/${person.id}$`));
        await expect(page.getByText(person.national_id).first()).toBeVisible();
    });

    test('edits a person with the update permission', async ({ page }) => {
        const person = data.persons.edit;

        await page.goto(`/persons/${person.id}`);
        await page.getByRole('link', { name: 'تعديل', exact: true }).click();
        await page.locator('#address').fill('عنوان تجريبي بعد التعديل');
        await page.getByRole('button', { name: 'حفظ التعديلات' }).click();

        await expect(page).toHaveURL(new RegExp(`/persons/${person.id}$`));
        await expect(page.getByText('عنوان تجريبي بعد التعديل')).toBeVisible();
    });
});

test.describe('persons without the update permission (viewer)', () => {
    test.use({ storageState: stateFile('viewer') });

    test('the details page has no edit button', async ({ page }) => {
        const person = data.persons.hamza;

        await page.goto(`/persons/${person.id}`);

        await expect(page.getByText(person.name).first()).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'تعديل', exact: true }),
        ).toHaveCount(0);
    });

    test('the direct edit URL answers 403', async ({ page }) => {
        const response = await page.goto(
            `/persons/${data.persons.hamza.id}/edit`,
        );

        expect(response?.status()).toBe(403);
    });
});

test.describe('persons without the view permission (report viewer)', () => {
    test.use({ storageState: stateFile('reports') });

    test('the persons list answers 403', async ({ page }) => {
        const response = await page.goto('/persons');

        expect(response?.status()).toBe(403);
    });
});
