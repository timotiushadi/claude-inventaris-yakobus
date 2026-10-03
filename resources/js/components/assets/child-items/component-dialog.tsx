import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import AssetChildItemController from '@/actions/App/Http/Controllers/Assets/AssetChildItemController';
import { StatusBadge } from '@/components/assets/status-badge';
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
import type { ChildItemAsset, ChildItemB, ChildItemBOptions } from './types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    asset: ChildItemAsset;
    options: ChildItemBOptions;
    /** Terisi = mode Ubah; kosong = Tambah. */
    item?: ChildItemB;
};

/** Kunci galat yang punya bidangnya sendiri; sisanya masuk kotak Error tingkat form. */
const FIELD_KEYS = ['name', 'master_unit_id', 'quantity', 'master_status_id'];

/**
 * Dialog Tambah dan Ubah Komponen Fisik (Item Anak Tipe B, FR-07, BR-63,
 * checkpoint 4.5b). Satu dialog untuk keduanya: `item` terisi berarti Ubah.
 * Pada Ubah status hanya tampil (berubah lewat Ubah Status) dan tidak
 * dikirim. Server menegakkan semua aturan; dialog hanya menampilkan galatnya
 * dan tetap terbuka bila ada galat. Isi hanya dirender saat dialog terbuka,
 * jadi isian mulai bersih di setiap pembukaan. Tidak dapat ditutup saat
 * mengirim.
 */
export function ComponentDialog({
    open,
    onOpenChange,
    asset,
    options,
    item,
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
                    'bg-ground max-h-[90vh] max-w-full gap-5 overflow-y-auto p-6 sm:max-w-[640px]',
                    processing && '[&>button]:hidden',
                )}
            >
                <DialogHeader>
                    <DialogTitle className="text-[15px] font-bold">
                        {t(
                            item
                                ? 'child_item_b.form.edit_title'
                                : 'child_item_b.form.add_title',
                            { code: asset.asset_number },
                        )}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('child_item_b.notice')}
                    </DialogDescription>
                </DialogHeader>

                <ComponentForm
                    asset={asset}
                    options={options}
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
    options: ChildItemBOptions;
    item?: ChildItemB;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onCancel: () => void;
    onSaved: () => void;
};

