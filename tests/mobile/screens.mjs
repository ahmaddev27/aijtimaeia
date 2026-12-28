// Mobile review of every screen (issue #47). Runs in the pinned Playwright container against a throw-away stack seeded
// with fake data only (MobileReviewSeeder for volume, E2eSeeder for every kind of record and the fake accounts).
// For each screen at 360px and 768px it fails on: horizontal scroll, an ID, phone or outgoing-number input without
// inputmode="numeric", and an interactive target under 44px. It saves a full-page screenshot per screen and width,
// checks the PDF and Excel downloads (headers, and a real tap on a touch device), and writes a Markdown report.
import { chromium, webkit } from 'playwright';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';

const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8000';
// The public request link answers on its own host name (INTAKE_DOMAIN=localhost), served by the same process.
const PUBLIC_BASE = process.env.INTAKE_URL ?? 'http://localhost:8000';
const OUT = process.env.OUT_DIR ?? 'mobile-out';
const PASSWORD = process.env.MOBILE_REVIEW_PASSWORD;
const STATE_FILE = process.env.E2E_STATE_FILE ?? '/work/tests/e2e/.state/data.json';
// 1000px is the top of the tablet band (768-1023px) that keeps 44px targets on a touch screen; WebKit is advisory and skips it.
const WIDTHS = [360, 768, 1000];
const widthsFor = (engine) => (engine === 'chromium' ? WIDTHS : WIDTHS.slice(0, 2));
const MIN_TARGET = 44;
const TOLERANCE = 0.5;

// Screens of a staff account that holds every permission.
const STAFF_SCREENS = [
    ['dashboard', '/dashboard'],
    ['persons-search', '/persons'],
    ['persons-create', '/persons/create'],
    ['case-studies-list', '/case-studies'],
    ['case-studies-create', '/case-studies/create'],
    ['case-studies-import', '/case-studies/import'],
    ['sheet-check', '/sheet-check'],
    ['structure-check', '/structure-check'],
    ['saved-lists', '/saved-lists'],
    ['saved-lists-create', '/saved-lists/create'],
    ['disbursements-lookup', '/disbursements'],
    ['disbursements-pending', '/disbursements/pending'],
    ['correspondences-list', '/correspondences'],
    ['correspondences-create', '/correspondences/create'],
    ['external-cases-list', '/external-cases'],
    ['external-cases-create', '/external-cases/create'],
    ['external-case-batches-list', '/external-case-batches'],
    ['external-case-batches-create', '/external-case-batches/create'],
    ['incoming-letters-list', '/incoming-letters'],
    ['budgets-report', '/budgets'],
    ['budgets-monthly', '/budgets/monthly'],
    ['budgets-funds', '/budgets/funds'],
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
    ['admin-governorate-accounts', '/admin/governorate-accounts'],
    ['admin-intake-tickets', '/admin/intake-tickets'],
    ['admin-member-intake', '/admin/member-intake'],
    ['admin-data-copy', '/admin/data-copy'],
    ['settings-profile', '/settings/profile'],
    ['settings-appearance', '/settings/appearance'],
];

// Screens of a governorate account (the portal).
const PORTAL_SCREENS = [
    ['portal-member-requests', '/governorate/member-requests'],
    ['portal-case-create', '/governorate/cases/create'],
    ['portal-case-import', '/governorate/cases/import'],
    ['portal-letters', '/governorate/letters'],
    ['portal-letter-create', '/governorate/letters/create'],
    ['portal-settings-profile', '/settings/profile'],
];

