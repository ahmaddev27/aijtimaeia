import type {
    LetterDetail,
    LetterName,
    LetterRow,
} from '@/pages/governorate/letters/types';

export type { Paged } from '@/pages/governorate/letters/types';

export type IncomingStatus = 'new' | 'processing' | 'finished';

export type IncomingLetterRow = LetterRow & {
    status: IncomingStatus;
    status_label: string;
};

export type IncomingLetterName = LetterName & { processed: boolean };

export type IncomingLetterDetail = Omit<LetterDetail, 'names'> & {
    status: IncomingStatus;
    status_label: string;
    names: IncomingLetterName[];
};

export type IncomingFilters = {
    governorate_id?: string;
    date_from?: string;
    date_to?: string;
    status?: string;
};