function ComponentForm({
    asset,
    options,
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

    const form = useForm({
        name: item?.name ?? '',
        master_unit_id: item?.unit?.id ?? '',
        quantity: String(item?.quantity ?? 1),
        master_status_id: options.default_status_id ?? '',
    });
    const { data, setData, errors } = form;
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

    // Satuan yang sudah dipakai komponen tetap tampil walau sejak itu tidak aktif.
    const units =
        item?.unit && !options.units.some((unit) => unit.id === item.unit?.id)
            ? [...options.units, item.unit]
            : options.units;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current) {
            return;
        }

        submitting.current = true;

        form.transform((current) => {
            const sent: Record<string, unknown> = {
                name: current.name,
                quantity:
                    current.quantity === '' ? '' : Number(current.quantity),
                master_unit_id: current.master_unit_id,
            };

            // Tipe dan status awal hanya saat menambah; status tidak pernah lewat Ubah.
            if (!editing) {
                sent.type = 'B';

                if (current.master_status_id !== '') {
                    sent.master_status_id = current.master_status_id;
                }
            }

            return sent as typeof current;
        });

        const requestOptions = {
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
                requestOptions,
            );
        } else {
            form.post(
                AssetChildItemController.store.url(asset.id),
                requestOptions,
            );
        }
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
            <FormErrorBox
                title={t('child_item_b.form.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <Field>
                <Label htmlFor={id('name')}>
                    {t('child_item_b.form.name')}
                </Label>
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

            <div className="grid gap-5 sm:grid-cols-2">
                <Field>
                    <Label htmlFor={id('master_unit_id')}>
                        {t('child_item_b.form.unit')}
                    </Label>
                    <select
                        id={id('master_unit_id')}
                        value={data.master_unit_id}
                        onChange={(event) =>
                            setData('master_unit_id', event.target.value)
                        }
                        required
                        aria-invalid={errors.master_unit_id ? true : undefined}
                        aria-describedby={describedBy('master_unit_id')}
                        className={cn(
                            fieldClass,
                            errors.master_unit_id && invalidClass,
                        )}
                    >
                        <option value="">
                            {t('child_item_b.form.unit_placeholder')}
                        </option>
                        {units.map((unit) => (
                            <option key={unit.id} value={unit.id}>
                                {unit.name}
                            </option>
                        ))}
                    </select>
                    <InputError
                        id={id('master_unit_id-error')}
                        className="text-xs"
                        message={errors.master_unit_id}
                    />
                </Field>

                <Field>
                    <Label htmlFor={id('quantity')}>
                        {t('child_item_b.form.quantity')}
                    </Label>
                    <Input
                        id={id('quantity')}
                        type="number"
                        min={1}
                        max={999}
                        step={1}
                        inputMode="numeric"
                        value={data.quantity}
                        onChange={(event) =>
                            setData('quantity', event.target.value)
                        }
                        required
                        aria-invalid={errors.quantity ? true : undefined}
                        aria-describedby={describedBy('quantity')}
                        className={cn(
                            'min-h-11',
                            errors.quantity && invalidClass,
                        )}
                    />
                    <InputError
                        id={id('quantity-error')}
                        className="text-xs"
                        message={errors.quantity}
                    />
                </Field>
            </div>

            {editing ? (
                <>
                    <div className="grid gap-2">
                        <span
                            id={id('status-label')}
                            className="text-foreground text-sm font-bold"
                        >
                            {t('child_item_b.form.current_status')}
                        </span>
                        <div
                            aria-labelledby={id('status-label')}
                            aria-describedby={id('status-hint')}
                            role="group"
                            className="bg-surface flex min-h-11 items-center px-2.5 py-1.5"
                        >
                            {item.status ? (
                                <StatusBadge status={item.status} />
                            ) : (
                                <span className="text-foreground text-sm">
                                    {t('asset_detail.empty_value')}
                                </span>
                            )}
                        </div>
                        <p
                            id={id('status-hint')}
                            className="text-foreground/70 text-xs"
                        >
                            {t('child_item_b.form.status_readonly_hint')}
                        </p>
                    </div>
                    <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                        {t('child_item_b.form.edit_notice')}
                    </p>
                </>
            ) : (
                <Field>
                    <Label htmlFor={id('master_status_id')}>
                        {t('child_item_b.form.initial_status')}
                    </Label>
                    <select
                        id={id('master_status_id')}
                        value={data.master_status_id}
                        onChange={(event) =>
                            setData('master_status_id', event.target.value)
                        }
                        required={options.default_status_id === null}
                        aria-invalid={
                            errors.master_status_id ? true : undefined
                        }
                        aria-describedby={describedBy(
                            'master_status_id',
                            id('master_status_id-hint'),
                        )}
                        className={cn(
                            fieldClass,
                            errors.master_status_id && invalidClass,
                        )}
                    >
                        {/* Tanpa status bawaan: pengguna wajib memilih, tidak ditebak. */}
                        {options.default_status_id === null && (
                            <option value="">
                                {t('child_item_b.form.status_placeholder')}
                            </option>
                        )}
                        {options.statuses.map((status) => (
                            <option key={status.id} value={status.id}>
                                {status.name}
                            </option>
                        ))}
                    </select>
                    <p
                        id={id('master_status_id-hint')}
                        className="text-foreground/70 text-xs"
                    >
                        {t('child_item_b.form.initial_status_hint')}
                    </p>
                    <InputError
                        id={id('master_status_id-error')}
                        className="text-xs"
                        message={errors.master_status_id}
                    />
                </Field>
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
