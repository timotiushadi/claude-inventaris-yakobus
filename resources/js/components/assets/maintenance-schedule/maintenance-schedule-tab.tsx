import { TriangleAlert } from 'lucide-react';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { AssetFormSection } from '@/components/assets/asset-form-section';
import { ScheduleDueMarker } from '@/components/maintenance/schedule-due-marker';
import { Button } from '@/components/ui/button';
import { formatCalendarDate } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { MaintenanceScheduleDeactivateDialog } from './maintenance-schedule-deactivate-dialog';
import { MaintenanceScheduleDialog } from './maintenance-schedule-dialog';
import type {
    MaintenanceSchedule,
    MaintenanceScheduleAsset,
    MaintenanceScheduleHint,
} from './types';

type Props = {
    asset: MaintenanceScheduleAsset;
    /** `maintenance_schedule`: null = belum ada jadwal (atau tanpa `maintenance.view`). */
    schedule: MaintenanceSchedule | null;
    /** `maintenance_schedule_hint`: null = pengguna tidak berhak melihat modul Pemeliharaan. */
    hint: MaintenanceScheduleHint | null;
    /** `can.manage_maintenance_schedule`. */
    canManage: boolean;
    /** `maintenance_schedule_locked_reason`: terisi = aset dipegang proses, Buat/Ubah nonaktif. */
    lockedReason: string | null;
};

function Item({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-foreground/70 text-xs">{label}</dt>
            <dd className="text-foreground text-sm">{children}</dd>
        </div>
    );
}

/**
 * Isi tab "Jadwal Pemeliharaan" di Detail Aset (SCR-C15 / SCR-C03, checkpoint
 * 6.2b). Menampilkan definisi jadwal dari server (6.2a) dan memanggil dialog
 * untuk menulis; tab TIDAK menghitung apa pun, termasuk keadaan jatuh tempo
 * (itu milik 6.4). Tombol hanya dirender bagi yang berwenang DAN berhak
 * melihat modulnya (S-01); pada aset yang dipegang proses, Buat/Ubah tampil
 * nonaktif beralasan sedangkan Nonaktifkan Jadwal tetap aktif (G-226).
 *
 * Penanda "Perlu Jadwal Pemeliharaan" dibaca dari `hint` saja (D3): warning
 * lunak amber bila jadwal belum ada atau nonaktif, panel netral bila sudah
 * aktif. Bukan badge padat (badge padat hanya milik Kanal 1, K-06).
 */
export function MaintenanceScheduleTab({
    asset,
    schedule,
    hint,
    canManage,
    lockedReason,
}: Props) {
    const t = useTranslation();
    const lockedId = useId();
    const showActions = canManage && hint !== null;
    const locked = showActions && lockedReason !== null;
    // Jadwal yang dibuka di dialog dibekukan saat dibuka, supaya judul tidak
    // berganti dari Buat ke Ubah selama animasi tutup Radix setelah tersimpan.
    const [form, setForm] = useState<{
        open: boolean;
        schedule: MaintenanceSchedule | null;
    }>({ open: false, schedule: null });
    const [deactivating, setDeactivating] = useState(false);

    const needsSchedule = hint?.category_needs_schedule === true;
    const scheduleRunning = schedule !== null && schedule.is_active;

    const openForm = () => {
        if (!locked) {
            setForm({ open: true, schedule });
        }
    };

    const lockedButtonProps = {
        'aria-disabled': locked,
        'aria-describedby': locked ? lockedId : undefined,
        onClick: openForm,
        className:
            'aria-disabled:hover:bg-primary min-h-11 aria-disabled:opacity-45',
    };

    const actions = showActions ? (
        <div className="flex flex-wrap gap-2">
            <Button type="button" size="sm" {...lockedButtonProps}>
                {t(
                    schedule === null
                        ? 'maintenance_schedule.actions.create'
                        : 'maintenance_schedule.actions.edit',
                )}
            </Button>
            {schedule !== null && schedule.is_active && (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => setDeactivating(true)}
                    className="min-h-11"
                >
                    {t('maintenance_schedule.actions.deactivate')}
                </Button>
            )}
        </div>
    ) : undefined;

    const interval = (current: MaintenanceSchedule): string =>
        t(`maintenance_schedule.interval.${current.interval_type}`, {
            count: current.interval_value ?? '',
        });

    const basis = (current: MaintenanceSchedule): string =>
        current.interval_type === 'once' || current.interval_basis === null
            ? '—'
            : t(`maintenance_schedule.basis.${current.interval_basis}`);

    return (
        <div className="grid gap-6">
            {needsSchedule &&
                (scheduleRunning ? (
                    <p
                        data-hint="present"
                        className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                    >
                        {t('maintenance_schedule.category_hint.present')}
                    </p>
                ) : (
                    <div
                        data-hint="missing"
                        className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex gap-2 border-y-2 px-3 py-2.5 text-[13px]"
                    >
                        <TriangleAlert
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                        <div className="grid gap-1">
                            <p className="font-extrabold">
                                {t('maintenance_schedule.category_hint.title')}
                            </p>
                            <p>
                                {t(
                                    'maintenance_schedule.category_hint.missing',
                                )}
                            </p>
                        </div>
                    </div>
                ))}

            {locked && (
                <p
                    id={lockedId}
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {lockedReason}
                </p>
            )}

            <AssetFormSection
                id="maintenance-schedule"
                title={t('maintenance_schedule.title')}
                action={actions}
            >
                {schedule === null ? (
                    <p className="text-foreground text-sm">
                        {t(
                            showActions
                                ? 'maintenance_schedule.empty'
                                : 'maintenance_schedule.empty_readonly',
                        )}
                    </p>
                ) : (
                    <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <Item label={t('maintenance_schedule.labels.status')}>
                            {t(
                                schedule.is_active
                                    ? 'maintenance_schedule.state.active'
                                    : 'maintenance_schedule.state.inactive',
                            )}
                        </Item>
                        <Item label={t('maintenance_schedule.labels.interval')}>
                            {interval(schedule)}
                        </Item>
                        <Item label={t('maintenance_schedule.labels.basis')}>
                            {basis(schedule)}
                        </Item>
                        <Item
                            label={t(
                                'maintenance_schedule.labels.last_maintained_at',
                            )}
                        >
                            {formatCalendarDate(schedule.last_maintained_at)}
                        </Item>
                        <Item
                            label={t('maintenance_schedule.labels.next_due_at')}
                        >
                            <span className="grid justify-items-start gap-1">
                                <span>
                                    {formatCalendarDate(schedule.next_due_at)}
                                </span>
                                {/* Penanda dari `due_state` server (6.4a); klien tidak menghitung apa pun. */}
                                {schedule.due_state !== undefined && (
                                    <ScheduleDueMarker
                                        dueState={schedule.due_state}
                                        isActive={schedule.is_active}
                                        daysRemaining={
                                            schedule.days_remaining ?? null
                                        }
                                        daysOverdue={
                                            schedule.days_overdue ?? null
                                        }
                                    />
                                )}
                            </span>
                        </Item>
                    </dl>
                )}
            </AssetFormSection>

            {showActions && !locked && (
                <MaintenanceScheduleDialog
                    open={form.open}
                    onOpenChange={(open) =>
                        setForm((current) => ({ ...current, open }))
                    }
                    asset={asset}
                    schedule={form.schedule}
                />
            )}
            {showActions && deactivating && schedule !== null && (
                <MaintenanceScheduleDeactivateDialog
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setDeactivating(false);
                        }
                    }}
                    asset={asset}
                    schedule={schedule}
                />
            )}
        </div>
    );
}