// Detail screens need an id found on a list page: [name, list page, pattern for the link, path built from the match].
// A list that is itself a detail page is named by an earlier entry (`from`).
const STAFF_DETAILS = [
    ['person-details', '/persons', /^\/persons\/(\d+)$/, (m) => `/persons/${m[1]}`],
    ['person-edit', '/persons', /^\/persons\/(\d+)$/, (m) => `/persons/${m[1]}/edit`],
    ['case-study-details', '/case-studies', /^\/case-studies\/(\d+)$/, (m) => `/case-studies/${m[1]}`],
    // A disbursed study: its edit page is the longest one, with the notice and the money section.
    ['case-study-edit', '/case-studies?status=disbursed', /^\/case-studies\/(\d+)$/, (m) => `/case-studies/${m[1]}/edit`],
    ['disbursement-card', '/case-studies', /^\/case-studies\/(\d+)$/, (m) => `/disbursements/${m[1]}`],
    ['external-case-details', '/external-cases', /^\/external-cases\/(\d+)$/, (m) => `/external-cases/${m[1]}`],
    ['external-case-edit', '/external-cases', /^\/external-cases\/(\d+)$/, (m) => `/external-cases/${m[1]}/edit`],
    ['external-case-batch-details', '/external-case-batches', /^\/external-case-batches\/(\d+)$/, (m) => m[0]],
    ['incoming-letter-details', '/incoming-letters', /^\/incoming-letters\/(\d+)$/, (m) => m[0]],
    ['incoming-letter-request', '/incoming-letters', /^\/incoming-letters\/(\d+)$/, (m) => m[0], /^\/incoming-letters\/\d+\/requests\/\d+$/],
    ['correspondence-edit', '/correspondences', /^\/correspondences\/(\d+)\/edit$/, (m) => m[0]],
    ['admin-user-details', '/admin/users', /^\/admin\/users\/(\d+)$/, (m) => m[0]],
    ['budgets-governorate', '/budgets', /^\/budgets\/governorates\/\d+/, (m) => m[0]],
    ['budgets-fund', '/budgets', /^\/budgets\/funds\/\d+/, (m) => m[0]],
];

const PORTAL_DETAILS = [
    ['portal-member-request', '/governorate/member-requests', /^\/governorate\/member-requests\/(\d+)$/, (m) => m[0]],
    ['portal-letter-details', '/governorate/letters', /^\/governorate\/letters\/(\d+)$/, (m) => m[0]],
];

// Downloads whose headers are checked; PDFs may be inline, files that are saved must be attachments.
const FIXED_DOWNLOADS = [
    ['persons-xlsx', '/exports/persons?format=xlsx&q=%D9%85%D8%AD%D9%85%D8%AF', 'xlsx'],
    ['case-studies-xlsx', '/exports/case_studies?format=xlsx', 'xlsx'],
    ['audit-xlsx', '/exports/activity_log?format=xlsx', 'xlsx'],
    ['report-case-studies-pdf', '/exports/report_case_studies?format=pdf', 'pdf'],
    ['report-case-studies-xlsx', '/exports/report_case_studies?format=xlsx', 'xlsx'],
    ['pending-xlsx', '/exports/pending_case_studies?format=xlsx', 'xlsx'],
];

// Downloads built from a discovered id: [name, detail screen, path built from its id, kind].
const ID_DOWNLOADS = [
    ['external-batch-pdf', 'external-case-batch-details', (id) => `/external-case-batches/${id}/pdf`, 'pdf'],
    ['external-batch-excel', 'external-case-batch-details', (id) => `/external-case-batches/${id}/excel`, 'xlsx'],
    ['case-study-letter-pdf', 'case-study-details', (id) => `/case-studies/${id}/letter`, 'pdf'],
    ['incoming-letter-pdf', 'incoming-letter-details', (id) => `/incoming-letters/${id}/pdf`, 'pdf'],
];

const NUMERIC_FIELD = /national|nid|outgoing|phone|mobile|tel\b|الهوية|الصادر|هاتف|جوال/i;
const PERSONS_SEARCH_LABEL = 'بحث';

