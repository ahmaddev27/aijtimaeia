import { cloneElement, lazy, Suspense, useState } from 'react';
import type {
    ComponentType,
    KeyboardEvent,
    ReactElement,
    ReactNode,
} from 'react';

/** What the loaded menu receives besides its own props: the trigger to wrap and "open at once". */
export type LazyMenuBase = {
    trigger: ReactElement;
    defaultOpen?: boolean;
};

type TriggerProps = {
    onClick?: () => void;
    onKeyDown?: (event: KeyboardEvent) => void;
    onPointerEnter?: () => void;
    onFocus?: () => void;
};

const OPEN_KEYS = ['Enter', ' ', 'ArrowDown'];

/**
 * A Radix menu that is not loaded with the page. Until it is wanted, the trigger is a plain
 * button of the same look; the first click, Enter, Space or arrow-down loads the menu and opens
 * it as soon as it arrives, so no first interaction is lost. Hover and focus load it early.
 */
export function createLazyMenu<P extends object>(
    load: () => Promise<{ default: ComponentType<P & LazyMenuBase> }>,
): (props: P & { trigger: ReactElement<TriggerProps> }) => ReactNode {
    const Menu = lazy(load);

    return function LazyMenu({ trigger, ...rest }) {
        const [requested, setRequested] = useState(false);
        const request = () => setRequested(true);
        const warm = () => void load();
        const placeholder = cloneElement(trigger, {
            'aria-haspopup': 'menu',
            'aria-expanded': false,
            onClick: request,
            onKeyDown: (event: KeyboardEvent) => {
                if (OPEN_KEYS.includes(event.key)) {
                    event.preventDefault();
                    request();
                }
            },
            onPointerEnter: warm,
            onFocus: warm,
        } as TriggerProps);

        if (!requested) {
            return placeholder;
        }

        return (
            <Suspense fallback={placeholder}>
                <Menu {...(rest as unknown as P)} trigger={trigger} defaultOpen />
            </Suspense>
        );
    };
}
