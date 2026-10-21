import type { Page } from '@inertiajs/core';
import { useForm } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import AssetChildItemSettlementController from '@/actions/App/Http/Controllers/Assets/AssetChildItemSettlementController';
import InputError from '@/components/input-error';
import { MoneyInput } from '@/components/money-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { DateField } from '@/components/ui/date-field';
import { Label } from '@/components/ui/label';
import { formatCalendarDate, isIsoDate, todayInWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from './form-parts';
import type { ChildItemA, ChildItemAsset } from './types';

/** Peringatan lunak dari server: tanggal bayar lebih awal dari periode sebelumnya (D-2). */
export type PaidBeforePreviousWarning = {
    code: 'paid_before_previous';
    name: string;
    previous_paid_date: string;
    paid_date: string;
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    asset: ChildItemAsset;
    item: ChildItemA;
};

const FIELD_KEYS = ['paid_date', 'cost', 'note'];
const MIN_DATE = '2000-01-01';
/** Jeda sebelum pratinjau diminta, supaya mengetik tanggal tidak menembak server berulang. */
export const PREVIEW_DEBOUNCE_MS = 300;

/**
 * Dialog Tuntaskan Periode Item Anak Tipe A (FR-07, BR-34, BR-35, checkpoint
 * 4.5a). Server menegakkan semua aturan; dialog hanya menampilkan galatnya.
 * Isi hanya dirender saat dialog terbuka sehingga `period_due_date` dibekukan
 * pada saat dibuka, dan tidak dapat ditutup saat mengirim.
 */
export function ChildItemSettleDialog({
    open,
    onOpenChange,
    asset,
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
                    'bg-ground gap-5 p-6 sm:max-w-[640px]',
                    processing && '[&>button]:hidden',
                )}
            >
                <DialogHeader>
                    <DialogTitle className="text-[15px] font-bold">
                        {t('child_item.settle.title', {
                            code: asset.asset_number,
                        })}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {item.name}
                    </DialogDescription>
                </DialogHeader>

                <SettleForm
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

type PreviewResult = {
    /** Tanggal bayar yang dipratinjau; hasil usang dikenali dari selisihnya. */
    forDate: string;
    nextDueDate: string | null;
    ok: boolean;
    /** Pesan 422 dari server (galat tanggal, aset terkunci); null bila tidak ada. */
    message: string | null;
};

/** Pesan galat pertama dari badan 422: paid_date, asset, type, lalu kunci mana pun. */
function firstMessage(body: unknown): string | null {
    const errors = (body as { errors?: Record<string, unknown> } | null)
        ?.errors;

    if (!errors || typeof errors !== 'object') {
        return null;
    }

    const keys = [
        'paid_date',
        'asset',
        'type',
        ...Object.keys(errors).filter(
            (key) => !['paid_date', 'asset', 'type'].includes(key),
        ),
    ];

    for (const key of keys) {
        const value = errors[key];
        const message = Array.isArray(value) ? value[0] : value;

        if (typeof message === 'string' && message !== '') {
            return message;
        }
    }

    return null;
}

/**
 * Pratinjau "Tenggat Berikutnya" dari endpoint baca-saja. Debounce, dan
 * permintaan yang usang dibatalkan (AbortController) serta hasilnya tidak
 * pernah dipakai: hasil hanya berlaku bila `forDate` sama dengan tanggal
 * sekarang, jadi "memuat" diturunkan dari selisih itu, bukan disetel di efek.
 *
 * Sengaja memakai `fetch` + `AbortController`, bukan `useHttp` Inertia:
 * permintaan ini GET baca-saja yang harus membawa header
 * `Accept: application/json` dan `X-Requested-With` (tanpanya 422 berupa
 * pengalihan, bukan JSON), dan harus bisa dibatalkan per permintaan bila
 * tanggal berganti. `useHttp` dipakai di halaman impor untuk unggahan POST.
 */
function usePreview(
    asset: ChildItemAsset,
    item: ChildItemA,
    paidDate: string,
    enabled: boolean,
): PreviewResult | null {
    const [result, setResult] = useState<PreviewResult | null>(null);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(async () => {
            try {
                const response = await fetch(
                    AssetChildItemSettlementController.preview.url(
                        [asset.id, item.id],
                        { query: { paid_date: paidDate } },
                    ),
                    {
                        signal: controller.signal,
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    },
                );
                // Galat bukan kegagalan fatal: 422 membawa pesannya, status lain
                // (401/403/404/5xx) hanya "tidak tersedia"; tombol simpan tetap aktif.
                const body: unknown = await response.json().catch(() => null);

                if (!controller.signal.aborted) {
                    setResult({
                        forDate: paidDate,
                        nextDueDate: response.ok
                            ? ((body as { next_due_date: string | null })
                                  ?.next_due_date ?? null)
                            : null,
                        ok: response.ok,
                        message:
                            response.status === 422 ? firstMessage(body) : null,
                    });
                }
            } catch {
                if (!controller.signal.aborted) {
                    setResult({
                        forDate: paidDate,
                        nextDueDate: null,
                        ok: false,
                        message: null,
                    });
                }
            }
        }, PREVIEW_DEBOUNCE_MS);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [asset.id, item.id, paidDate, enabled]);

    return result;
}

type FormProps = {
    asset: ChildItemAsset;
    item: ChildItemA;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onCancel: () => void;
    onSaved: () => void;
};

