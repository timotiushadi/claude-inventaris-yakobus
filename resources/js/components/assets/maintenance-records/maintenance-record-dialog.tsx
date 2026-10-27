import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import AssetMaintenanceController from '@/actions/App/Http/Controllers/Assets/AssetMaintenanceController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import { MoneyInput } from '@/components/money-input';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { formatCalendarDate, todayInWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';
import { MaintenancePhotoField } from './maintenance-photo-field';
import type {
    MaintenanceRecordAsset,
    MaintenanceRecordSchedule,
    WorkTypeOption,
} from './types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    asset: MaintenanceRecordAsset;
    options: WorkTypeOption[];
    /** Jadwal AKTIF aset (`maintenance_record_schedule`); null = kotak "Perbarui jadwal" tidak dirender. */
    schedule: MaintenanceRecordSchedule | null;
};

/** Kunci galat yang punya bidangnya sendiri; sisanya (mis. `asset`) masuk kotak Error tingkat form. */
const FIELD_KEYS = [
    'maintenance_date',
    'master_work_type_id',
    'cost',
    'condition_note',
    'photo_before',
    'photo_after',
    'update_schedule',
    'expected_next_due_at',
];

/**
 * Dialog Catat Pemeliharaan (FR-12 Jalur A, SCR-G02, checkpoint 6.3b), dibuka
 * dari tab Riwayat Pemeliharaan. Server satu-satunya penegak aturan (tanggal
 * tidak melewati hari ini, Jenis Pekerjaan aktif, biaya, jadwal); dialog hanya
 * menampilkan galatnya dan tetap terbuka bila ada galat, lengkap dengan foto
 * yang sudah dipilih. Isi hanya dirender saat dialog terbuka, jadi nilai awal
 * dibekukan di tiap pembukaan. Tidak dapat ditutup saat mengirim.
 */
