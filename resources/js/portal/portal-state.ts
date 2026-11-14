import { useTranslation } from '@/lib/translations';

/** Keadaan baris kerja dari server (`VendorWorkState`); klien tidak menurunkannya sendiri. */
export type WorkState = 'not_started' | 'in_progress' | 'finished';

/** Label keadaan (teks biasa, bukan `StatusBadge`; grup `portal`). Keadaan tak dikenal ditampilkan apa adanya. */
export function useStateLabel() {
    const t = useTranslation();

    return (state: string): string => {
        switch (state) {
            case 'not_started':
                return t('state.not_started');
            case 'in_progress':
                return t('state.in_progress');
            case 'finished':
                return t('state.finished');
            default:
                return state;
        }
    };
}
