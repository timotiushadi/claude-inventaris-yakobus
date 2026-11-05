import { Head, Link, useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import PurchaseOrderController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderController';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import {
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import { AssetCandidateSearch } from '@/components/purchase-orders/asset-candidate-search';
import { MitraSelect } from '@/components/purchase-orders/mitra-select';
import { PoItemRows } from '@/components/purchase-orders/po-item-rows';
import { PoScanPanel } from '@/components/purchase-orders/po-scan-panel';
import type {
    MitraOption,
    PoCandidate,
    PoFormRow,
} from '@/components/purchase-orders/types';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type EditOrder = {
    id: string;
    po_number: string;
    po_type: string;
    revision: number;
    mitra_id: string;
    /** Null untuk Draft lama sebelum 6.6c: isian dibiarkan kosong dan wajib diisi saat simpan. */
    subject: string | null;
    planned_start_date: string | null;
    planned_end_date: string | null;
    problem_description: string | null;
    note: string | null;
    has_offer: boolean;
};

type Props = {
    po_type: 'rutin' | 'insidental';
    /** Null pada Buat; terisi pada Ubah Draft. */
    purchase_order: EditOrder | null;
    rows: PoFormRow[];
    unavailable_count: number;
    truncated: boolean;
    mitra_options: MitraOption[];
    limits: {
        max_items: number;
        offer_max_mb: number;
        offer_extensions: string[];
    };
    can: { scan_assets: boolean };
    /** Optional di server: hanya ada setelah partial reload kotak cari. */
    asset_candidates?: PoCandidate[];
    /** Optional di server: kata kunci yang dijawab `asset_candidates`. */
    asset_candidates_q?: string;
};

type FormShape = {
    mitra_id: string;
    subject: string;
    planned_start_date: string;
    planned_end_date: string;
    problem_description: string;
    note: string;
    offer: File | null;
    items: PoFormRow[];
};

/** Kunci galat yang punya bidang sendiri; sisanya (mis. `items`) masuk kotak galat tingkat form. */
const FIELD_KEYS = [
    'mitra_id',
    'subject',
    'planned_start_date',
    'planned_end_date',
    'problem_description',
    'note',
    'offer',
];

/**
 * SCR-G04 Buat PO dan SCR-G05 Ubah Draft (`purchase-orders.create` / `purchase-orders.edit`), checkpoint 6.5b: SATU
 * form untuk keduanya. Aset dipilih lewat `?ids[]=` (Rekomendasi), kotak cari, dan pindai QR (`PoScanPanel`); baris memakai satu
 * bentuk kandidat dari server. Form TIDAK memuat total dan tidak menghitung apa pun dari harga: harga selalu string
 * mentah, total hanya dari server (Detail PO, Q4).
 *
 * Kirim: Buat = `POST purchase-orders`; Ubah = `POST purchase-orders/{id}` dengan `_method: 'put'` + multipart
 * (PHP tidak mengurai multipart pada PUT asli), SELALU isian penuh (G-272: `note`/`problem_description` null
 * eksplisit, semua baris) dan `expected_revision` yang dibekukan saat halaman dibuka. `preserveState` agar konflik
 * (409) tidak mengosongkan isian.
 */
export default function PurchaseOrdersForm({
    po_type: poType,
    purchase_order: order,
    rows,
    unavailable_count: unavailableCount,
    truncated,
    mitra_options: mitraOptions,
    limits,
    can,
    asset_candidates: candidates,
    asset_candidates_q: candidatesQ,
}: Props) {
    const t = useTranslation();
    const uid = useId();
    const isInsidental = poType === 'insidental';
    const submitting = useRef(false);
    // Revisi yang dilihat pengguna saat membuka halaman: jangan dibaca dari prop sesudahnya.
    const [frozenRevision] = useState(order?.revision ?? null);

    const form = useForm<FormShape>({
        mitra_id: order?.mitra_id ?? '',
        subject: order?.subject ?? '',
        planned_start_date: order?.planned_start_date ?? '',
        planned_end_date: order?.planned_end_date ?? '',
        problem_description: order?.problem_description ?? '',
        note: order?.note ?? '',
        offer: null,
        items: rows,
    });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;
    const atLimit = data.items.length >= limits.max_items;
    const existingIds = new Set(data.items.map((row) => row.asset_id));

    const itemFieldKeys = Object.keys(errors).filter((key) =>
        key.startsWith('items.'),
    );

    const changeRow = (index: number, patch: Partial<PoFormRow>) =>
        setData(
            'items',
            data.items.map((row, at) =>
                at === index ? { ...row, ...patch } : row,
            ),
        );

    const removeRow = (index: number) =>
        setData(
            'items',
            data.items.filter((_, at) => at !== index),
        );

    const addCandidate = (candidate: PoCandidate) => {
        if (atLimit || existingIds.has(candidate.asset_id)) {
            return;
        }

        setData('items', [
            ...data.items,
            { ...candidate, unit_price: '', quantity: 1, note: '' },
        ]);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (submitting.current || form.processing) {
            return;
        }

        submitting.current = true;

        form.transform((current) => {
            const sent: Record<string, unknown> = {
                mitra_id: current.mitra_id,
                // SELALU dikirim (PUT = penggantian penuh, G-272): Perihal kosong menghasilkan galat per kunci di
                // isiannya, bukan 422 yang tak terlihat; tanggal kosong = null. Teks mentah DateField yang belum
                // lengkap diteruskan apa adanya dan ditolak server (klien tidak membandingkan tanggal).
                subject: current.subject === '' ? null : current.subject,
                planned_start_date:
                    current.planned_start_date === ''
                        ? null
                        : current.planned_start_date,
                planned_end_date:
                    current.planned_end_date === ''
                        ? null
                        : current.planned_end_date,
                problem_description:
                    isInsidental && current.problem_description !== ''
                        ? current.problem_description
                        : null,
                note: current.note === '' ? null : current.note,
                // Harga tetap string mentah (tanpa Number): server memeriksa polanya.
                items: current.items.map((row) => ({
                    asset_id: row.asset_id,
                    unit_price: row.unit_price,
                    quantity: row.quantity,
                    note: row.note === '' ? null : row.note,
                })),
            };

            if (order === null) {
                sent.po_type = poType;
            } else {
                sent._method = 'put';
                sent.expected_revision = frozenRevision;
            }

            if (current.offer !== null) {
                sent.offer = current.offer;
            }

            return sent as unknown as FormShape;
        });

        form.post(
            order === null
                ? PurchaseOrderController.store.url()
                : PurchaseOrderController.update.url(order.id),
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onFinish: () => {
                    submitting.current = false;
                },
            },
        );
    };

    const title =
        order === null
            ? t(`purchase_order.form.title_create_${poType}`)
            : t('purchase_order.form.title_edit', { number: order.po_number });
    const backHref =
        order === null
            ? PurchaseOrderScreenController.index()
            : PurchaseOrderScreenController.show(order.id);

    return (
        <>
            <Head title={title} />

            <form
                onSubmit={submit}
                noValidate
                className="flex h-full flex-1 flex-col gap-5 p-4"
            >
                <Link
                    href={backHref}
                    className="text-foreground text-[13px] underline-offset-2 hover:underline"
                >
                    {order === null
                        ? t('purchase_order.form.back_list')
                        : t('purchase_order.form.back_detail')}
                </Link>

                <h1 className="text-h5 text-foreground font-extrabold">
                    {title}
                </h1>

                <p
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {t('purchase_order.form.scope_note')}
                </p>

                {unavailableCount > 0 && (
                    <p role="note" className="text-foreground text-[13px]">
                        {t('purchase_order.form.unavailable', {
                            count: unavailableCount,
                        })}
                    </p>
                )}
                {truncated && (
                    <p role="note" className="text-foreground text-[13px]">
                        {t('purchase_order.form.truncated', {
                            max: limits.max_items,
                        })}
                    </p>
                )}

                <FormErrorBox
                    title={t('purchase_order.form.error_title')}
                    messages={formLevelErrors(errors, [
                        ...FIELD_KEYS,
                        ...itemFieldKeys,
                    ])}
                />

                <MitraSelect
                    value={data.mitra_id}
                    options={mitraOptions}
                    onChange={(value) => setData('mitra_id', value)}
                    error={errors.mitra_id}
                />

                <div className="grid gap-2">
                    <Label htmlFor={`${uid}-subject`}>
                        {t('purchase_order.form.subject')}
                    </Label>
                    <Input
                        id={`${uid}-subject`}
                        value={data.subject}
                        maxLength={150}
                        required
                        placeholder={t('purchase_order.form.subject_hint')}
                        onChange={(event) =>
                            setData('subject', event.target.value)
                        }
                        aria-invalid={errors.subject ? true : undefined}
                        aria-describedby={
                            errors.subject ? `${uid}-subject-error` : undefined
                        }
                        className={cn(errors.subject && invalidClass)}
                    />
                    <InputError
                        id={`${uid}-subject-error`}
                        className="text-xs"
                        message={errors.subject}
                    />
                </div>

                <fieldset className="grid gap-2">
                    <legend className="text-foreground text-sm font-medium">
                        {t('purchase_order.form.plan')}
                    </legend>
                    <p
                        id={`${uid}-plan-hint`}
                        className="text-foreground/70 text-xs"
                    >
                        {t('purchase_order.form.plan_hint')}
                    </p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor={`${uid}-plan-start`}>
                                {t('purchase_order.form.plan_start')}
                            </Label>
                            <DateField
                                id={`${uid}-plan-start`}
                                value={data.planned_start_date}
                                onChange={(value) =>
                                    setData('planned_start_date', value)
                                }
                                aria-invalid={
                                    errors.planned_start_date ? true : undefined
                                }
                                aria-describedby={`${uid}-plan-hint${errors.planned_start_date ? ` ${uid}-plan-start-error` : ''}`}
                            />
                            <InputError
                                id={`${uid}-plan-start-error`}
                                className="text-xs"
                                message={errors.planned_start_date}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={`${uid}-plan-end`}>
                                {t('purchase_order.form.plan_end')}
                            </Label>
                            <DateField
                                id={`${uid}-plan-end`}
                                value={data.planned_end_date}
                                onChange={(value) =>
                                    setData('planned_end_date', value)
                                }
                                aria-invalid={
                                    errors.planned_end_date ? true : undefined
                                }
                                aria-describedby={`${uid}-plan-hint${errors.planned_end_date ? ` ${uid}-plan-end-error` : ''}`}
                            />
                            <InputError
                                id={`${uid}-plan-end-error`}
                                className="text-xs"
                                message={errors.planned_end_date}
                            />
                        </div>
                    </div>
                </fieldset>

                {isInsidental && (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor={`${uid}-problem`}>
                                {t('purchase_order.form.problem')}
                            </Label>
                            <textarea
                                id={`${uid}-problem`}
                                rows={3}
                                value={data.problem_description}
                                onChange={(event) =>
                                    setData(
                                        'problem_description',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    errors.problem_description
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    errors.problem_description
                                        ? `${uid}-problem-error`
                                        : undefined
                                }
                                className={cn(
                                    fieldClass,
                                    'min-h-24',
                                    errors.problem_description && invalidClass,
                                )}
                            />
                            <InputError
                                id={`${uid}-problem-error`}
                                className="text-xs"
                                message={errors.problem_description}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor={`${uid}-offer`}>
                                {t('purchase_order.form.offer')}
                            </Label>
                            <input
                                id={`${uid}-offer`}
                                type="file"
                                accept={limits.offer_extensions
                                    .map((extension) => `.${extension}`)
                                    .join(',')}
                                onChange={(event) =>
                                    setData(
                                        'offer',
                                        event.target.files?.[0] ?? null,
                                    )
                                }
                                aria-invalid={errors.offer ? true : undefined}
                                aria-describedby={`${uid}-offer-hint${errors.offer ? ` ${uid}-offer-error` : ''}`}
                                className={cn(
                                    fieldClass,
                                    errors.offer && invalidClass,
                                )}
                            />
                            <p
                                id={`${uid}-offer-hint`}
                                className="text-foreground/70 text-xs"
                            >
                                {t('purchase_order.form.offer_hint', {
                                    max: limits.offer_max_mb,
                                })}
                                {order?.has_offer &&
                                    ` ${t('purchase_order.form.offer_stored_hint')}`}
                            </p>
                            <InputError
                                id={`${uid}-offer-error`}
                                className="text-xs"
                                message={errors.offer}
                            />
                        </div>
                    </>
                )}

                <div className="grid gap-2">
                    <Label htmlFor={`${uid}-note`}>
                        {t('purchase_order.form.note_optional')}
                    </Label>
                    <textarea
                        id={`${uid}-note`}
                        rows={2}
                        value={data.note}
                        onChange={(event) =>
                            setData('note', event.target.value)
                        }
                        aria-invalid={errors.note ? true : undefined}
                        aria-describedby={
                            errors.note ? `${uid}-note-error` : undefined
                        }
                        className={cn(fieldClass, errors.note && invalidClass)}
                    />
                    <InputError
                        id={`${uid}-note-error`}
                        className="text-xs"
                        message={errors.note}
                    />
                </div>

                <section
                    aria-labelledby={`${uid}-assets`}
                    className="grid gap-3"
                >
                    <h2
                        id={`${uid}-assets`}
                        className="text-foreground text-[17px] font-bold"
                    >
                        {t('purchase_order.form.assets_heading')} (
                        {data.items.length}/{limits.max_items})
                    </h2>

                    {data.items.length === 0 ? (
                        <p className="text-foreground text-[13px]">
                            {t('purchase_order.form.assets_empty')}
                        </p>
                    ) : (
                        <PoItemRows
                            rows={data.items}
                            errors={errors}
                            onChange={changeRow}
                            onRemove={removeRow}
                        />
                    )}

                    {can.scan_assets && (
                        <>
                            <PoScanPanel
                                existingIds={existingIds}
                                atLimit={atLimit}
                                maxItems={limits.max_items}
                                onAdd={addCandidate}
                            />
                            {/* Jalan keluar bila kamera ditolak atau tak ada: kotak cari selalu dirender. */}
                            <AssetCandidateSearch
                                candidates={candidates}
                                answeredFor={candidatesQ}
                                existingIds={existingIds}
                                disabledReason={
                                    atLimit
                                        ? t('purchase_order.form.max_reached', {
                                              max: limits.max_items,
                                          })
                                        : null
                                }
                                onAdd={addCandidate}
                            />
                        </>
                    )}
                </section>

                <div className="flex flex-wrap gap-2">
                    <Button
                        type="submit"
                        className="min-h-11"
                        disabled={form.processing}
                    >
                        {form.processing
                            ? t('purchase_order.form.saving')
                            : t('purchase_order.form.save')}
                    </Button>
                    <Button asChild variant="outline" className="min-h-11">
                        <Link href={backHref}>
                            {t('purchase_order.form.cancel')}
                        </Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

PurchaseOrdersForm.layout = (props: {
    purchase_order: { id: string } | null;
}) => ({
    breadcrumbs: [
        {
            titleKey: 'purchase_order.list.title',
            href: PurchaseOrderScreenController.index(),
        },
        props.purchase_order === null
            ? {
                  titleKey: 'purchase_order.form.breadcrumb_create',
                  href: PurchaseOrderScreenController.index(),
              }
            : {
                  titleKey: 'purchase_order.form.breadcrumb_edit',
                  href: PurchaseOrderScreenController.edit(
                      props.purchase_order.id,
                  ),
              },
    ],
});