export function MaintenanceRecordDialog({
    open,
    onOpenChange,
    asset,
    options,
    schedule,
}: Props) {
    const t = useTranslation();
    const [processing, setProcessing] = useState(false);

    const handleOpenChange = (next: boolean) => {
        if (!processing) {
            onOpenChange(next);
        }
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent
                className={cn(
                    'bg-ground gap-5 p-6 sm:max-w-[640px]',
                    processing && '[&>button]:hidden',
                )}
            >
                <DialogHeader>
                    <DialogTitle className="text-[15px] font-bold">
                        {t('maintenance_record.form.title', {
                            code: asset.asset_number,
                        })}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('maintenance_record.form.description')}
                    </DialogDescription>
                </DialogHeader>

                <MaintenanceRecordForm
                    asset={asset}
                    options={options}
                    schedule={schedule}
                    processing={processing}
                    setProcessing={setProcessing}
                    onCancel={() => handleOpenChange(false)}
                    onSaved={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

type FormProps = {
    asset: MaintenanceRecordAsset;
    options: WorkTypeOption[];
    schedule: MaintenanceRecordSchedule | null;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onCancel: () => void;
    onSaved: () => void;
};

function MaintenanceRecordForm({
    asset,
    options,
    schedule,
    processing,
    setProcessing,
    onCancel,
    onSaved,
}: FormProps) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka: URL aset, ada/tidaknya kotak jadwal, dan tenggat yang DILIHAT pengguna
    // (`expected_next_due_at`). Jangan dibaca dari prop sesudahnya: server menolak bila jadwal sudah berubah.
    const [frozen] = useState(() => ({
        assetId: asset.id,
        nextDue: schedule?.next_due_at ?? null,
        hasScheduleBox: schedule !== null && schedule.next_due_at !== null,
    }));
    const [compressing, setCompressing] = useState({
        before: false,
        after: false,
    });

    const form = useForm<{
        maintenance_date: string;
        master_work_type_id: string;
        cost: string;
        condition_note: string;
        photo_before: File | null;
        photo_after: File | null;
        update_schedule: boolean;
    }>({
        maintenance_date: todayInWib(),
        master_work_type_id: '',
        cost: '',
        condition_note: '',
        photo_before: null,
        photo_after: null,
        update_schedule: false,
    });
    const { data, setData, errors } = form;
    // `expected_next_due_at` bukan isian formulir (nilainya dibekukan), tetapi server dapat menolaknya.
    const expectedError = (errors as Partial<Record<string, string>>)
        .expected_next_due_at;
    const busy = processing || form.processing;
    const locked = busy || compressing.before || compressing.after;

    const id = (name: string) => `${uid}-${name}`;
    const describedBy = (
        name: keyof typeof errors,
        extra?: string,
    ): string | undefined => {
        const ids = [errors[name] ? id(`${name}-error`) : null, extra ?? null]
            .filter((value): value is string => value !== null)
            .join(' ');

        return ids === '' ? undefined : ids;
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (locked || submitting.current) {
            return;
        }

        submitting.current = true;

        form.transform((current) => {
            const sent: Record<string, unknown> = {
                maintenance_date: current.maintenance_date,
                master_work_type_id: current.master_work_type_id,
                // Biaya tetap string mentah (tanpa Number): server memeriksa pola desimalnya.
                cost: current.cost === '' ? null : current.cost,
                condition_note:
                    current.condition_note === ''
                        ? null
                        : current.condition_note,
                update_schedule: current.update_schedule,
            };

            // Tenggat yang dilihat pengguna saat membuka dialog; HANYA bila kotak jadwal dicentang.
            if (current.update_schedule) {
                sent.expected_next_due_at = frozen.nextDue;
            }

            if (current.photo_before !== null) {
                sent.photo_before = current.photo_before;
            }

            if (current.photo_after !== null) {
                sent.photo_after = current.photo_after;
            }

            return sent as typeof current;
        });

        form.post(AssetMaintenanceController.store.url(frozen.assetId), {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onStart: () => setProcessing(true),
            onSuccess: onSaved,
            onFinish: () => {
                submitting.current = false;
                setProcessing(false);
            },
        });
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
            <FormErrorBox
                title={t('maintenance_record.form.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Field>
                    <Label htmlFor={id('maintenance_date')}>
                        {t('maintenance_record.form.maintenance_date')}
                    </Label>
                    <DateField
                        id={id('maintenance_date')}
                        min="2000-01-01"
                        max={todayInWib()}
                        value={data.maintenance_date}
                        onChange={(value) => setData('maintenance_date', value)}
                        required
                        aria-invalid={
                            errors.maintenance_date ? true : undefined
                        }
                        aria-describedby={describedBy('maintenance_date')}
                        className={cn(
                            'min-h-11',
                            errors.maintenance_date && invalidClass,
                        )}
                    />
                    <InputError
                        id={id('maintenance_date-error')}
                        className="text-xs"
                        message={errors.maintenance_date}
                    />
                </Field>

                <Field>
                    <Label htmlFor={id('master_work_type_id')}>
                        {t('maintenance_record.form.work_type')}
                    </Label>
                    <select
                        id={id('master_work_type_id')}
                        value={data.master_work_type_id}
                        onChange={(event) =>
                            setData('master_work_type_id', event.target.value)
                        }
                        required
                        aria-invalid={
                            errors.master_work_type_id ? true : undefined
                        }
                        aria-describedby={describedBy('master_work_type_id')}
                        className={cn(
                            fieldClass,
                            errors.master_work_type_id && invalidClass,
                        )}
                    >
                        <option value="">
                            {t('maintenance_record.form.work_type_placeholder')}
                        </option>
                        {options.map((option) => (
                            <option key={option.id} value={option.id}>
                                {option.name}
                            </option>
                        ))}
                    </select>
                    <InputError
                        id={id('master_work_type_id-error')}
                        className="text-xs"
                        message={errors.master_work_type_id}
                    />
                </Field>
            </div>

            <Field>
                <Label htmlFor={id('cost')}>
                    {t('maintenance_record.form.cost_optional')}
                </Label>
                <MoneyInput
                    id={id('cost')}
                    value={data.cost}
                    onValueChange={(raw) => setData('cost', raw)}
                    aria-invalid={errors.cost ? true : undefined}
                    aria-describedby={describedBy('cost')}
                    className={cn('min-h-11', errors.cost && invalidClass)}
                />
                <InputError
                    id={id('cost-error')}
                    className="text-xs"
                    message={errors.cost}
                />
            </Field>

            <Field>
                <Label htmlFor={id('condition_note')}>
                    {t('maintenance_record.form.note_optional')}
                </Label>
                <textarea
                    id={id('condition_note')}
                    rows={3}
                    value={data.condition_note}
                    onChange={(event) =>
                        setData('condition_note', event.target.value)
                    }
                    aria-invalid={errors.condition_note ? true : undefined}
                    aria-describedby={describedBy('condition_note')}
                    className={cn(
                        fieldClass,
                        'min-h-24',
                        errors.condition_note && invalidClass,
                    )}
                />
                <InputError
                    id={id('condition_note-error')}
                    className="text-xs"
                    message={errors.condition_note}
                />
            </Field>

            <div className="grid items-start gap-5 sm:grid-cols-2">
                <MaintenancePhotoField
                    id={id('photo_before')}
                    label={t('maintenance_record.form.photo_before')}
                    file={data.photo_before}
                    onChange={(file) => setData('photo_before', file)}
                    onCompressingChange={(value) =>
                        setCompressing((current) => ({
                            ...current,
                            before: value,
                        }))
                    }
                    error={errors.photo_before}
                />
                <MaintenancePhotoField
                    id={id('photo_after')}
                    label={t('maintenance_record.form.photo_after')}
                    file={data.photo_after}
                    onChange={(file) => setData('photo_after', file)}
                    onCompressingChange={(value) =>
                        setCompressing((current) => ({
                            ...current,
                            after: value,
                        }))
                    }
                    error={errors.photo_after}
                />
            </div>

            {(data.photo_before !== null || data.photo_after !== null) && (
                <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                    {t('maintenance_record.form.photo_compressed_note')}
                </p>
            )}

            {frozen.hasScheduleBox && (
                <div className="grid gap-1">
                    <label
                        htmlFor={id('update_schedule')}
                        className="flex min-h-11 items-center gap-2 text-sm"
                    >
                        <input
                            id={id('update_schedule')}
                            type="checkbox"
                            checked={data.update_schedule}
                            onChange={(event) =>
                                setData('update_schedule', event.target.checked)
                            }
                            aria-invalid={
                                errors.update_schedule || expectedError
                                    ? true
                                    : undefined
                            }
                            aria-describedby={[
                                errors.update_schedule
                                    ? id('update_schedule-error')
                                    : null,
                                expectedError
                                    ? id('expected_next_due_at-error')
                                    : null,
                                id('update_schedule-hint'),
                            ]
                                .filter((value) => value !== null)
                                .join(' ')}
                            className="accent-primary size-5"
                        />
                        {t('maintenance_record.form.update_schedule')}
                    </label>
                    <div
                        id={id('update_schedule-hint')}
                        className="text-foreground/70 grid gap-0.5 text-xs"
                    >
                        <p>
                            {t(
                                'maintenance_record.form.update_schedule_current',
                                {
                                    date: formatCalendarDate(frozen.nextDue),
                                },
                            )}
                        </p>
                        <p>
                            {t('maintenance_record.form.update_schedule_hint')}
                        </p>
                    </div>
                    <InputError
                        id={id('update_schedule-error')}
                        className="text-xs"
                        message={errors.update_schedule}
                    />
                    <InputError
                        id={id('expected_next_due_at-error')}
                        className="text-xs"
                        message={expectedError}
                    />
                </div>
            )}

            <DialogFooter className="flex-row justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    disabled={busy}
                    onClick={onCancel}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {t('maintenance_record.form.cancel')}
                </Button>
                <Button
                    type="submit"
                    disabled={locked}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {busy
                        ? t('maintenance_record.form.saving')
                        : t('maintenance_record.form.save')}
                </Button>
            </DialogFooter>
        </form>
    );
}