function SettleForm({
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
    // Dibekukan saat dialog dibuka: periode yang dilihat pengguna, bukan yang terkini dari prop.
    const [periodDueDate] = useState(item.active_due_date);
    const [today] = useState(() => todayInWib());
    const [warning, setWarning] = useState<PaidBeforePreviousWarning | null>(
        null,
    );

    const form = useForm({
        paid_date: today,
        cost: '',
        note: '',
    });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;
    const confirming = warning !== null && warning.paid_date === data.paid_date;

    // Teks mentah ('01/10') bukan ISO. Perbandingan string tanggal wajib
    // didahului isIsoDate (G-191); masker saat ini sudah membuat teks mentah
    // selalu lebih kecil dari MIN_DATE, tetapi aturan ini tidak boleh
    // bergantung pada bentuk masker.
    const dateValid =
        isIsoDate(data.paid_date) &&
        data.paid_date >= MIN_DATE &&
        data.paid_date <= today;
    const preview = usePreview(asset, item, data.paid_date, dateValid);
    const previewLoading =
        dateValid && (preview === null || preview.forDate !== data.paid_date);

    const id = (name: string) => `${uid}-${name}`;
    const describedBy = (name: 'paid_date' | 'cost' | 'note') =>
        errors[name] ? id(`${name}-error`) : undefined;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current) {
            return;
        }

        submitting.current = true;

        form.transform((current) => {
            const sent: Record<string, unknown> = {
                period_due_date: periodDueDate,
                paid_date: current.paid_date,
            };
            // Titik desimal yang menggantung ("5.") dibuang; kosong berarti tanpa biaya.
            const cost = current.cost.replace(/\.$/, '');

            if (cost !== '') {
                sent.cost = cost;
            }

            if (current.note.trim() !== '') {
                sent.note = current.note;
            }

            if (warning !== null && warning.paid_date === current.paid_date) {
                sent.confirm_paid_date = warning.paid_date;
            }

            return sent as typeof current;
        });

        form.post(
            AssetChildItemSettlementController.store.url([asset.id, item.id]),
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onSuccess: (page: Page) => {
                    const flashed = (
                        page.flash as {
                            child_item_warning?: PaidBeforePreviousWarning;
                        }
                    ).child_item_warning;

                    if (flashed) {
                        // Belum tersimpan: dialog tetap terbuka menunggu konfirmasi.
                        setWarning(flashed);

                        return;
                    }

                    onSaved();
                },
                onFinish: () => {
                    submitting.current = false;
                    setProcessing(false);
                },
            },
        );
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
            <FormErrorBox
                title={t('child_item.settle.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <p className="text-foreground text-[13px] font-bold">
                {t('child_item.settle.period_line', {
                    date: formatCalendarDate(periodDueDate),
                })}
            </p>

            <Field>
                <Label htmlFor={id('paid_date')}>
                    {t('child_item.settle.paid_date')}
                </Label>
                <DateField
                    id={id('paid_date')}
                    min={MIN_DATE}
                    max={today}
                    value={data.paid_date}
                    onChange={(value) => setData('paid_date', value)}
                    required
                    aria-invalid={errors.paid_date ? true : undefined}
                    aria-describedby={describedBy('paid_date')}
                    className={cn(fieldClass, errors.paid_date && invalidClass)}
                />
                <InputError
                    id={id('paid_date-error')}
                    className="text-xs"
                    message={errors.paid_date}
                />
            </Field>

            <Field>
                <Label htmlFor={id('cost')}>
                    {t('child_item.settle.cost_optional')}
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
                <Label htmlFor={id('note')}>
                    {t('child_item.settle.note_optional')}
                </Label>
                <textarea
                    id={id('note')}
                    rows={3}
                    maxLength={1000}
                    value={data.note}
                    onChange={(event) => setData('note', event.target.value)}
                    aria-invalid={errors.note ? true : undefined}
                    aria-describedby={describedBy('note')}
                    className={cn(fieldClass, errors.note && invalidClass)}
                />
                <InputError
                    id={id('note-error')}
                    className="text-xs"
                    message={errors.note}
                />
            </Field>

            <section
                aria-labelledby={id('preview-title')}
                className="bg-surface grid gap-1 px-3 py-2.5"
            >
                <h3
                    id={id('preview-title')}
                    className="text-foreground text-[13px] font-bold"
                >
                    {t('child_item.settle.preview_title')}
                </h3>
                <p
                    data-testid="settle-preview"
                    aria-live="polite"
                    className="text-foreground text-[13px]"
                >
                    {previewLoading
                        ? t('child_item.settle.preview_loading')
                        : !dateValid || preview === null || !preview.ok
                          ? ((dateValid ? preview?.message : null) ??
                            t('child_item.settle.preview_unavailable'))
                          : preview.nextDueDate === null
                            ? t('child_item.settle.preview_none')
                            : formatCalendarDate(preview.nextDueDate)}
                </p>
            </section>

            {/* Wadah live selalu ada di DOM agar kemunculan peringatan diumumkan; -mt-5 meniadakan celah saat kosong. */}
            <div aria-live="polite" className="empty:-mt-5">
                {confirming && warning && (
                    <div
                        role="note"
                        className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex gap-2 border-y-2 px-3 py-2.5 text-[13px]"
                    >
                        <TriangleAlert
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                        <div className="grid gap-1">
                            <p className="font-extrabold">
                                {t('child_item.settle.warning_title')}
                            </p>
                            <p>
                                {t('child_item.warning.paid_before_previous', {
                                    name: warning.name,
                                    previous_paid_date: formatCalendarDate(
                                        warning.previous_paid_date,
                                    ),
                                    paid_date: formatCalendarDate(
                                        warning.paid_date,
                                    ),
                                })}
                            </p>
                        </div>
                    </div>
                )}
            </div>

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
                        : confirming
                          ? t('child_item.settle.save_anyway')
                          : t('child_item.form.save')}
                </Button>
            </DialogFooter>
        </form>
    );
}
