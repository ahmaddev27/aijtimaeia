import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

/** For render-prop forms (`<Form>`), where a hook cannot be called: drop it inside the form. */
export function UnsavedChangesGuard({ dirty }: { dirty: boolean }) {
    useUnsavedChanges(dirty);

    return null;
}
