import { createInertiaApp } from '@inertiajs/react';
import type { ResolvedComponent } from '@inertiajs/react';
import createServer from '@inertiajs/react/server';
import { DirectionProvider } from '@radix-ui/react-direction';
import ReactDOMServer from 'react-dom/server';
import { TooltipProvider } from '@/components/ui/tooltip';
import { resolvePage } from '@/lib/resolve-page';

const appName = import.meta.env.VITE_APP_NAME || 'اللجنة الاجتماعية';

createServer((page) =>
    createInertiaApp({
        page,
        render: ReactDOMServer.renderToString,
        title: (title) => (title ? `${title} - ${appName}` : appName),
        resolve: (name) =>
            resolvePage(
                import.meta.glob<{ default: ResolvedComponent }>([
                    './pages/**/*.tsx',
                    '!./pages/**/*.test.tsx',
                ]),
                name,
            ),
        setup: ({ App, props }) => {
            return (
                <DirectionProvider dir="rtl">
                    <TooltipProvider delayDuration={0}>
                        <App {...props} />
                    </TooltipProvider>
                </DirectionProvider>
            );
        },
    }),
);
