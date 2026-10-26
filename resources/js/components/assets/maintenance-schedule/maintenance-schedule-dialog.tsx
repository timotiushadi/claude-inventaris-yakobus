import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import AssetMaintenanceScheduleController from '@/actions/App/Http/Controllers/Assets/AssetMaintenanceScheduleController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import { INTERVAL_TYPES } from '@/components/assets/child-items/types';
import type {
    IntervalBasis,
    IntervalType,
} from '@/components/assets/child-items/types';
import InputError from '@/components/input-error';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';
import type { MaintenanceSchedule, MaintenanceScheduleAsset } from './types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    asset: MaintenanceScheduleAsset;
    /** Terisi = mode Ubah; null = Buat. */
    schedule: MaintenanceSchedule | null;
};

/** Kunci galat yang punya bidangnya sendiri; sisanya (mis. `asset`) masuk kotak Error tingkat form. */
const FIELD_KEYS = [
    'interval_type',
    'interval_value',
    'interval_basis',
    'next_due_at',
    'last_maintained_at',
    'is_active',
];

/**
 * Dialog Buat dan Ubah Jadwal Pemeliharaan (FR-12 Jalur A, SCR-C15, checkpoint
 * 6.2b). Satu dialog untuk keduanya: `schedule` terisi berarti Ubah. Server
 * satu-satunya penegak aturan (interval 1 sampai 100, tanggal terakhir tidak
 * melewati hari ini, tenggat setelah tanggal terakhir, G-223); dialog hanya
 * menampilkan galatnya dan tetap terbuka bila ada galat. Isi hanya dirender
 * saat dialog terbuka, jadi nilai awal dibekukan di tiap pembukaan. Dialog
 * tidak dapat ditutup saat mengirim.
 */
export function MaintenanceScheduleDialog({
    open,
    onOpenChange,
    asset,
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
                        {t(
                            schedule
                                ? 'maintenance_schedule.form.edit_title'
                                : 'maintenance_schedule.form.create_title',
                            { code: asset.asset_number },
                        )}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('maintenance_schedule.form.description')}
                    </DialogDescription>
                </DialogHeader>

                <MaintenanceScheduleForm
                    asset={asset}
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
    asset: MaintenanceScheduleAsset;
    schedule: MaintenanceSchedule | null;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onCancel: () => void;
    onSaved: () => void;
};

