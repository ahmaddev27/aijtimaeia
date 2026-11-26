import { createInertiaApp, router } from '@inertiajs/react';
import { DirectionProvider } from '@radix-ui/react-direction';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { TooltipProvider } from '@/components/ui/tooltip';
import '../css/app.css';
import { initializeTheme } from '@/hooks/use-appearance';
import { registerServiceWorker } from '@/lib/pwa';
import { login } from '@/routes';

// react-remove-scroll / react-style-singleton (Radix Dialog, Dropdown, Select) inject <style>
// tags at runtime and read this global (via get-nonce) so the CSP nonce covers them.
const cspNonce = document
    .querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')
    ?.getAttribute('content');

if (cspNonce) {
    (globalThis as { __webpack_nonce__?: string }).__webpack_nonce__ = cspNonce;
}

const appName = import.meta.env.VITE_APP_NAME || 'إدارة المساعدات الاجتماعية';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.tsx`,
            import.meta.glob([
                './pages/**/*.tsx',
                '!./pages/**/*.test.tsx',
            ]),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <StrictMode>
                <DirectionProvider dir="rtl">
                    <TooltipProvider delayDuration={0}>
                        <App {...props} />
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

// Fallback for a 419 the server could not turn into a redirect (e.g. a proxy page).
router.on('invalid', (event) => {
    if (event.detail.response.status === 419) {
        event.preventDefault();
        router.visit(login());
    }
});