/** Runs inside the page: returns the problems of the screen as plain data. */
function inspectPage({ minTarget, tolerance }) {
    const root = document.documentElement;
    const visible = (el) => {
        const rect = el.getBoundingClientRect();
        const style = getComputedStyle(el);

        return rect.width > 1 && rect.height > 1 && style.visibility !== 'hidden' && style.display !== 'none';
    };
    const describe = (el) =>
        `${el.tagName.toLowerCase()}${el.id ? `#${el.id}` : ''}[${(el.getAttribute('aria-label') ?? el.textContent ?? '').trim().slice(0, 30)}]`;

    const wide = [...document.querySelectorAll('body *')]
        .filter((el) => visible(el) && el.getBoundingClientRect().right > window.innerWidth + 1)
        .slice(0, 5)
        .map(describe);

    const fields = [...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]), textarea')]
        .filter(visible)
        .map((el) => ({
            label: [el.name, el.id, el.type === 'tel' ? 'phone' : '', el.getAttribute('aria-label'), el.placeholder].join(' '),
            ariaLabel: el.getAttribute('aria-label'),
            inputmode: el.getAttribute('inputmode'),
            what: describe(el),
        }));

    const selector = 'a[href], button, select, input:not([type=hidden]), textarea, [role=button], [role=tab], [role=combobox], [role=menuitem], [role=switch], [role=checkbox]';
    const small = [...document.querySelectorAll(selector)]
        .filter((el) => visible(el) && !el.disabled && !el.closest('[aria-hidden=true]') && getComputedStyle(el).pointerEvents !== 'none')
        .filter((el) => !(el.tagName === 'A' && getComputedStyle(el).display === 'inline'))
        .map((el) => ({ el, rect: (el.closest('label') ?? el).getBoundingClientRect() }))
        .filter(({ rect }) => rect.width < minTarget - tolerance || rect.height < minTarget - tolerance)
        .map(({ el, rect }) => `${describe(el)} ${Math.round(rect.width)}x${Math.round(rect.height)}`);

    const stickyAncestor = (node) => {
        for (let n = node; n; n = n.parentElement) {
            if (getComputedStyle(n).position === 'sticky') return true;
        }

        return false;
    };

    // A control whose centre is answered by another control cannot be tapped: a neighbour's enlarged tap area steals it.
    const covered = [...document.querySelectorAll(selector)]
        .filter((el) => visible(el) && !el.disabled && !el.closest('[aria-hidden=true]') && getComputedStyle(el).pointerEvents !== 'none')
        .slice(0, 400)
        .filter((el) => {
            el.scrollIntoView({ block: 'center', inline: 'center' });
            const box = el.getBoundingClientRect();
            const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
            const sameLabel = hit?.closest('label') && hit.closest('label') === el.closest('label');

            // A toast (live region) and a sticky table column are laid over content on purpose.
            const overlay = hit && (hit.closest('[aria-live]') || stickyAncestor(hit));

            return hit && !overlay && !el.contains(hit) && !hit.contains(el) && !sameLabel && !el.closest('[data-state=closed]');
        })
        .map((el) => describe(el));
    window.scrollTo(0, 0);
    const trail = document.querySelector('[data-slot=breadcrumb-list]');
    const header = trail?.closest('header');

    return {
        covered,
        trailBreaksOut: Boolean(header && trail.getBoundingClientRect().height > header.clientHeight),
        scrollWidth: root.scrollWidth,
        innerWidth: window.innerWidth,
        wide,
        fields,
        small,
        coarse: matchMedia('(pointer: coarse)').matches,
    };
}