function MaintenanceScheduleForm({
    asset,
    schedule,
    processing,
    setProcessing,
    onCancel,
    onSaved,
}: FormProps) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    const editing = schedule !== null;

    const form = useForm<{
        interval_type: IntervalType;
        interval_value: string;
        interval_basis: IntervalBasis;
        next_due_at: string;
        last_maintained_at: string;
        is_active: boolean;
    }>({
        interval_type: schedule?.interval_type ?? 'month',
        interval_value: String(schedule?.interval_value ?? 1),
        interval_basis: schedule?.interval_basis ?? 'due',
        next_due_at: schedule?.next_due_at ?? '',
        last_maintained_at: schedule?.last_maintained_at ?? '',
        is_active: schedule?.is_active ?? true,
    });
    const { data, setData, errors } = form;
    const once = data.interval_type === 'once';
    const busy = processing || form.processing;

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

        if (busy || submitting.current) {
            return;
        }

        submitting.current = true;

        form.transform((current) => {
            const sent: Record<string, unknown> = {
                interval_type: current.interval_type,
                next_due_at: current.next_due_at,
                // Selalu dikirim: kunci yang tidak dikirim berarti "tidak berubah" di server,
                // sedangkan `null` mengosongkan tanggal terakhir (6.2a).
                last_maintained_at:
                    current.last_maintained_at === ''
                        ? null
                        : current.last_maintained_at,
            };

            // "Sekali saja" tidak punya nilai dan basis; server membuangnya juga.
            if (current.interval_type !== 'once') {
                sent.interval_value = Number(current.interval_value);
                sent.interval_basis = current.interval_basis;
            }

            if (editing) {
                sent.is_active = current.is_active;
            }

            return sent as typeof current;
        });

        form.put(AssetMaintenanceScheduleController.update.url(asset.id), {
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
                title={t('maintenance_schedule.form.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Field>
                    <Label htmlFor={id('interval_type')}>
                        {t('maintenance_schedule.form.interval_type')}
                    </Label>
                    <select
                        id={id('interval_type')}
                        value={data.interval_type}
                        onChange={(event) =>
                            setData(
                                'interval_type',
                                event.target.value as IntervalType,
                            )
                        }
                        aria-invalid={errors.interval_type ? true : undefined}
                        aria-describedby={describedBy('interval_type')}
                        className={cn(
                            fieldClass,
                            errors.interval_type && invalidClass,
                        )}
                    >
                        {INTERVAL_TYPES.map((type) => (
                            <option key={type} value={type}>
                                {t(
                                    `maintenance_schedule.form.interval_types.${type}`,
                                )}
                            </option>
                        ))}
                    </select>
                    <InputError
                        id={id('interval_type-error')}
                        className="text-xs"
                        message={errors.interval_type}
                    />
                </Field>

                {once ? (
                    <p className="bg-surface text-foreground self-end px-3 py-2.5 text-[13px]">
                        {t('maintenance_schedule.form.once_hint')}
                    </p>
                ) : (
                    <Field>
                        <Label htmlFor={id('interval_value')}>
                            {t('maintenance_schedule.form.interval_value')}
                        </Label>
                        <Input
                            id={id('interval_value')}
                            type="number"
                            min={1}
                            max={100}
                            step={1}
                            inputMode="numeric"
                            value={data.interval_value}
                            onChange={(event) =>
                                setData('interval_value', event.target.value)
                            }
                            aria-invalid={
                                errors.interval_value ? true : undefined
                            }
                            aria-describedby={describedBy(
                                'interval_value',
                                id('interval_value-hint'),
                            )}
                            className={cn(
                                'min-h-11',
                                errors.interval_value && invalidClass,
                            )}
                        />
                        <p
                            id={id('interval_value-hint')}
                            className="text-foreground/70 text-xs"
                        >
                            {t('maintenance_schedule.form.interval_value_hint')}
                        </p>
                        <InputError
                            id={id('interval_value-error')}
                            className="text-xs"
                            message={errors.interval_value}
                        />
                    </Field>
                )}
            </div>

            {!once && (
                <fieldset
                    className="grid gap-2"
                    aria-describedby={describedBy('interval_basis')}
                    aria-invalid={errors.interval_basis ? true : undefined}
                >
                    <legend className="text-foreground mb-2 text-sm font-bold">
                        {t('maintenance_schedule.form.basis')}
                    </legend>
                    <div className="-m-1 flex gap-2 overflow-x-auto p-1">
                        {(['due', 'paid'] as IntervalBasis[]).map((basis) => (
                            <label
                                key={basis}
                                className="relative flex-1 shrink-0"
                            >
                                <input
                                    type="radio"
                                    name={id('basis')}
                                    value={basis}
                                    checked={data.interval_basis === basis}
                                    onChange={() =>
                                        setData('interval_basis', basis)
                                    }
                                    className="peer sr-only"
                                />
                                <span className="border-divider text-foreground peer-checked:border-primary peer-checked:bg-primary peer-checked:text-primary-foreground peer-focus-visible:outline-ring flex min-h-11 items-center justify-center border px-4 text-sm whitespace-nowrap peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2">
                                    {t(`maintenance_schedule.basis.${basis}`)}
                                </span>
                            </label>
                        ))}
                    </div>
                    <InputError
                        id={id('interval_basis-error')}
                        className="text-xs"
                        message={errors.interval_basis}
                    />
                </fieldset>
            )}

            <div className="grid items-start gap-5 sm:grid-cols-2">
                <Field>
                    <Label htmlFor={id('next_due_at')}>
                        {t('maintenance_schedule.form.next_due_at')}
                    </Label>
                    <DateField
                        id={id('next_due_at')}
                        min="2000-01-01"
                        max="2099-12-31"
                        value={data.next_due_at}
                        onChange={(value) => setData('next_due_at', value)}
                        required
                        aria-invalid={errors.next_due_at ? true : undefined}
                        aria-describedby={describedBy('next_due_at')}
                        className={cn(
                            'min-h-11',
                            errors.next_due_at && invalidClass,
                        )}
                    />
                    <InputError
                        id={id('next_due_at-error')}
                        className="text-xs"
                        message={errors.next_due_at}
                    />
                </Field>

                <Field>
                    <Label htmlFor={id('last_maintained_at')}>
                        {t('maintenance_schedule.form.last_maintained_at')}
                    </Label>
                    <DateField
                        id={id('last_maintained_at')}
                        min="2000-01-01"
                        max="2099-12-31"
                        value={data.last_maintained_at}
                        onChange={(value) =>
                            setData('last_maintained_at', value)
                        }
                        aria-invalid={
                            errors.last_maintained_at ? true : undefined
                        }
                        aria-describedby={describedBy(
                            'last_maintained_at',
                            id('last_maintained_at-hint'),
                        )}
                        className={cn(
                            'min-h-11',
                            errors.last_maintained_at && invalidClass,
                        )}
                    />
                    <p
                        id={id('last_maintained_at-hint')}
                        className="text-foreground/70 text-xs"
                    >
                        {t('maintenance_schedule.form.last_maintained_at_hint')}
                    </p>
                    <InputError
                        id={id('last_maintained_at-error')}
                        className="text-xs"
                        message={errors.last_maintained_at}
                    />
                </Field>
            </div>

            {editing && (
                <>
                    <label
                        htmlFor={id('is_active')}
                        className="flex min-h-11 items-center gap-2 text-sm"
                    >
                        <input
                            id={id('is_active')}
                            type="checkbox"
                            checked={data.is_active}
                            onChange={(event) =>
                                setData('is_active', event.target.checked)
                            }
                            aria-invalid={errors.is_active ? true : undefined}
                            aria-describedby={describedBy('is_active')}
                            className="accent-primary size-5"
                        />
                        {t('maintenance_schedule.form.is_active')}
                    </label>
                    <InputError
                        id={id('is_active-error')}
                        className="text-xs"
                        message={errors.is_active}
                    />
                </>
            )}

            <DialogFooter className="flex-row justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    disabled={busy}
                    onClick={onCancel}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {t('maintenance_schedule.form.cancel')}
                </Button>
                <Button
                    type="submit"
                    disabled={busy}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {busy
                        ? t('maintenance_schedule.form.saving')
                        : t('maintenance_schedule.form.save')}
                </Button>
            </DialogFooter>
        </form>
    );
}
