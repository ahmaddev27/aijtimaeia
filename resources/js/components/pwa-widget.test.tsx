// @vitest-environment jsdom
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

const DESKTOP = 'Mozilla/5.0 (X11; Linux x86_64)';
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0)';

let stop: () => void;

const reload = vi.fn();

/** Fresh store and components, so no test sees the previous one's state. */
async function setup({ userAgent = DESKTOP, newBuild = false } = {}) {
    vi.resetModules();
    vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue(userAgent);
    vi.spyOn(document, 'visibilityState', 'get').mockReturnValue('visible');
    const store = await import('@/lib/pwa-status');
    const { PwaWidget } = await import('@/components/pwa-widget');
    const { PwaAppSection } = await import('@/components/pwa-app-section');
    const { InstallAppButton } =
        await import('@/components/install-app-button');
    const { Toaster } = await import('@/components/toaster');
    const { TooltipProvider } = await import('@/components/ui/tooltip');
    const { markFormDirty } = await import('@/hooks/use-dirty-forms');
    const menu = await import('@/components/ui/dropdown-menu');

    stop = store.startPwaStatus({
        entryUrl: newBuild
            ? 'http://localhost/build/assets/app-old111.js'
            : null,
        reload,
        fetcher: async () =>
            new Response(
                JSON.stringify({
                    'resources/js/app.tsx': { file: 'assets/app-new222.js' },
                }),
            ),
    });

    const mount = (...extra: ReactNode[]) =>
        render(
            <TooltipProvider>
                <PwaWidget />
                <Toaster />
                {extra}
            </TooltipProvider>,
        );

    /** The account menu content, mounted only when the menu is opened. */
    const openMenu = () => (
        <menu.DropdownMenu key="menu" defaultOpen>
            <menu.DropdownMenuTrigger>menu</menu.DropdownMenuTrigger>
            <menu.DropdownMenuContent>
                <InstallAppButton />
            </menu.DropdownMenuContent>
        </menu.DropdownMenu>
    );

    return { store, mount, openMenu, markFormDirty, PwaAppSection };
}

function offerInstall() {
    const event = Object.assign(new Event('beforeinstallprompt'), {
        prompt: vi.fn(async () => {}),
        userChoice: Promise.resolve({ outcome: 'accepted' as const }),
    });
    act(() => {
        window.dispatchEvent(event);
    });

    return event;
}

async function findUpdate() {
    await act(async () => {
        document.dispatchEvent(new Event('visibilitychange'));
    });
    await screen.findByText('يتوفر تحديث جديد');
}

const trigger = () => document.querySelector('[data-test="pwa-trigger"]');
const openCard = () => fireEvent.click(trigger() as Element);
const card = () => within(screen.getByRole('dialog'));
const press = (name: string) =>
    fireEvent.click(card().getByRole('button', { name }));

beforeEach(() => {
    localStorage.clear();
    reload.mockReset();
});

afterEach(() => {
    cleanup();
    stop();
    vi.restoreAllMocks();
});

describe('PwaWidget', () => {
    it('renders no control while there is nothing to offer', async () => {
        const { mount } = await setup();
        mount();

        expect(trigger()).toBeNull();
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('offers install with a named trigger and a card that prompts', async () => {
        const { mount } = await setup();
        mount();
        const event = offerInstall();

        expect(trigger()?.getAttribute('aria-label')).toBe(
            'تثبيت التطبيق متاح',
        );
        openCard();
        expect(
            screen.getByRole('dialog', { name: 'تثبيت التطبيق' }),
        ).toBeTruthy();
        card().getByText('ثبّت النظام على جهازك ليفتح كتطبيق مستقل.');

        await act(async () => press('تثبيت'));

        expect(event.prompt).toHaveBeenCalledOnce();
        expect(trigger()).toBeNull();
    });

    it('removes the trigger after «لاحقاً»', async () => {
        const { mount } = await setup();
        mount();
        offerInstall();
        openCard();

        press('لاحقاً');

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(trigger()).toBeNull();
    });

    it('explains the two iOS steps and hides them after «فهمت»', async () => {
        const { mount } = await setup({ userAgent: IPHONE });
        mount();
        openCard();

        card().getByText('1. اضغط زر المشاركة في المتصفح.');
        card().getByText('2. اختر «إضافة إلى الشاشة الرئيسية».');
        expect(card().queryByRole('button', { name: 'تثبيت' })).toBeNull();

        press('فهمت');

        expect(trigger()).toBeNull();
    });

    it('updates only from the card, never from the notice', async () => {
        const { mount } = await setup({ newBuild: true });
        mount();
        await findUpdate();

        fireEvent.click(screen.getByRole('button', { name: 'تحديث' }));

        expect(
            screen.getByRole('dialog', { name: 'تحديث جديد متوفر' }),
        ).toBeTruthy();
        expect(screen.queryByText('يتوفر تحديث جديد')).toBeNull();
        expect(card().queryByText(/تعديلات لم تُحفظ/)).toBeNull();
        expect(reload).not.toHaveBeenCalled();

        press('تحديث الآن');

        expect(reload).toHaveBeenCalledOnce();
    });

    it('warns about unsaved input before an update', async () => {
        const { mount, markFormDirty } = await setup({ newBuild: true });
        mount();
        await findUpdate();
        act(() => {
            markFormDirty();
        });

        openCard();

        card().getByText('في هذه الصفحة تعديلات لم تُحفظ بعد.');
    });

    it('keeps the update trigger after «لاحقاً»', async () => {
        const { mount } = await setup({ newBuild: true });
        mount();
        await findUpdate();
        openCard();

        press('لاحقاً');

        expect(trigger()?.getAttribute('aria-label')).toBe('تحديث متوفر');
        expect(screen.queryByText('يتوفر تحديث جديد')).toBeNull();
        expect(reload).not.toHaveBeenCalled();
    });

    it('announces the install offer politely, once', async () => {
        const { mount } = await setup();
        const view = mount();
        offerInstall();

        expect(screen.getByRole('status').getAttribute('aria-live')).toBe(
            'polite',
        );
        fireEvent.click(screen.getByRole('button', { name: 'إغلاق الإشعار' }));
        view.unmount();
        mount();
        offerInstall();

        expect(screen.queryByText('ثبّت النظام على جهازك')).toBeNull();
    });
});

describe('the quiet entries', () => {
    it('offers install in a menu opened after the event fired', async () => {
        const { mount, openMenu } = await setup();
        const view = mount();
        offerInstall();
        view.unmount();

        mount(openMenu());
        fireEvent.click(
            screen.getByRole('menuitem', { name: 'تثبيت التطبيق' }),
        );

        expect(
            screen.getByRole('dialog', { name: 'تثبيت التطبيق' }),
        ).toBeTruthy();
    });

    it('keeps the settings action after the offer was waved away', async () => {
        const { store, mount, PwaAppSection } = await setup();
        mount(<PwaAppSection key="section" />);
        offerInstall();
        act(() => store.snoozeInstall());

        expect(trigger()).toBeNull();
        const section = screen.getByRole('region', { name: 'التطبيق' });
        within(section).getByRole('button', { name: 'تثبيت' });
    });

    it('says when the app is installed', async () => {
        const { mount, PwaAppSection } = await setup();
        mount(<PwaAppSection key="section" />);

        act(() => {
            window.dispatchEvent(new Event('appinstalled'));
        });

        screen.getByText('التطبيق مثبّت على هذا الجهاز.');
    });
});
