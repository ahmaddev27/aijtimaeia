import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { THROTTLED_MESSAGE } from '@/lib/request-errors';

/**
 * Stays on the page when the public link refuses a check or a submit with 429, until the next attempt starts. A toast
 * alone was easy to miss, and the page looked frozen (#327).
 */
export function ThrottleNotice() {
    const [throttled, setThrottled] = useState(false);

    useEffect(() => {
        const stopInvalid = router.on('httpException', (event) => {
            setThrottled(event.detail.response.status === 429);
        });
        const stopStart = router.on('start', () => setThrottled(false));

        return () => {
            stopInvalid();
            stopStart();
        };
    }, []);

    if (!throttled) {
        return null;
    }

    return (
        <Alert variant="destructive" role="alert">
            <AlertDescription>{THROTTLED_MESSAGE}</AlertDescription>
        </Alert>
    );
}
