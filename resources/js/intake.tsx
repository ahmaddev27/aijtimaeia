import { createInertiaApp, router } from '@inertiajs/react';
import type { ResolvedComponent } from '@inertiajs/react';
import { DirectionProvider } from '@radix-ui/react-direction';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { TooltipProvider } from '@/components/ui/tooltip';
import '../css/app.css';
import { toast } from '@/hooks/use-toast';
import { focusFirstErrorSoon } from '@/lib/form-errors';
import { NETWORK_ERROR_MESSAGE, THROTTLED_MESSAGE } from '@/lib/request-errors';
import { resolvePage } from '@/lib/resolve-page';

// The public links (help request, martyr update): their own entry, so it carries no navigation, no sign-in code, no service worker and no
// internal route list. Only the pages of pages/intake can be resolved.
const FAILED_MESSAGE = 'حدث خطأ غير متوقع. حاول مرة أخرى.';

const cspNonce = document
    .querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')
    ?.getAttribute('content');

if (cspNonce) {
    (globalThis as { __webpack_nonce__?: string }).__webpack_nonce__ = cspNonce;
}

createInertiaApp({
    title: (title) => title || 'لجنة الشؤون الاجتماعية',
    nonce: cspNonce || undefined,
    resolve: (name) =>
        resolvePage(
            import.meta.glob<{ default: ResolvedComponent }>([
                './pages/intake/*.tsx',
                '!./pages/intake/*.test.tsx',
            ]),
            name,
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

router.on('httpException', (event) => {
    event.preventDefault();
    toast.error(
        event.detail.response.status === 429
            ? THROTTLED_MESSAGE
            : FAILED_MESSAGE,
    );
});

router.on('networkError', (event) => {
    event.preventDefault();
    toast.error(NETWORK_ERROR_MESSAGE);
});

// After a refused submit, take the member to the first field with an error.
router.on('error', () => focusFirstErrorSoon());
