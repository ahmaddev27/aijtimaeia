import { createInertiaApp } from '@inertiajs/react';
import createServer from '@inertiajs/react/server';
import { DirectionProvider } from '@radix-ui/react-direction';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import ReactDOMServer from 'react-dom/server';
import { TooltipProvider } from '@/components/ui/tooltip';

const appName = import.meta.env.VITE_APP_NAME || 'إدارة المساعدات الاجتماعية';

createServer((page) =>
    createInertiaApp({
        page,
        render: ReactDOMServer.renderToString,
        title: (title) => (title ? `${title} - ${appName}` : appName),
        resolve: (name) =>
            resolvePageComponent(
                `./pages/${name}.tsx`,
                import.meta.glob([
                    './pages/**/*.tsx',
                    '!./pages/**/*.test.tsx',
                ]),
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
