# CLAUDE.md — aijtimaeia

Arabic-only (RTL) web system for the Social Committee to manage social-aid case studies (دراسات الحالة) and their disbursement (الصرف). The person registry holds ~100K members merged from three Excel files.

Read before working on any issue:
- `docs/SRS.md`: requirements, with IDs such as FR-QRY-01 and NFR-PERF-01.
- `docs/DATA_MODEL.md`: tables, columns, indexes, enums, merge and normalization rules.
- `docs/DEVELOPMENT_PLAN.md`: milestones, issue order and workflow.
- The GitHub issue you are working on, including its acceptance criteria.

## 1. Data safety rules (non-negotiable)
- The source Excel files in the parent folder (`d:\aijtimaeia\*.xlsx`) and the templates in `d:\aijtimaeia\دراسة حالة\` contain REAL personal data of people in the area.
  - Never copy them into this repository.
  - Never quote real names, national IDs or phone numbers anywhere: code, tests, fixtures, seeders, docs, commits, issues, PRs or console output.
  - When inspecting the data, print only aggregate counts and column names.
- Tests and seeders use fake Arabic data only.
  - Never write a real place name (governorate, sector, region, city, camp). Use invented ones such as «محافظة السهل»; `scripts/check-sensitive-data.php` fails on the real ones (hashes only). A true false positive carries the marker `@fake-place`. Real alias spellings live in a local CSV passed with `--aliases`.
  - Generate national IDs with a valid check digit via a factory helper, not literals.
  - A line that must hold a fake ID or phone literal carries the marker `@fake-pii`.
- `scripts/check-sensitive-data.php` runs in the pre-commit hook, the commit-msg hook and CI.
  - Enable the hooks once per clone: `git config core.hooksPath .githooks`.
  - Never bypass the hooks (`--no-verify`).
- Fake IDs for tests come from `Tests\Support\FakeNationalId::withChecksum()` (`PersonFactory` uses it); never write an ID literal.
- No generated file is ever stored on the server. PDFs and Excel exports are produced on request and streamed to the browser (`StreamedResponse`). Never write them to `storage/`.
- Logs, exceptions and queue payloads must not contain national IDs, names or phone numbers. Log internal IDs only.
- Do not send project data to any external service (no external error trackers, no CDNs, no analytics).
- The real-data import (`php artisan persons:import`) runs only locally, and only when a task explicitly asks for it.

## 2. Stack
- **Backend:** Laravel 13 on PHP 8.4.
- **Frontend:** Inertia 2 + React 19 + TypeScript, Tailwind CSS 4 (RTL), shadcn/ui, TanStack Table.
- **Data:** MySQL 8.4 (utf8mb4). Redis with separate databases for cache, sessions and queues.
- **Packages:**
  - Fortify: username login (no two-factor; removed 2026-12-16, #380).
  - `spatie/laravel-permission`, `spatie/laravel-activitylog`.
  - `openspout/openspout`: streaming Excel read and write.
  - `mpdf/mpdf`: Arabic PDF.
  - Laravel Horizon (production only), Laravel Pulse.
  - `vite-plugin-pwa`.
- **Dependencies:** do not add a new one without stating the reason in the PR.
- **Environments:**
  - Development: Laragon on Windows (PHP 8.4, MySQL 8.4, Redis). Run `php artisan queue:work` instead of Horizon, which needs Linux.
  - Dev commands:
    - Setup once: `composer install`, `npm ci`, copy `.env.example` to `.env` and set `APP_BUSINESS_TIMEZONE` (the organization's IANA zone, required: the app refuses to boot without it; tests use a stand-in from `phpunit.xml`, and no real zone is ever written in the repository), `php artisan key:generate`, `php artisan migrate`, `php artisan wayfinder:generate` (the generated `resources/js/{routes,actions}` are gitignored; `npm run types` and `npm run lint` fail without them).
    - Server: `php artisan serve` (or `composer dev`, which also runs `queue:listen`, `pail` and Vite); front-end only: `npm run dev`.
    - Queue worker: `php artisan queue:work --queue=critical,default,low` (the three queues in priority order).
    - Local Redis uses the predis client: `REDIS_CLIENT=predis` (the local PHP has no `redis` extension).
    - Routes for the front end: `php artisan wayfinder:generate --with-form`.
    - Tests use their own database whose name ends in `_testing` (or `_testing_<suffix>`); `tests/TestCase.php` refuses any other name. Example: `DB_DATABASE=aijtimaeia_testing composer test`.
  - Production: Docker Compose (`docker/`) with Caddy, app (PHP-FPM), horizon, scheduler, pulse (`pulse:work`), mysql and redis. Pulse ingests through Redis in production (`PULSE_INGEST_DRIVER=redis`, queues database) so requests never lock `pulse_aggregates` rows; local development keeps the default `storage` driver. Only ports 80 and 443 are published.

## 3. Architecture
Controllers → Services → Repositories → Models.
- **Controllers:** thin. Validate with a FormRequest, authorize, call one service method, return an Inertia response or a stream.
- **Services:** hold the business logic and transactions, e.g. `app/Services/CaseStudyService.php`.
- **Repositories:** hold all query building. `UserRepository` is the first example. Each is an interface in `app/Repositories/Contracts` with an Eloquent implementation, bound in a service provider.
- **Models:** relations, casts and explicit `$fillable` only. No business logic.
- **Enums:** PHP backed enums for statuses and fixed lists, each with a `label()` that returns the Arabic text.
- **Helpers:** reuse those in `app/Support` and never re-implement them: `ArabicNormalizer`, `NationalId`, `PhoneNormalizer`, `ArabicNumberWords`, `ArabicDate`.
- **Authorization:** checked on the server for every route via policies and permissions (`persons.view`, `case_studies.create`, ...). Hiding a button is never enough. The super admin passes through `Gate::before`.
- **Code style:** small focused methods, meaningful names, no deep nesting, no duplication. Comments explain why, not what.
- **Where things live:**
  - `app/Services/*Service.php`, `app/Repositories/Contracts/*Repository.php` (interfaces), `app/Repositories/Eloquent/*Repository.php` (implementations), `app/Enums`, `app/Support`, `app/Models`, `app/Http/Controllers`, `app/Http/Requests`.
  - Every new repository: add one `Contract::class => Implementation::class` line to `RepositoryServiceProvider::BINDINGS` (`app/Providers/RepositoryServiceProvider.php`).
  - Every enum implements `App\Enums\Contracts\HasArabicLabel` (`label()` returns Arabic).
- **Exports:** every export is an `ExportDefinition` registered in `ExportServiceProvider::DEFINITIONS` and run by `ExportManager`; no controller or service streams a file itself. Optional look and heading come from `HasTableStyle` and `ProvidesReportHeading`.
- **Architecture tests** (`tests/Arch`, Pest `arch()`) fail the build when:
  - a controller uses `DB`, an Eloquent builder, a model or a repository;
  - a model uses a service, a repository or HTTP classes;
  - a service uses HTTP classes;
  - a repository contract is not bound, or an Eloquent repository implements no contract;
  - an enum lacks `label()`, or `dd`, `dump`, `ray` or `var_dump` is left in the code.

## 4. Database and performance
- **Indexes:** every query pattern has an index that serves it (docs/DATA_MODEL.md). Every new pattern adds an EXPLAIN test under `tests/Feature/Explain`, which fails on a full table scan.
- **Columns:** select explicit columns; never `SELECT *` on large tables.
- **No queries inside loops.** `Model::preventLazyLoading()` is enabled outside production, so N+1 fails loudly.
- **Lookup names** (governorates, sectors, regions, org tasks, committees) come from cached id→name maps, not JOINs. A page of 100 people costs 2 queries: rows and count.
- **Sorting and paging:** sort only by allow-listed indexed columns; page size is at most 200.
- **Far pages:** use a deferred join (IDs from the index first, then rows by primary key).
- **Name search:**
  - Uses `search_name`, the name after ArabicNormalizer.
  - Words of 3+ letters use FULLTEXT in boolean mode (`+word*`); shorter words add a LIKE condition.
  - If every word is short, LIKE alone. This is the only allowed full-scan exception.
  - Every name search anywhere (persons, case-study lists, the pending list, reports, any admin screen that filters by a person) reuses this same normalisation and matching: any word order, any subset of the name's parts, `ArabicNormalizer::forSearch` (أ=ا=إ=آ, ة=ه, ى=ي). Never a raw `LIKE` on `full_name`.
- **Bulk writes:** chunks of 1000 with `upsert`, one transaction per chunk. Never `upsert` a FULLTEXT-indexed column (`persons.search_name`, `other_names`, `other_search_names`): MySQL 8.4 re-indexes only the last row of the statement. Use `App\Support\BulkUpdateByKey` (#385).
- **Outgoing number (رقم الصادر):** generated with `lockForUpdate` on `document_sequences` inside a short transaction. It is unique on `(outgoing_number, outgoing_year)`.
- **Row locks on writes:** a person edit or delete first re-reads the person with `lockById` inside its transaction, and runs its checks, diff and audit on that locked row.
- **Case-study snapshot:** a pending or disbursed study's `person_snapshot` is rebuilt from the locked person on every edit (FR-LTR-09). A rejected study cannot be edited, so its snapshot never changes.
- **Editing a disbursed study (FR-CS-11, FR-LTR-11):** money (amount, currency, budget line, date) also needs `disbursements.approve` and `disbursements.revert`, is checked in the service under the row lock and is guarded by a digest of the money as read; study data is last-write-wins. The study's current letter is refreshed in the same transaction under the same number and date. The first amount then lives only in the audit log.

## 5. Caching and queues
- **Search cache:** only the page's IDs and the total count, for 5 minutes. The key holds a hash of the filters and the current data version. Rows are always fetched fresh.
- **Data version:** any write to a person or case study bumps it after commit.
- **No personal data in the cache.**
- **Long-lived cache:** lookups and permissions are cached forever and cleared when an admin edits them.
  - Settings are cached under a key that carries a settings version. A write bumps the version after commit. A reader that raced the write can then only fill an old key.
- **After commit:** cache invalidation, data-version bumps and job dispatch all happen only after the transaction commits.
- **Queues:** `critical`, `default`, `low`. Every Job declares `tries` and `backoff` (Horizon supervisors in `config/horizon.php` set both).
- **Backup:** `BackupDatabaseJob` runs on the `critical` queue and logs only the object name, size and duration.
- **Never queued:**
  - Edits, status changes and their audit entries: synchronous, in the same transaction.
  - Exports: streamed, never queued.
- **Export limits:** Redis locks allow 1 concurrent export per user and 3 system-wide.
- **Responses with personal data:** `Cache-Control: no-store`.

## 6. Security
- **Login and sessions:**
  - Username + password login only; there is no second factor (the owner removed 2FA on 2026-12-16, #380).
  - No public registration, no password reset by email.
  - A temporary password set by an admin (account creation or reset) works for `auth.temporary_password_hours` (`AUTH_TEMPORARY_PASSWORD_HOURS`, default 72) from `users.temporary_password_set_at`. After that a correct password is refused with an Arabic message to ask the admin for a reset, and the audit log keeps a `login_failed` entry (`method: temporary_password_expired`, internal id only). Changing the password clears it; a reset starts a new window (#269).
  - Lockout (`App\Support\LoginThrottle`), for 15 minutes:
    - after 5 failed attempts per username+IP;
    - after 20 failed attempts per IP within 15 minutes;
    - after 30 failed attempts per username across all addresses within an hour (the counter is keyed by a keyed hash of the normalized username, never the typed text).
  - «تذكرني» on the login page (issue #218): unchecked by default, for every user including the super admin, cookie lasts `AUTH_REMEMBER_MINUTES` (default 10080 = one week) through `auth.guards.web.remember`; the 30 minute idle limit is unchanged.
  - A session restored from the cookie does not re-confirm the password: no extra prompt on any action (owner decision, 2026-12-08). The only password prompts are Laravel's `password.confirm` on the data copy downloads and the audit wipe. A confirmation that interrupts a POST or DELETE returns the user to the page they came from (`ResumeAfterPasswordConfirmation`); the audit wipe reopens its dialog there.
  - `UserObserver` cycles `remember_token` on a password change and a deactivation; `EnsureAccountIsActive` ends the session of a deactivated account on every request. The audit log marks a cookie login with `method: remember`.
  - `AuthenticateSession` ends a user's other sessions when their password changes. The session that made the change survives.
  - Sessions expire after 30 idle minutes. The stored session payload is encrypted (`SESSION_ENCRYPT`, default true), which is what makes the one-time generated password flash acceptable; turning it on signs everyone out once. `dontFlash` in `bootstrap/app.php` keeps national IDs, names and phones out of the flashed old input.
- **Public request link failure brakes (#269):** the failed-verification count per national id (5 an hour, `INTAKE_FAILED_PER_ID_HOUR`) counts only when the ticket exists, so junk numbers cannot lock a member out; every failure also counts per source (`App\Support\ClientSource`: the address, or the /64 for IPv6) at 20 an hour (`INTAKE_FAILED_PER_SOURCE_HOUR`) whatever the id. New ticket numbers have 10 digits (`INTAKE_CODE_DIGITS`); numbers of 8 digits stay valid.
- **Access grants follow the subset rule:** a non-super-admin who manages users or roles must hold every permission involved:
  - to manage a user: the target's roles and direct permissions;
  - to assign a role: that role's permissions;
  - to edit a role: its current and its new permissions.

  Enforce it in `UserPolicy`, `UserService` and `RoleService` through `PermissionService::missing()`. The UI disables what the actor cannot grant.
- **Headers:** strict CSP (self-hosted assets only, no CDNs), HSTS, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`.
  - Every inline `<script>`/`<style>` carries the CSP nonce (`Vite::cspNonce()`). Libraries that inject styles at
    runtime get it through `__webpack_nonce__`, set in `resources/js/app.tsx` from the `csp-nonce` meta tag.
- **Route permissions:** every route guarded by `permission:` or `can:` gets a row in
  `Tests\Support\AuthorizationHelpers::guardedRoutes()` in the same commit, or `RoutePermissionsTest` fails.
- **Rate limits:** every person and case-study detail, list and export route carries a limiter. `details` allows 120 a minute per user and counts prefetches.
- **Audit log:** create, update, delete, status change, export (including every letter print) and login.
  - Person-details views are queued on low priority.
  - They are written only through `App\Services\Persons\PersonViewService`, once per user and person per 5 minutes.
  - An export is audited with the rows actually written, also when the client disconnects mid-stream (`ignore_user_abort` plus `finally`); a person view releases its dedupe key when the queue dispatch fails.
  - A failed login records the target account id when the username matches an account, never the typed text.
- **DB errors:** every connection sets `mask_bindings_in_exception_messages`, so a failed query never puts a searched name or ID in a log.
- **Never:**
  - Trust a client header (`Purpose`, `Sec-Purpose`, `X-Inertia-*`) to skip or force an audit entry, a rate limit or an authorization check.
  - `dangerouslySetInnerHTML`.
  - Raw SQL built from user input (always bindings).
  - Mass assignment without `$fillable`.

## 7. Arabic, RTL and UI
- **Language:**
  - All UI text, validation messages, enum labels, PDFs and Excel exports are in Arabic.
  - `<html dir="rtl" lang="ar">`.
  - Excel sheets are RTL. All Excel formatting comes from `ExcelStreamWriter` (`config/export.php`); never restyle per export:
    - font Sakkal Majalla, size 16, for all text (the name is only written into the file, never embedded);
    - no information block: no table name, filters, exporter or time in the file (decision of 2026-11-26; the audit log keeps them), so row 1 is the header;
    - header row bold on a yellow fill (`FFFF00`) and frozen;
    - every cell centred horizontally and vertically;
    - thin black borders on every table cell, header and data (`export.excel.border_color`);
    - column widths per column: wide for names and free text, narrow for dates, numbers, status and currency (`export.excel.column_kinds`, keyed by the definition's column keys);
    - national ID and phone columns written as text (the `$textColumns` argument), so the leading zero stays.
    - coloured cells are allowed ONLY through the definition-level opt-in `HasTableStyle`/`TableStyle` (`app/Services/Export`); the shared look above stays the default. The monthly budget report uses it to match the committee's sheet.
  - Report PDFs show only the report title and a fully bordered table, no filters, exporter or time block. Exception (owner decision): the monthly budget report keeps a print-time line `التاريخ : dd-mm-yyyy  h:mm ص/م` above its title (via `ProvidesReportHeading`), and may be coloured through `HasTableStyle`.
  - PDFs are RTL (`dir="rtl"`) and embed an Arabic font with correct letter joining (mPDF `autoArabic`/OTL). Never commit a font without an open licence. A licensed font such as Sakkal Majalla may be used only from a server path set in config, never committed.
- **Layout:** use logical utilities (`ms-*`, `me-*`, `ps-*`, `pe-*`, `start-*`, `end-*`, `text-start`), never left/right.
- **Fonts:** a self-hosted Arabic font with an open license. PDFs embed an Arabic font so letters shape correctly.
- **Formatting:** Western digits in the UI. Letter dates are `dd-mm-yyyy`. Amounts always show their currency (USD/ILS) and are never summed across currencies.
- **Mobile-first:**
  - Tables become cards on small screens.
  - ID fields use `inputmode="numeric"`.
  - Touch targets are large.
- **PWA service worker:** caches static assets only. Pages and API data are NetworkOnly.

## 8. Quality gates (run before every PR)
- **Tests:** `composer test` (clears config, runs `pint --test`, then `php artisan test` with Pest), including `tests/Arch` and EXPLAIN tests against MySQL. Run it against your own `*_testing` database. The `tests/Perf` tests are not in any suite: seed the 100K persons first, then run `php artisan test --testsuite=Perf` (they self-skip on an empty `persons` table).
- **PHP:** `vendor/bin/pint --test` (`composer lint` fixes) and `vendor/bin/phpstan analyse` (Larastan, level 6, config in `phpstan.neon`; also `composer analyse`). No baseline: fix the code.
- **Routes first:** run `php artisan wayfinder:generate --with-form` before `npm run types`, `npm run lint` and `npm run build`; they fail on a fresh tree without the generated routes.
- **Frontend:** `npm test` (Vitest), `npm run types`, `npm run lint` (`npm run lint:check` only checks; it also rejects physical Tailwind classes such as `ml-*`, `text-left`), `npm run build` (also checks the initial-JS bundle budget); also `npm run format:check`.
- **Interaction tests:** `*.test.tsx` files run under jsdom through a first-line `// @vitest-environment jsdom` (all other tests stay in `node`); use `fireEvent` with `@testing-library/react`, import `@/test/dom` for the jsdom gaps, and mock Inertia with `inertiaMock()` from `@/test/inertia`.
- **Everything at once:** `composer ci:check`.
- **Audits:** `composer audit` and `npm audit --audit-level=high`.
- **CI:** `.github/workflows/ci.yml` runs all of the above on MySQL 8.4 and Redis 7 (test database `aijtimaeia_testing`, `REQUIRE_REDIS=true` so the Redis separation test cannot skip). The sensitive-data workflow stays separate.
- **EXPLAIN tests:** use the `Tests\Support\ExplainAssertions` trait (`assertUsesIndex()`, `assertNoFullScan()`) in `tests/Feature/Explain`.
- **Tests with a logged-in user:** use `User::factory()`.
- **Data safety:** `php scripts/check-sensitive-data.php --all`.
- **New behaviour comes with tests:** unit tests for helpers and services, feature tests for routes, including a 403 test for every route without its permission.
- **Feature PRs add flow tests:** every feature PR adds its Pest flow test (one test that walks the whole story through HTTP routes, in `tests/Feature/Flows`) and its Playwright specs under `tests/e2e`, and adds its rows to `docs/TEST_SCENARIOS.md`. They run only on fake seeded data (`E2eSeeder`, which refuses any database not ending in `_testing`); `.github/workflows/e2e.yml` runs them.

## 9. Git workflow
- **Branches:** one per issue, `<type>/<issue-number>-<slug>`, e.g. `feat/23-person-search`.
- **Commits:** Conventional Commits in English, e.g. `feat(search): add deferred join paging`.
- **PRs:**
  - The body contains `Closes #<n>`, what changed, how it was tested and any new dependency with its reason.
  - Reviewed before a squash merge into `main`.
- **Deploy:** `php artisan migrate --force` is a separate, deliberate deploy step; no container start, script or job runs it automatically.
- **Never commit:** `.env`, data files, generated exports, or anything the sensitive-data check rejects.
