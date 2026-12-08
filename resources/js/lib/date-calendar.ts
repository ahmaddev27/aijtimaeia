import { DATE_AFTER, todayIso } from '@/lib/date-input';

/** The month names the Levantine press and official letters use for the Gregorian calendar. */
export const MONTH_NAMES = [
    'كانون الثاني',
    'شباط',
    'آذار',
    'نيسان',
    'أيار',
    'حزيران',
    'تموز',
    'آب',
    'أيلول',
    'تشرين الأول',
    'تشرين الثاني',
    'كانون الأول',
] as const;

/** Indexed by Date#getDay (0 = Sunday); the calendar starts its week on Saturday. */
export const DAY_NAMES = [
    'الأحد',
    'الاثنين',
    'الثلاثاء',
    'الأربعاء',
    'الخميس',
    'الجمعة',
    'السبت',
] as const;

export const DAY_INITIALS = ['ح', 'ن', 'ث', 'ر', 'خ', 'ج', 'س'] as const;

/** The calendar grid works on local dates; Y-m-d maps to the local day, never through UTC. */
export function isoToDate(iso: string | null | undefined): Date | undefined {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso ?? '');

    if (!match) {
        return undefined;
    }

    const date = new Date(+match[1], +match[2] - 1, +match[3]);

    return Number.isNaN(date.getTime()) ? undefined : date;
}

export function dateToIso(date: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    const month = pad(date.getMonth() + 1);

    return `${date.getFullYear()}-${month}-${pad(date.getDate())}`;
}

/** Today in the business time zone as a local date, so the calendar and the server agree. */
export function todayDate(): Date {
    return isoToDate(todayIso()) as Date;
}

/** The first month the calendar can show: the server refuses everything up to 1900-01-01. */
export function calendarStart(): Date {
    return isoToDate(DATE_AFTER) as Date;
}

export type RangePreset = {
    key: string;
    label: string;
    from: string;
    to: string;
};

/** The ready-made periods of the range picker, computed from a Y-m-d "today". */
export function rangePresets(today: string = todayIso()): RangePreset[] {
    const now = isoToDate(today) as Date;
    const year = now.getFullYear();
    const month = now.getMonth();
    const span = (key: string, label: string, from: Date, to: Date) => ({
        key,
        label,
        from: dateToIso(from),
        to: dateToIso(to),
    });

    return [
        span('today', 'اليوم', now, now),
        span(
            'last7',
            'آخر 7 أيام',
            new Date(year, month, now.getDate() - 6),
            now,
        ),
        span(
            'thisMonth',
            'هذا الشهر',
            new Date(year, month, 1),
            new Date(year, month + 1, 0),
        ),
        span(
            'lastMonth',
            'الشهر الماضي',
            new Date(year, month - 1, 1),
            new Date(year, month, 0),
        ),
        span(
            'thisYear',
            'هذه السنة',
            new Date(year, 0, 1),
            new Date(year, 11, 31),
        ),
    ];
}
