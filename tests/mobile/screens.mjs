// Mobile review of every screen (issue #47). Runs in the pinned Playwright container against a throw-away stack
// seeded with fake data (database/seeders/MobileReviewSeeder.php). Fails on: horizontal scroll at 360px, an ID or
// outgoing-number input without inputmode="numeric", an interactive target under 44px. Saves a screenshot per screen
// and width, and a Markdown report for the job summary.
import { chromium, webkit } from 'playwright';
import { mkdirSync, writeFileSync } from 'node:fs';

const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8000';
const OUT = process.env.OUT_DIR ?? 'mobile-out';
const PASSWORD = process.env.MOBILE_REVIEW_PASSWORD;
// 1280 is for visual review of the desktop layout only: the failing rules stay at 360.
const WIDTHS = [360, 768, 1280];
const MIN_TARGET = 44;
const TOLERANCE = 0.5;

const SCREENS = [
    ['dashboard', '/dashboard'],
    ['persons-search', '/persons'],
    ['persons-create', '/persons/create'],
    ['case-studies-list', '/case-studies'],
    ['case-studies-create', '/case-studies/create'],
    ['disbursements-lookup', '/disbursements'],
    ['disbursements-pending', '/disbursements/pending'],
    ['reports-case-studies', '/reports/case-studies'],
    ['reports-disbursements', '/reports/disbursements'],
    ['reports-structure', '/reports/structure'],
    ['reports-tasks', '/reports/tasks'],
    ['reports-lists', '/reports/lists'],
    ['reports-quality', '/reports/quality'],
    ['admin-users', '/admin/users'],
    ['admin-users-create', '/admin/users/create'],
    ['admin-roles', '/admin/roles'],
    ['admin-lookups', '/admin/lookups'],
    ['admin-data-reviews', '/admin/data-reviews'],
    ['admin-letter-settings', '/admin/letter-settings'],
    ['admin-audit', '/admin/audit'],
    ['settings-profile', '/settings/profile'],
    ['settings-security', '/settings/security'],
    ['settings-appearance', '/settings/appearance'],
];

// Detail screens need an id found on the list pages.
const DETAILS = [
    ['person-details', '/persons', /^\/persons\/(\d+)$/, (id) => `/persons/${id}`],
    ['person-edit', '/persons', /^\/persons\/(\d+)$/, (id) => `/persons/${id}/edit`],
    ['case-study-details', '/case-studies', /^\/case-studies\/(\d+)$/, (id) => `/case-studies/${id}`],
    ['disbursement-card', '/case-studies', /^\/case-studies\/(\d+)$/, (id) => `/disbursements/${id}`],
];

const DOWNLOADS = [
    ['persons-xlsx', '/exports/persons?format=xlsx&q=%D9%85%D8%AD%D9%85%D8%AF'],
    ['case-studies-xlsx', '/exports/case_studies?format=xlsx'],
    ['audit-xlsx', '/exports/activity_log?format=xlsx'],
    ['report-case-studies-pdf', '/exports/report_case_studies?format=pdf'],
];

const ID_FIELD = /national|nid|outgoing|الهوية|الصادر/i;

