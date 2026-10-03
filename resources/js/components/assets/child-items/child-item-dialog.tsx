import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import AssetChildItemController from '@/actions/App/Http/Controllers/Assets/AssetChildItemController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from './form-parts';
import { INTERVAL_TYPES } from './types';
import type {
    ChildItemA,
    ChildItemAsset,
    IntervalBasis,
    IntervalType,
} from './types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    asset: ChildItemAsset;
    /** Terisi = mode Ubah; kosong = Tambah. */
    item?: ChildItemA;
};

/** Kunci galat yang punya bidangnya sendiri; sisanya masuk kotak Error tingkat form. */
const FIELD_KEYS = [
    'name',
    'interval_type',
    'interval_value',
    'interval_basis',
    'due_date',
    'is_active',
];

/**
 * Dialog Tambah dan Ubah Kewajiban Berjadwal (Item Anak Tipe A, FR-07,
 * checkpoint 4.5a). Satu dialog untuk keduanya: `item` terisi berarti Ubah.
 * Server menegakkan semua aturan (BR-35, BR-65); dialog hanya menampilkan
 * galatnya dan tetap terbuka bila ada galat. Isi hanya dirender saat dialog
 * terbuka, jadi isian mulai bersih di setiap pembukaan. Dialog tidak dapat
 * ditutup saat mengirim.
 */
export function ChildItemDialog({ open, onOpenChange, asset, item }: Props) {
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
                    'bg-ground max-h-[90vh] max-w-full gap-5 overflow-y-auto p-6 sm:max-w-[640px]',
                    processing && '[&>button]:hidden',
                )}
            >
                <DialogHeader>
                    <DialogTitle className="text-[15px] font-bold">
                        {t(
                            item
                                ? 'child_item.form.edit_title'
                                : 'child_item.form.add_title',
                            { code: asset.asset_number },
                        )}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('child_item.notice')}
                    </DialogDescription>
                </DialogHeader>

                <ChildItemForm
                    asset={asset}
                    item={item}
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
    asset: ChildItemAsset;
    item?: ChildItemA;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onCancel: () => void;
    onSaved: () => void;
};

function ChildItemForm({
    asset,
    item,
    processing,
    setProcessing,
    onCancel,
    onSaved,
}: FormProps) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    const editing = item !== undefined;
    const dueDateLocked = item !== undefined && !item.can_edit_due_date;

    const form = useForm<{
        name: string;
        interval_type: IntervalType;
        interval_value: string;
        interval_basis: IntervalBasis;
        due_date: string;
        is_active: boolean;
    }>({
        name: item?.name ?? '',
        interval_type: item?.interval_type ?? 'year',
        interval_value: String(item?.interval_value ?? 1),
        interval_basis: item?.interval_basis ?? 'due',
        due_date: item?.due_date ?? '',
        is_active: item?.is_active ?? true,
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
                name: current.name,
                interval_type: current.interval_type,
            };

            // "Sekali saja" tidak punya nilai dan basis; server membuangnya juga.
            if (current.interval_type !== 'once') {
                sent.interval_value = Number(current.interval_value);
                sent.interval_basis = current.interval_basis;
            }

            if (editing) {
                sent.is_active = current.is_active;
            }

            // Tenggat pertama terkunci setelah penuntasan pertama: tidak dikirim (BR-35).
            if (!dueDateLocked) {
                sent.due_date = current.due_date;
            }

            return sent as typeof current;
        });

        const options = {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setProcessing(true),
            onSuccess: onSaved,
            onFinish: () => {
                submitting.current = false;
                setProcessing(false);
            },
        };

        if (item) {
            form.patch(
                AssetChildItemController.update.url([asset.id, item.id]),
                options,
            );
        } else {
            form.post(AssetChildItemController.store.url(asset.id), options);
        }
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
            <FormErrorBox
                title={t('child_item.form.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <Field>
                <Label htmlFor={id('name')}>{t('child_item.form.name')}</Label>
                <Input
                    id={id('name')}
                    value={data.name}
                    onChange={(event) => setData('name', event.target.value)}
                    maxLength={100}
                    required
                    autoFocus
                    aria-invalid={errors.name ? true : undefined}
                    aria-describedby={describedBy('name')}
                    className={cn('min-h-11', errors.name && invalidClass)}
                />
                <InputError
                    id={id('name-error')}
                    className="text-xs"
                    message={errors.name}
                />
            </Field>

            {!once && (
                <fieldset
                    className="grid gap-2"
                    aria-describedby={describedBy('interval_basis')}
                    aria-invalid={errors.interval_basis ? true : undefined}
                >
                    <legend className="text-foreground mb-2 text-sm font-bold">
                        {t('child_item.form.basis')}
                    </legend>
                    <div className="flex flex-wrap gap-2">
                        {(['due', 'paid'] as IntervalBasis[]).map((basis) => (
                            <label key={basis} className="relative">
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
                                <span className="border-divider text-foreground peer-checked:border-primary peer-checked:bg-primary peer-checked:text-primary-foreground peer-focus-visible:outline-ring flex min-h-11 items-center border px-4 text-sm peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2">
                                    {t(`child_item.basis.${basis}`)}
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

            <div className="grid gap-5 sm:grid-cols-2">
                <Field>
                    <Label htmlFor={id('interval_type')}>
                        {t('child_item.form.interval_type')}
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
                                {t(`child_item.form.interval_types.${type}`)}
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
                        {t('child_item.form.once_hint')}
                    </p>
                ) : (
                    <Field>
                        <Label htmlFor={id('interval_value')}>
                            {t('child_item.form.interval_value')}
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
                            {t('child_item.form.interval_value_hint')}
                        </p>
                        <InputError
                            id={id('interval_value-error')}
                            className="text-xs"
                            message={errors.interval_value}
                        />
                    </Field>
                )}
            </div>

            <Field>
                <Label htmlFor={id('due_date')}>
                    {t('child_item.form.due_date')}
                </Label>
                <Input
                    id={id('due_date')}
                    type="date"
                    min="2000-01-01"
                    max="2099-12-31"
                    value={data.due_date}
                    onChange={(event) =>
                        setData('due_date', event.target.value)
                    }
                    disabled={dueDateLocked}
                    required={!dueDateLocked}
                    aria-invalid={errors.due_date ? true : undefined}
                    aria-describedby={describedBy(
                        'due_date',
                        dueDateLocked ? id('due_date-hint') : undefined,
                    )}
                    className={cn('min-h-11', errors.due_date && invalidClass)}
                />
                {dueDateLocked && (
                    <p
                        id={id('due_date-hint')}
                        className="text-foreground/70 text-xs"
                    >
                        {t('child_item.form.due_date_locked_hint')}
                    </p>
                )}
                <InputError
                    id={id('due_date-error')}
                    className="text-xs"
                    message={errors.due_date}
                />
            </Field>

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
                        {t('child_item.form.is_active')}
                    </label>
                    <InputError
                        id={id('is_active-error')}
                        className="text-xs"
                        message={errors.is_active}
                    />
                    <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                        {t('child_item.form.change_recalc_notice')}
                    </p>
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
                    {t('child_item.form.cancel')}
                </Button>
                <Button
                    type="submit"
                    disabled={busy}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {busy
                        ? t('child_item.form.saving')
                        : t('child_item.form.save')}
                </Button>
            </DialogFooter>
        </form>
    );
}
