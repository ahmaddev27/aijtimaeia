import { usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    const { name: appName } = usePage().props;

    return (
        <>
            <AppLogoIcon className="size-8 shrink-0 object-contain" />
            <div className="ms-1 grid flex-1 text-start text-sm">
                <span
                    title={appName}
                    className="line-clamp-2 leading-tight font-bold"
                >
                    {appName}
                </span>
            </div>
        </>
    );
}