/** Runs inside the page: returns the problems of the screen as plain data. */
function inspectPage({ minTarget, tolerance, width }) {
    const root = document.documentElement;
    const visible = (el) => {
        const rect = el.getBoundingClientRect();
        const style = getComputedStyle(el);

        return rect.width > 1 && rect.height > 1 && style.visibility !== 'hidden' && style.display !== 'none';
    };
    const describe = (el) =>
        `${el.tagName.toLowerCase()}${el.id ? `#${el.id}` : ''}[${(el.getAttribute('aria-label') ?? el.textContent ?? '').trim().slice(0, 30)}]`;

    const wide = [...document.querySelectorAll('body *')]
        .filter((el) => visible(el) && el.getBoundingClientRect().right > root.clientWidth + 1)
        .slice(0, 5)
        .map(describe);

    const fields = [...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]), textarea')]
        .filter(visible)
        .map((el) => ({
            label: [el.name, el.id, el.getAttribute('aria-label'), el.placeholder].join(' '),
            ariaLabel: el.getAttribute('aria-label'),
            inputmode: el.getAttribute('inputmode'),
            what: describe(el),
        }));

    const selector = 'a[href], button, select, input:not([type=hidden]), textarea, [role=button], [role=tab], [role=combobox], [role=menuitem], [role=switch], [role=checkbox]';
    const small = width === 360
        ? [...document.querySelectorAll(selector)]
              .filter((el) => visible(el) && !el.disabled && !el.closest('[aria-hidden=true]') && getComputedStyle(el).pointerEvents !== 'none')
              .filter((el) => !(el.tagName === 'A' && getComputedStyle(el).display === 'inline'))
              .map((el) => ({ el, rect: (el.closest('label') ?? el).getBoundingClientRect() }))
              .filter(({ rect }) => rect.width < minTarget - tolerance || rect.height < minTarget - tolerance)
              .map(({ el, rect }) => `${describe(el)} ${Math.round(rect.width)}x${Math.round(rect.height)}`)
        : [];

    return { scrollWidth: root.scrollWidth, clientWidth: root.clientWidth, wide, fields, small };
}

const PERSONS_SEARCH_LABEL = 'بحث';

function problemsOf(result, width) {
    const problems = [];

    if (width === 360 && result.scrollWidth > result.clientWidth) {
        problems.push(`horizontal scroll ${result.scrollWidth}>${result.clientWidth}: ${result.wide.join(', ')}`);
    }

    for (const field of result.fields) {
        // Only the persons search box (aria-label "بحث") takes a name or an ID, so only it keeps inputmode=search.
        const isPersonsSearch = field.ariaLabel === PERSONS_SEARCH_LABEL && field.inputmode === 'search';
        if (ID_FIELD.test(field.label) && field.inputmode !== 'numeric' && !isPersonsSearch) {
            problems.push(`id field without inputmode=numeric: ${field.what}`);
        }
    }

    for (const target of result.small) {
        problems.push(`target under ${MIN_TARGET}px: ${target}`);
    }

    return problems;
}

async function submitLogin(page, username) {
    await page.goto('/login');
    await page.locator('input[name=username]').fill(username);
    await page.locator('input[name=password]').fill(PASSWORD);
    await page.locator('button[type=submit]').click();
}

async function discoverId(page, listPath, pattern) {
    await page.goto(listPath);
    await page.waitForLoadState('networkidle');
    const hrefs = await page.locator('a[href]').evaluateAll((links) => links.map((a) => new URL(a.href).pathname));

    return hrefs.map((href) => pattern.exec(href)?.[1]).find(Boolean);
}

async function visit(page, name, path, width, engine, results) {
    const response = await page.goto(path);
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(300);
    const status = response?.status() ?? 0;
    const inspected = await page.evaluate(inspectPage, { minTarget: MIN_TARGET, tolerance: TOLERANCE, width });
    const problems = problemsOf(inspected, width);

    if (status >= 400) {
        problems.unshift(`HTTP ${status}`);
    }

    await page.screenshot({ path: `${OUT}/${engine}-${name}-${width}.png`, fullPage: true });
    results.push({ engine, name, path, width, problems });
}

const viewport = (width, engine) => ({
    baseURL: BASE,
    viewport: { width, height: 800 },
    hasTouch: width <= 768,
    isMobile: engine === 'chromium' && width <= 768,
    locale: 'ar',
});

