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

/** The saved browser session of a role (written once by global setup through the real login form). */
export function stateFile(role: Role): string {
    return path.join(STATE_DIR, `${role}.session.json`);
}

export function password(): string {
    const value = process.env.E2E_PASSWORD ?? '';

    if (value.length < 16) {
        throw new Error('Set E2E_PASSWORD (the seeded accounts password).');
    }

    return value;
}
