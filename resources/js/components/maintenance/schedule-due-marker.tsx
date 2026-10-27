import { DueMarker } from '@/components/assets/child-items/due-marker';
import type { DueMarkerState } from '@/components/assets/child-items/due-marker';

/** Keadaan jatuh tempo Jadwal Pemeliharaan dari server (`MaintenanceDueState`, 6.4a). */
export type MaintenanceDueStateValue =
    | 'overdue'
    | 'due'
    | 'upcoming'
    | 'later'
    | 'none';

/**
 * SATU-SATUNYA pemetaan di klien dari `due_state` server ke penanda `DueMarker` (checkpoint 6.4b, K-4).
 * Klien TIDAK menghitung apa pun: tidak ada tanggal "hari ini" dan tidak ada perbandingan tanggal di
 * sini; hari datang dari server. `DueMarker` dipakai apa adanya:
 *
 * - `overdue` -> "Lewat · N hari"; `due` -> "Jatuh tempo hari ini" (0 hari); `upcoming` -> "Mendekati · N hari";
 * - `later` -> "Aman";
 * - `none` pada jadwal nonaktif -> "Nonaktif"; `none` pada jadwal aktif (mis. aset berstatus milik proses) -> "—".
 */
export function scheduleMarkerProps(
    dueState: MaintenanceDueStateValue,
    isActive: boolean,
    daysRemaining: number | null,
    daysOverdue: number | null,
): { state: DueMarkerState; days: number | null; isActive: boolean } {
    switch (dueState) {
        case 'overdue':
            return { state: 'overdue', days: daysOverdue, isActive: true };
        case 'due':
            return { state: 'approaching', days: 0, isActive: true };
        case 'upcoming':
            return {
                state: 'approaching',
                days: daysRemaining,
                isActive: true,
            };
        case 'later':
            return { state: 'normal', days: daysRemaining, isActive: true };
        default:
            return { state: 'none', days: null, isActive };
    }
}

/**
 * Penanda tenggat Jadwal Pemeliharaan: `DueMarker` Item Anak Tipe A dipakai ulang tanpa perubahan
 * (K-4; C21 tetap OPEN). BUKAN Kanal 1/2/3: tidak dipasang di header Detail Aset maupun Daftar Aset.
 */
export function ScheduleDueMarker({
    dueState,
    isActive,
    daysRemaining,
    daysOverdue,
    className,
}: {
    dueState: MaintenanceDueStateValue;
    isActive: boolean;
    daysRemaining: number | null;
    daysOverdue: number | null;
    className?: string;
}) {
    const marker = scheduleMarkerProps(
        dueState,
        isActive,
        daysRemaining,
        daysOverdue,
    );

    return (
        <DueMarker
            state={marker.state}
            days={marker.days}
            isActive={marker.isActive}
            isFinished={false}
            className={className}
        />
    );
}