async function reviewEngine(type, engine, storageState, ids, results) {
    const browser = await type.launch();
    const screens = [...SCREENS, ...DETAILS.filter(([name]) => ids[name]).map(([name, , , build]) => [name, build(ids[name])])];

    for (const width of WIDTHS) {
        const context = await browser.newContext({ ...viewport(width, engine), storageState });
        const page = await context.newPage();

        for (const [name, path] of screens) {
            await visit(page, name, path, width, engine, results);
        }

        await context.close();
    }

    await browser.close();
}

async function reviewPublicScreens(browser, results) {
    for (const width of WIDTHS) {
        const anonymous = await browser.newContext(viewport(width, 'chromium'));
        await visit(await anonymous.newPage(), 'login', '/login', width, 'chromium', results);
        await anonymous.close();

        const secured = await browser.newContext(viewport(width, 'chromium'));
        const page = await secured.newPage();
        await submitLogin(page, process.env.TWO_FACTOR_USERNAME);
        await page.waitForURL(/two-factor-challenge/);
        await visit(page, 'two-factor-challenge', '/two-factor-challenge', width, 'chromium', results);
        await secured.close();
    }
}

async function checkDownloads(context, results) {
    for (const [name, path] of DOWNLOADS) {
        const response = await context.request.get(path);
        const disposition = response.headers()['content-disposition'] ?? '';
        const problems = [];

        if (!response.ok()) problems.push(`HTTP ${response.status()}`);
        if (!disposition.startsWith('attachment')) problems.push(`Content-Disposition is not attachment: ${disposition}`);
        if (/[^\x00-\x7f]/.test(disposition) && !/filename\*=/i.test(disposition)) problems.push('non-ASCII name without filename*');

        results.push({ engine: 'download', name, path, width: 0, problems });
    }
}

function report(results) {
    const lines = ['| screen | engine | width | result |', '|---|---|---|---|'];

    for (const r of results) {
        const verdict = r.problems.length === 0 ? 'pass' : `FAIL (${r.problems.length})`;
        lines.push(`| ${r.name} | ${r.engine} | ${r.width || '-'} | ${verdict} |`);
    }

    for (const r of results.filter((x) => x.problems.length > 0)) {
        lines.push('', `### ${r.engine} ${r.name} ${r.width}`, ...r.problems.slice(0, 15).map((p) => `- ${p}`));
    }

    return lines.join('\n');
}

async function signInAndDiscover(browser, results) {
    const context = await browser.newContext({ baseURL: BASE });
    const page = await context.newPage();
    await submitLogin(page, process.env.REVIEW_USERNAME);
    await page.waitForURL(/dashboard/);
    const ids = {};

    for (const [name, list, pattern] of DETAILS) {
        ids[name] = await discoverId(page, list, pattern);
    }

    await checkDownloads(context, results);
    const storageState = await context.storageState();
    await context.close();

    return { ids, storageState };
}

async function main() {
    if (!PASSWORD) throw new Error('MOBILE_REVIEW_PASSWORD is required');
    mkdirSync(OUT, { recursive: true });
    const results = [];
    const browser = await chromium.launch();
    const { ids, storageState } = await signInAndDiscover(browser, results);
    writeFileSync(process.env.COOKIE_FILE ?? 'cookie.txt', storageState.cookies.map((c) => `${c.name}=${c.value}`).join('; '));
    await reviewPublicScreens(browser, results);
    await browser.close();
    await reviewEngine(chromium, 'chromium', storageState, ids, results);

    try {
        await reviewEngine(webkit, 'webkit', storageState, ids, results);
    } catch (error) {
        console.warn(`WebKit did not run: ${error.message}`);
    }

    const markdown = report(results);
    writeFileSync(`${OUT}/report.md`, markdown);
    console.log(markdown);

    // WebKit differences are advisory: only the Chromium run, the public screens and the downloads gate the job.
    const failed = results.filter((r) => r.engine !== 'webkit' && r.problems.length > 0);
    process.exit(failed.length > 0 ? 1 : 0);
}

main().catch((error) => {
    console.error(error);
    process.exit(2);
});
