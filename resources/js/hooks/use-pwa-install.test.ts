import { beforeEach, describe, expect, it, vi } from 'vitest';

// Minimal hook harness: the suite runs in a node environment without a DOM renderer.
const hooks = vi.hoisted(() => ({
    states: [] as unknown[],
    cursor: 0,
    effects: [] as (() => void | (() => void))[],
    useRender: () => {},
}));

vi.mock('react', () => ({
    useState: <T>(initial: T | (() => T)) => {
        const index = hooks.cursor++;

        if (!(index in hooks.states)) {
            hooks.states[index] =
                typeof initial === 'function'
                    ? (initial as () => T)()
                    : initial;
        }

        return [
            hooks.states[index],
            (value: T) => {
                hooks.states[index] = value;
            },
        ];
    },
    useEffect: (effect: () => void | (() => void)) => {
        hooks.effects.push(effect);
    },
}));

const isIosDevice = vi.hoisted(() => vi.fn());
const isStandaloneDisplay = vi.hoisted(() => vi.fn());
vi.mock('@/lib/pwa', () => ({ isIosDevice, isStandaloneDisplay }));

import { usePwaInstall } from './use-pwa-install';

// Test harness: drives the hook outside React with a fake hooks runtime.
/* eslint-disable react-hooks/immutability */
function useRender() {
    hooks.cursor = 0;
    hooks.effects = [];

    return usePwaInstall();
}
/* eslint-enable react-hooks/immutability */

function installPromptEvent() {
    const event = new Event('beforeinstallprompt');

    return Object.assign(event, {
        prompt: vi.fn().mockResolvedValue(undefined),
        userChoice: Promise.resolve({ outcome: 'accepted' as const }),
    });
}

describe('usePwaInstall', () => {
    const target = new EventTarget();

    beforeEach(() => {
        hooks.states = [];
        isIosDevice.mockReturnValue(false);
        isStandaloneDisplay.mockReturnValue(false);
        vi.stubGlobal('window', {
            addEventListener: target.addEventListener.bind(target),
            removeEventListener: target.removeEventListener.bind(target),
            dispatchEvent: target.dispatchEvent.bind(target),
        });
        vi.stubGlobal('navigator', { userAgent: 'x', maxTouchPoints: 0 });
    });

    it('captures beforeinstallprompt and offers install', async () => {
        useRender();
        const cleanup = hooks.effects[0]() as () => void;
        const event = installPromptEvent();
        window.dispatchEvent(event);

        const result = useRender();
        expect(result.canInstall).toBe(true);

        await result.install();
        expect(event.prompt).toHaveBeenCalledOnce();
        expect(useRender().canInstall).toBe(false);
        cleanup();
    });

    it('clears the prompt on appinstalled', () => {
        useRender();
        const cleanup = hooks.effects[0]() as () => void;
        window.dispatchEvent(installPromptEvent());
        expect(useRender().canInstall).toBe(true);

        window.dispatchEvent(new Event('appinstalled'));
        expect(useRender().canInstall).toBe(false);
        cleanup();
    });

    it('stops listening after cleanup', () => {
        useRender();
        const cleanup = hooks.effects[0]() as () => void;
        cleanup();
        window.dispatchEvent(installPromptEvent());

        expect(useRender().canInstall).toBe(false);
    });

    it('shows the iOS hint only on iOS outside standalone mode', () => {
        isIosDevice.mockReturnValue(true);
        expect(useRender().showIosHint).toBe(true);

        hooks.states = [];
        isStandaloneDisplay.mockReturnValue(true);
        expect(useRender().showIosHint).toBe(false);
    });

    it('does nothing when install is called without a prompt', async () => {
        await expect(useRender().install()).resolves.toBeUndefined();
    });
});
