import path from 'node:path';
import { fileURLToPath } from 'node:url';

/** The fake accounts E2eSeeder creates, one per role. Every account shares the password in E2E_PASSWORD. */
export const ROLES = {
    super: 'e2e.super',
    manager: 'e2e.manager',
    researcher: 'e2e.researcher',
    approver: 'e2e.approver',
    reports: 'e2e.reports',
    viewer: 'e2e.viewer',
    studies: 'e2e.studies',
    gov_a: 'e2e.gov_a',
    gov_b: 'e2e.gov_b',
    staff: 'e2e.staff',
} as const;

export type Role = keyof typeof ROLES;

export const STATE_DIR = path.join(
    path.dirname(fileURLToPath(import.meta.url)),
    '..',
    '.state',
);

/**
 * The slot of the running worker. Two workers that share one session race on it: each request saves the whole session
 * back, so a flash written by one test (the PDF a new letter downloads) can be overwritten by the other worker's request.
 * Each parallel worker therefore gets its own session per role. Playwright sets the index in every worker process.
 */
function currentSlot(): number {
    return Number(process.env.TEST_PARALLEL_INDEX ?? 0);
}

/** The saved browser session of a role for one worker slot (written by global setup through the real login form). */
export function stateFile(role: Role, slot = currentSlot()): string {
    return path.join(STATE_DIR, `${role}.${slot}.session.json`);
}

export function password(): string {
    const value = process.env.E2E_PASSWORD ?? '';

    if (value.length < 16) {
        throw new Error('Set E2E_PASSWORD (the seeded accounts password).');
    }

    return value;
}
