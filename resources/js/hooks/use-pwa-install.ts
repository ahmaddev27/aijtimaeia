import { useEffect, useState } from 'react';
import { isIosDevice, isStandaloneDisplay } from '@/lib/pwa';

type InstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

type PwaInstall = {
    canInstall: boolean;
    showIosHint: boolean;
    install: () => Promise<void>;
};

export function usePwaInstall(): PwaInstall {
    const [prompt, setPrompt] = useState<InstallPromptEvent | null>(null);
    const [showIosHint] = useState(
        () =>
            isIosDevice(navigator.userAgent, navigator.maxTouchPoints) &&
            !isStandaloneDisplay(),
    );

    useEffect(() => {
        const onPrompt = (event: Event) => {
            event.preventDefault();
            setPrompt(event as InstallPromptEvent);
        };
        const onInstalled = () => setPrompt(null);

        window.addEventListener('beforeinstallprompt', onPrompt);
        window.addEventListener('appinstalled', onInstalled);

        return () => {
            window.removeEventListener('beforeinstallprompt', onPrompt);
            window.removeEventListener('appinstalled', onInstalled);
        };
    }, []);

    const install = async () => {
        if (!prompt) {
            return;
        }

        await prompt.prompt();
        await prompt.userChoice;
        setPrompt(null);
    };

    return { canInstall: prompt !== null, showIosHint, install };
}
