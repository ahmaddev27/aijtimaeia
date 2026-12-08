import type { ReactNode } from 'react';
import { Toaster } from '@/components/toaster';

type Props = {
    /** The letterhead image of the letter settings; null hides it. */
    letterheadUrl: string | null;
    children: ReactNode;
};

/** The frame of every public page: the letterhead image alone, then the committee heading as real text. */
export default function IntakeLayout({ letterheadUrl, children }: Props) {
    return (
        <main className="mx-auto flex min-h-svh w-full max-w-2xl flex-col gap-6 px-4 py-6">
            {letterheadUrl && (
                <img
                    src={letterheadUrl}
                    alt=""
                    className="mx-auto h-auto max-h-44 w-full object-contain"
                />
            )}
            <h1 className="text-center text-xl font-bold">
                لجنة الشؤون الاجتماعية
            </h1>
            {children}
            <Toaster />
        </main>
    );
}
