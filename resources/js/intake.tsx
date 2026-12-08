import { createInertiaApp, router } from '@inertiajs/react';
import { DirectionProvider } from '@radix-ui/react-direction';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { TooltipProvider } from '@/components/ui/tooltip';
import '../css/app.css';
import { toast } from '@/hooks/use-toast';
import { NETWORK_ERROR_MESSAGE } from '@/lib/request-errors';

// The public request link: its own entry, so it carries no navigation, no sign-in code, no service worker and no
// internal route list. Only the pages of pages/intake can be resolved.
const THROTTLED_MESSAGE = 'طلبات كثيرة في وقت قصير. حاول بعد قليل.';
const FAILED_MESSAGE = 'حدث خطأ غير متوقع. حاول مرة أخرى.';

const cspNonce = document
    .querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')
    ?.getAttribute('content');

if (cspNonce) {
    (globalThis as { __webpack_nonce__?: string }).__webpack_nonce__ = cspNonce;
}

createInertiaApp({
    title: (title) => title || 'طلب مساعدة',
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.tsx`,
            import.meta.glob([
                './pages/intake/*.tsx',
                '!./pages/intake/*.test.tsx',
            ]),
        ),
    setup({ el, App, props }) {
        createRoot(el).render(
            <StrictMode>
                <DirectionProvider dir="rtl">
                    <TooltipProvider delayDuration={0}>
                        <App {...props} />
                    </TooltipProvider>
                </DirectionProvider>
            </StrictMode>,
        );
    },
    progress: false,
});

router.on('invalid', (event) => {
    event.preventDefault();
    toast.error(
        event.detail.response.status === 429
            ? THROTTLED_MESSAGE
            : FAILED_MESSAGE,
    );
});

router.on('exception', (event) => {
    event.preventDefault();
    toast.error(NETWORK_ERROR_MESSAGE);
});
