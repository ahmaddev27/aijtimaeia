import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { actionIcons } from '@/lib/action-icons';

/** A moon in light mode and a sun in dark mode; "system" flips to the opposite of what is on screen. */
export function ThemeToggle() {
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';

    return (
        <Button
            variant="ghost"
            size="icon"
            className="size-11 md:size-9"
            icon={isDark ? actionIcons.lightMode : actionIcons.darkMode}
            aria-label={isDark ? 'الوضع النهاري' : 'الوضع الليلي'}
            onClick={() => updateAppearance(isDark ? 'light' : 'dark')}
        />
    );
}