function problemsOf(result) {
    const problems = [];

    if (result.scrollWidth > result.innerWidth) {
        problems.push(`horizontal scroll ${result.scrollWidth}>${result.innerWidth}: ${result.wide.join(', ')}`);
    }

    for (const field of result.fields) {
        // Only the persons search box (aria-label "بحث") takes a name or an ID, so only it keeps inputmode=search.
        const isPersonsSearch = field.ariaLabel === PERSONS_SEARCH_LABEL && field.inputmode === 'search';

        if (NUMERIC_FIELD.test(field.label) && field.inputmode !== 'numeric' && !isPersonsSearch) {
            problems.push(`numeric field without inputmode=numeric: ${field.what}`);
        }
    }

    if (result.trailBreaksOut) {
        problems.push('the page trail does not fit in the header');
    }

    for (const what of result.covered) {
        problems.push(`covered by another element at its centre: ${what}`);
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

async function linksOf(page, path) {
    await page.goto(path);
    await page.waitForLoadState('networkidle');

    return page.locator('a[href]').evaluateAll((links) => links.map((a) => new URL(a.href).pathname));
}

async function discoverPath(page, [, list, listPattern, build, detailPattern]) {
    const first = (await linksOf(page, list)).map((href) => listPattern.exec(href)).find(Boolean);

    if (!first || !detailPattern) {
        return first ? build(first) : undefined;
    }

    // A detail page that holds the link to the real target (a letter page lists its requests).
    return (await linksOf(page, first[0])).find((href) => detailPattern.test(href));
}

async function inspectCurrent(page, name, width, engine, results, { status = 200, expect = 200 } = {}) {
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(300);
    const inspected = await page.evaluate(inspectPage, { minTarget: MIN_TARGET, tolerance: TOLERANCE });
    const problems = problemsOf(inspected);

    if (engine === 'chromium' && !inspected.coarse) {
        problems.push('the emulated browser does not report a coarse pointer');
    }

    if (status !== expect) {
        problems.unshift(`HTTP ${status}, expected ${expect}`);
    }

    await page.screenshot({ path: `${OUT}/${engine}-${name}-${width}.png`, fullPage: true });
    results.push({ engine, name, path: page.url(), width, problems, coarse: inspected.coarse });
}

async function visit(page, name, path, width, engine, results, expect = 200) {
    const response = await page.goto(path);
    await inspectCurrent(page, name, width, engine, results, { status: response?.status() ?? 0, expect });
}

const viewport = (width, engine) => ({
    baseURL: BASE,
    viewport: { width, height: 800 },
    hasTouch: true,
    isMobile: engine === 'chromium',
    locale: 'ar',
});

/**
 * Chromium's device emulation does not report a coarse pointer by itself, and the 44px rules of the app are keyed on one
 * (as a real phone or tablet reports it). The blink settings below are what a touch-only device has: a coarse primary
 * pointer and no hover. (2 = coarse, 1 = none; 4 would be fine.)
 */
const COARSE_POINTER_ARGS = ['--blink-settings=primaryPointerType=2,availablePointerTypes=2,primaryHoverType=1,availableHoverTypes=1'];

const launchOptions = (engine) => (engine === 'chromium' ? { args: COARSE_POINTER_ARGS } : {});

const openPage = (context) => context.newPage();

async function reviewScreens(type, engine, session, screens, results) {
    const browser = await type.launch(launchOptions(engine));

    for (const width of widthsFor(engine)) {
        const context = await browser.newContext({ ...viewport(width, engine), storageState: session });
        const page = await openPage(context, engine);

        for (const [name, path] of screens) {
            await visit(page, name, path, width, engine, results);
        }

        await context.close();
    }

    await browser.close();
}

/** A state file written by E2eSeeder: the public link needs a member and a ticket number that it created. */
function intakeState() {
    try {
        return JSON.parse(readFileSync(STATE_FILE, 'utf8')).intake;
    } catch {
        return undefined;
    }
}

async function reviewPublicScreens(browser, results) {
    const intake = intakeState();

    for (const width of WIDTHS) {
        const anonymous = await browser.newContext(viewport(width, 'chromium'));
        const page = await openPage(anonymous, 'chromium');
        await visit(page, 'login', '/login', width, 'chromium', results);
        await visit(page, 'error-404', '/no-such-page-for-review', width, 'chromium', results, 404);
        await visit(page, 'offline', '/offline.html', width, 'chromium', results);
        await anonymous.close();

        if (intake) {
            await reviewIntake(browser, intake, width, results);
        }
    }
}

async function reviewIntake(browser, intake, width, results) {
    const context = await browser.newContext({ ...viewport(width, 'chromium'), baseURL: PUBLIC_BASE });
    const page = await openPage(context, 'chromium');
    await visit(page, 'intake-start', '/', width, 'chromium', results);
    await page.locator('#national-id').fill(intake.member.national_id);
    await page.locator('#ticket-code').fill(intake.codes.flow);
    await page.getByRole('button', { name: 'متابعة' }).click();
    await page.waitForURL(/\/request/);
    await inspectCurrent(page, 'intake-form', width, 'chromium', results);
    await context.close();
}

function checkHeaders(response, kind, path) {
    const disposition = response.headers()['content-disposition'] ?? '';
    const type = response.headers()['content-type'] ?? '';
    const problems = [];

    if (!response.ok()) problems.push(`HTTP ${response.status()}`);
    if (!/^(attachment|inline)/.test(disposition)) problems.push(`no Content-Disposition: ${disposition}`);
    if (kind === 'xlsx' && !disposition.startsWith('attachment')) problems.push('an Excel file must be an attachment');
    if (kind === 'xlsx' && !/spreadsheetml|octet-stream/.test(type)) problems.push(`unexpected type ${type}`);
    if (kind === 'pdf' && !/application\/pdf/.test(type)) problems.push(`unexpected type ${type}`);
    if (/[^\x00-\x7f]/.test(disposition) && !/filename\*=/i.test(disposition)) problems.push('non-ASCII name without filename*');
    if (path.startsWith('/exports') && !/no-store/.test(response.headers()['cache-control'] ?? '')) problems.push('missing Cache-Control: no-store');

    return problems;
}

async function checkDownloads(context, ids, results) {
    const downloads = [...FIXED_DOWNLOADS];

    for (const [name, screen, build, kind] of ID_DOWNLOADS) {
        const id = ids[screen]?.split('/').pop();

        if (id) downloads.push([name, build(id), kind]);
    }

    for (const [name, path, kind] of downloads) {
        const response = await context.request.get(path);
        results.push({ engine: 'download', name, path, width: 0, problems: checkHeaders(response, kind, path) });
    }
}

/** A tap on a download button of a touch device must save the file in place, never open a blank tab (iOS blocks it). */
async function checkTouchDownload(browser, session, batchPath, results) {
    const problems = [];

    if (!batchPath) {
        results.push({ engine: 'download', name: 'touch-download-batch', path: '-', width: 360, problems: ['no batch page to test'] });

        return;
    }

    const context = await browser.newContext({ ...viewport(360, 'chromium'), storageState: session, acceptDownloads: true });
    const page = await openPage(context, 'chromium');
    await page.addInitScript(() => {
        window.__opened = 0;
        const original = window.open.bind(window);
        window.open = (...args) => {
            window.__opened += 1;

            return original(...args);
        };
    });
    await page.goto(batchPath);
    await page.waitForLoadState('networkidle');

    for (const label of ['طباعة PDF', 'تصدير Excel']) {
        const pagesBefore = context.pages().length;
        const saved = page.waitForEvent('download', { timeout: 20_000 }).catch(() => null);
        await page.getByRole('button', { name: label }).click();
        const download = await saved;

        if (!download) problems.push(`${label}: no file was saved`);
        if (context.pages().length !== pagesBefore) problems.push(`${label}: a new tab was opened`);
    }

    if ((await page.evaluate(() => window.__opened)) > 0) problems.push('window.open was called by a download button');

    results.push({ engine: 'download', name: 'touch-download-batch', path: batchPath, width: 360, problems });
    await context.close();
}

async function discoverAll(page, details) {
    const found = {};

    for (const detail of details) {
        found[detail[0]] = await discoverPath(page, detail);
    }

    return found;
}

const asScreens = (found) => Object.entries(found).filter(([, path]) => path).map(([name, path]) => [name, path]);

async function signIn(browser, username) {
    const context = await browser.newContext({ baseURL: BASE, locale: 'ar' });
    const page = await context.newPage();
    await submitLogin(page, username);
    await page.waitForURL(/dashboard|governorate/);

    return { context, page };
}

function report(results) {
    const lines = ['| screen | engine | width | result |', '|---|---|---|---|'];

    for (const r of results) {
        const verdict = r.problems.length === 0 ? 'pass' : `FAIL (${r.problems.length})`;
        lines.push(`| ${r.name} | ${r.engine} | ${r.width || '-'} | ${verdict} |`);
    }

    for (const r of results.filter((x) => x.problems.length > 0)) {
        lines.push('', `### ${r.engine} ${r.name} ${r.width}`, ...r.problems.slice(0, 25).map((p) => `- ${p}`));
    }

    return lines.join('\n');
}

/** One row per screen with its 360 and 768 verdicts (Chromium): pasted into the PR checklist. */
function checklist(results) {
    const rows = new Map();

    for (const r of results.filter((x) => x.engine === 'chromium')) {
        const row = rows.get(r.name) ?? {};
        row[r.width] = r.problems.length === 0 ? 'pass' : 'FAIL';
        rows.set(r.name, row);
    }

    const lines = ['| screen | 360 | 768 | 1000 |', '|---|---|---|---|'];

    for (const [name, row] of rows) {
        lines.push(`| ${name} | ${row[360] ?? '-'} | ${row[768] ?? '-'} | ${row[1000] ?? '-'} |`);
    }

    return lines.join('\n');
}

async function main() {
    if (!PASSWORD) throw new Error('MOBILE_REVIEW_PASSWORD is required');
    mkdirSync(OUT, { recursive: true });
    const results = [];
    const browser = await chromium.launch(launchOptions('chromium'));

    const staff = await signIn(browser, process.env.REVIEW_USERNAME);
    const staffFound = await discoverAll(staff.page, STAFF_DETAILS);
    await checkDownloads(staff.context, staffFound, results);
    writeFileSync(process.env.COOKIE_FILE ?? 'cookie.txt', (await staff.context.cookies()).map((c) => `${c.name}=${c.value}`).join('; '));
    const staffSession = await staff.context.storageState();
    await checkTouchDownload(browser, staffSession, staffFound['external-case-batch-details'], results);
    await staff.context.close();

    const portal = await signIn(browser, process.env.GOVERNORATE_USERNAME);
    const portalScreens = [...PORTAL_SCREENS, ...asScreens(await discoverAll(portal.page, PORTAL_DETAILS))];
    const portalSession = await portal.context.storageState();
    await portal.context.close();

    // A staff account without the permission sees the 403 page.
    const limited = await signIn(browser, process.env.LIMITED_USERNAME);
    const limitedSession = await limited.context.storageState();
    await limited.context.close();

    await reviewPublicScreens(browser, results);
    await reviewForbidden(browser, limitedSession, results);
    await browser.close();

    const staffScreens = [...STAFF_SCREENS, ...asScreens(staffFound)];

    for (const [type, engine] of [[chromium, 'chromium'], [webkit, 'webkit']]) {
        try {
            await reviewScreens(type, engine, staffSession, staffScreens, results);
            await reviewScreens(type, engine, portalSession, portalScreens, results);
        } catch (error) {
            if (engine === 'chromium') throw error;
            console.warn(`WebKit did not run: ${error.message}`);
        }
    }

    const markdown = report(results);
    writeFileSync(`${OUT}/report.md`, markdown);
    writeFileSync(`${OUT}/checklist.md`, checklist(results));
    console.log(markdown);

    // WebKit differences are advisory: only the Chromium run, the public screens and the downloads gate the job.
    const failed = results.filter((r) => r.engine !== 'webkit' && r.problems.length > 0);
    process.exit(failed.length > 0 ? 1 : 0);
}

async function reviewForbidden(browser, session, results) {
    for (const width of WIDTHS) {
        const context = await browser.newContext({ ...viewport(width, 'chromium'), storageState: session });
        await visit(await openPage(context, 'chromium'), 'error-403', '/admin/users', width, 'chromium', results, 403);
        await context.close();
    }
}

main().catch((error) => {
    console.error(error);
    process.exit(2);
});
