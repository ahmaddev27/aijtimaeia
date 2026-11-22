/** Permission names held by each role, keyed by role id. */
export type Selection = Record<number, string[]>;

export function toggleSelection(
    selection: Selection,
    roleId: number,
    permission: string,
    on: boolean,
): Selection {
    const current = selection[roleId] ?? [];
    const without = current.filter((name) => name !== permission);

    return { ...selection, [roleId]: on ? [...without, permission] : without };
}

const sameSet = (a: string[], b: string[]): boolean =>
    a.length === b.length && a.every((name) => b.includes(name));

/** Only the roles whose permissions differ from the saved state. */
export function changedRoles(saved: Selection, draft: Selection): Selection {
    return Object.fromEntries(
        Object.entries(draft).filter(
            ([id, names]) => !sameSet(saved[Number(id)] ?? [], names),
        ),
    );
}
