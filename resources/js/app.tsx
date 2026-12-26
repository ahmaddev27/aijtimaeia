import { createInertiaApp, router } from '@inertiajs/react';
import type { ResolvedComponent } from '@inertiajs/react';
import { DirectionProvider } from '@radix-ui/react-direction';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { ConfirmProvider } from '@/components/confirm-provider';
import { TooltipProvider } from '@/components/ui/tooltip';
import '../css/app.css';
import { initializeTheme } from '@/hooks/use-appearance';
import { toast } from '@/hooks/use-toast';
import { focusFirstErrorSoon } from '@/lib/form-errors';
import { registerServiceWorker } from '@/lib/pwa';
import { startPwaStatus } from '@/lib/pwa-status';
import {
    NETWORK_ERROR_MESSAGE,
    responseErrorMessage,
} from '@/lib/request-errors';
import { resolvePage } from '@/lib/resolve-page';
import { login } from '@/routes';

// react-remove-scroll / react-style-singleton (Radix Dialog, Dropdown, Select) inject <style>
// tags at runtime and read this global (via get-nonce) so the CSP nonce covers them.
const cspNonce = document
    .querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')
    ?.getAttribute('content');

if (cspNonce) {
    (globalThis as { __webpack_nonce__?: string }).__webpack_nonce__ = cspNonce;
}

const appName = import.meta.env.VITE_APP_NAME || 'اللجنة الاجتماعية';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    nonce: cspNonce || undefined,
    resolve: (name) =>
        resolvePage(
            import.meta.glob<{ default: ResolvedComponent }>([
                './pages/**/*.tsx',
                '!./pages/**/*.test.tsx',
            ]),
            name,
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <StrictMode>
                <DirectionProvider dir="rtl">
                    <TooltipProvider delayDuration={0}>
                        <ConfirmProvider>
                            <App {...props} />
                        </ConfirmProvider>
                    </TooltipProvider>
                </DirectionProvider>
            </StrictMode>,
        );
    },
    progress: {
        color: '#4B5563',
        includeCSS: false,
    },
});

// This will set light / dark mode on load...
initializeTheme();

registerServiceWorker();

// A development build has no manifest to compare with.
startPwaStatus({ entryUrl: import.meta.env.PROD ? import.meta.url : null });

// A response Inertia cannot show as a page: 419 logs in again, anything else gets one Arabic notice
// instead of the raw error page in a modal.
router.on('httpException', (event) => {
    const { status } = event.detail.response;

    event.preventDefault();

    if (status === 419) {
        router.visit(login());

        return;
    }

    toast.error(responseErrorMessage(status));
});

// The request never got an answer (network down, server unreachable).
router.on('networkError', (event) => {
    event.preventDefault();
    toast.error(NETWORK_ERROR_MESSAGE);
});

// After a failed submit, take the user to the first field with an error.
router.on('error', () => focusFirstErrorSoon());
