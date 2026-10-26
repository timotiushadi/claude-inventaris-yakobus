import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import AssetMaintenanceScheduleController from '@/actions/App/Http/Controllers/Assets/AssetMaintenanceScheduleController';
import {
    FormErrorBox,
    formLevelErrors,
} from '@/components/assets/child-items/form-parts';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';
import type { MaintenanceSchedule, MaintenanceScheduleAsset } from './types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    asset: MaintenanceScheduleAsset;
    schedule: MaintenanceSchedule;
};

/**
 * Konfirmasi Nonaktifkan Jadwal (SCR-C15, checkpoint 6.2b, G-226). Satu-satunya
 * perubahan yang masih diterapkan server pada aset yang dipegang proses
 * resminya. Permintaan `PUT` mewajibkan jenis interval dan tenggat, jadi
 * definisi yang tersimpan dikirim apa adanya bersama `is_active = false`
 * (tanggal terakhir tersimpan ikut dikirim agar tidak terhapus). Semua galat
 * masuk kotak Error tingkat form; dialog tidak dapat ditutup saat mengirim.
 */
export function MaintenanceScheduleDeactivateDialog({
    open,
    onOpenChange,
    asset,
    schedule,
}: Props) {
    const t = useTranslation();
    const [processing, setProcessing] = useState(false);
    const submitting = useRef(false);
    const form = useForm({});
    const busy = processing || form.processing;

    const handleOpenChange = (next: boolean) => {
        if (!busy) {
            onOpenChange(next);
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current) {
            return;
        }

        submitting.current = true;

        form.transform(() => {
            const sent: Record<string, unknown> = {
                interval_type: schedule.interval_type,
                next_due_at: schedule.next_due_at,
                last_maintained_at: schedule.last_maintained_at,
                is_active: false,
            };

            if (schedule.interval_type !== 'once') {
                sent.interval_value = schedule.interval_value;
                sent.interval_basis = schedule.interval_basis;
            }

            return sent;
        });

        form.put(AssetMaintenanceScheduleController.update.url(asset.id), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setProcessing(true),
            onSuccess: () => onOpenChange(false),
            onFinish: () => {
                submitting.current = false;
                setProcessing(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent
                className={cn(
                    'bg-ground gap-5 p-6 sm:max-w-[480px]',
                    busy && '[&>button]:hidden',
                )}
            >
                <DialogHeader>
                    <DialogTitle className="text-[15px] font-bold">
                        {t('maintenance_schedule.deactivate.title', {
                            code: asset.asset_number,
                        })}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('maintenance_schedule.deactivate.body')}
                    </DialogDescription>
                </DialogHeader>

                <form
                    onSubmit={submit}
                    className="flex flex-col gap-5"
                    noValidate
                >
                    <FormErrorBox
                        title={t('maintenance_schedule.deactivate.error_title')}
                        messages={formLevelErrors(form.errors, [])}
                    />

                    <DialogFooter className="flex-row justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            onClick={() => handleOpenChange(false)}
                            className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                        >
                            {t('maintenance_schedule.deactivate.cancel')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={busy}
                            className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                        >
                            {busy
                                ? t('maintenance_schedule.deactivate.saving')
                                : t('maintenance_schedule.deactivate.confirm')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
