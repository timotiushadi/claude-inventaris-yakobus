import { Head, Link, router } from '@inertiajs/react';
import type { Page } from '@inertiajs/core';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import BulkTransferController from '@/actions/App/Http/Controllers/Movements/BulkTransferController';
import QrRoomController from '@/actions/App/Http/Controllers/QrRoomController';
import { FormErrorBox } from '@/components/assets/child-items/form-parts';
import { BulkTransferResult } from '@/components/movements/bulk-transfer-result';
import type { BulkTransferResultData } from '@/components/movements/bulk-transfer-result';
import { BulkTransferRows } from '@/components/movements/bulk-transfer-rows';
import type {
    BulkTransferChoice,
    BulkTransferReason,
    BulkTransferRoom,
    BulkTransferRow,
} from '@/components/movements/bulk-transfer-rows';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { Skeleton } from '@/components/ui/skeleton';
import { useMoveCart } from '@/hooks/use-move-cart';
import { useTranslation } from '@/lib/translations';
import { index as scanIndex } from '@/routes/scan';

type Props = {
    rows: BulkTransferRow[];
    /** Id yang diminta tetapi tidak ada di tenant ini (atau tenant lain: tak dibedakan). */
    unavailable_ids: string[];
    truncated: boolean;
    options: { rooms: BulkTransferRoom[]; reasons: BulkTransferReason[] };
    /** Ruangan tujuan dari `?to=` (tombol "Pindahkan ke Sini" di SCR-D02, 5.7); null bila tidak ada atau tidak sah. */
    preset_destination?: { id: string; label: string } | null;
    max_assets: number;
    can: { scan: boolean; view_history: boolean };
};

type Outcome = { result: BulkTransferResultData; skipped: number };

const selectClass =
    'bg-surface border-divider text-foreground focus-visible:border-primary min-h-11 w-full border px-2.5 py-1.5 text-sm md:min-h-9';

/**
 * SCR-F03 Pemindahan Massal (`bulk_transfer`), checkpoint 5.3 (BR-136,
 * G-79 sepola BR-157). Keranjang hidup di klien (`useMoveCart`, sessionStorage); halaman
 * ini memuat datanya dari server lewat `?ids[]=` dan menyimpan seluruhnya
 * dalam satu permintaan. Ruangan tujuan dan Alasan per aset, dengan tombol
 * "Terapkan ke semua". Baris yang sudah terhalang menurut server tidak
 * dikirim dan dihitung dilewati; server tetap menilai ulang semua yang
 * diterima. Satu permintaan tanpa progres per baris (penyimpangan ST-P6,
 * G-125). Dialog periode audit (BR-142) belum dirender: Fase 7.
 *
 * Tujuan terisi dari SCR-D02 (5.7, G-183): `preset_destination` mengisi
 * "tujuan semua" dan menjadi pilihan awal baris yang bisa dipindah dengan
 * lokasi berbeda. Pilihan awal itu diturunkan saat render, bukan disalin ke
 * state, jadi baris yang dimuat belakangan ikut terisi dan pilihan pengguna
 * selalu menang. Alasan tidak pernah terisi bawaan (BR-141).
 */
export default function BulkTransfer({
    rows,
    unavailable_ids: unavailableIds,
    truncated,
    options,
    preset_destination: preset = null,
    max_assets: maxAssets,
    can,
}: Props) {
    const t = useTranslation();
    const uid = useId();
    const cart = useMoveCart();
    const { ids: cartIds, remove: removeFromCart } = cart;

    const [choices, setChoices] = useState<
        Record<string, BulkTransferChoice | undefined>
    >({});
    const [destinationAll, setDestinationAll] = useState(preset?.id ?? '');
    const [reasonAll, setReasonAll] = useState('');
    const [appliedCount, setAppliedCount] = useState<number | null>(null);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<string[]>([]);
    const [outcome, setOutcome] = useState<Outcome | null>(null);
    const [droppedCount, setDroppedCount] = useState(0);
    const requested = useRef<string | null>(null);
    const submitting = useRef(false);

    const { rooms, reasons } = options;

    // Id yang sudah dimuat server (ada atau tidak ada). Keranjang yang memuat id di luar ini perlu dimuat ulang.
    const loaded = useMemo(
        () => new Set([...rows.map((row) => row.id), ...unavailableIds]),
        [rows, unavailableIds],
    );
    const needsLoad = cartIds.some((id) => !loaded.has(id));

    useEffect(() => {
        if (!needsLoad) {
            requested.current = null;

            return;
        }

        // Satu permintaan per isi keranjang, supaya id yang tak pernah kembali tidak membuat putaran.
        const signature = cartIds.join(',');

        if (requested.current === signature) {
            return;
        }

        requested.current = signature;
        router.get(
            BulkTransferController.create().url,
            { ids: cartIds, ...(preset ? { to: preset.id } : {}) },
            {
                replace: true,
                preserveState: true,
                preserveScroll: true,
                // Gagal memuat: lepaskan penanda supaya tidak skeleton terus dan bisa dicoba lagi.
                onError: () => {
                    requested.current = null;
                },
            },
        );
    }, [needsLoad, cartIds, preset]);

    useEffect(() => {
        const gone = unavailableIds.filter((id) => cartIds.includes(id));

        if (gone.length > 0) {
            removeFromCart(gone);
            setDroppedCount((count) => count + gone.length);
        }
    }, [unavailableIds, cartIds, removeFromCart]);

    const cartSet = useMemo(() => new Set(cartIds), [cartIds]);
    const visible = useMemo(
        () => rows.filter((row) => cartSet.has(row.id)),
        [rows, cartSet],
    );
    const movable = useMemo(
        () => visible.filter((row) => row.blocked_reason === null),
        [visible],
    );
    const skippedCount = visible.length - movable.length;
    const loading = cart.count > 0 && needsLoad;

    // Pilihan awal dari tujuan terisi: hanya baris yang bisa dipindah dan belum berada di sana.
    const effective = useMemo(() => {
        const base: Record<string, BulkTransferChoice | undefined> = {};

        if (preset) {
            for (const row of movable) {
                if (row.location_id !== preset.id) {
                    base[row.id] = { to: preset.id, reason: '' };
                }
            }
        }

        return { ...base, ...choices };
    }, [preset, movable, choices]);

    const isComplete = (row: BulkTransferRow): boolean => {
        const choice = effective[row.id];

        return (
            choice !== undefined &&
            choice.to !== row.location_id &&
            rooms.some((room) => room.id === choice.to) &&
            reasons.some((reason) => reason.id === choice.reason)
        );
    };

    const canSave =
        !processing &&
        movable.length > 0 &&
        movable.every((row) => isComplete(row));

    const choose = (id: string, patch: Partial<BulkTransferChoice>) =>
        setChoices((current) => ({
            ...current,
            [id]: {
                to: '',
                reason: '',
                ...effective[id],
                ...current[id],
                ...patch,
            },
        }));

    const applyDestinationToAll = () => {
        const targets = movable.filter(
            (row) => row.location_id !== destinationAll,
        );

        setChoices((current) => {
            const next = { ...current };

            for (const row of targets) {
                next[row.id] = {
                    reason: '',
                    ...effective[row.id],
                    ...next[row.id],
                    to: destinationAll,
                };
            }

            return next;
        });
        setAppliedCount(targets.length);
    };

    const applyReasonToAll = () => {
        setChoices((current) => {
            const next = { ...current };

            for (const row of movable) {
                next[row.id] = {
                    to: '',
                    ...effective[row.id],
                    ...next[row.id],
                    reason: reasonAll,
                };
            }

            return next;
        });
        setAppliedCount(movable.length);
    };

    const save = () => {
        if (!canSave || submitting.current) {
            return;
        }

        submitting.current = true;

        // Baris terhalang tidak dikirim (dilewati); yang dikirim membawa lokasi yang dilihat pengguna.
        const items = movable.map((row) => ({
            asset_id: row.id,
            to_location_id: effective[row.id]?.to ?? '',
            master_transfer_reason_id: effective[row.id]?.reason ?? '',
            expected_location_id: row.location_id,
        }));
        const skipped = skippedCount;

        router.post(
            BulkTransferController.store().url,
            { items },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors([]);
                },
                onSuccess: (page: Page) => {
                    const flashed = (
                        page.flash as {
                            bulk_transfer_result?: BulkTransferResultData;
                        }
                    ).bulk_transfer_result;

                    if (flashed) {
                        setOutcome({ result: flashed, skipped });
                        removeFromCart(
                            flashed.moved.map((item) => item.asset_id),
                        );
                    }
                },
                onError: (bag) =>
                    setErrors([...new Set(Object.values(bag).filter(Boolean))]),
                onFinish: () => {
                    submitting.current = false;
                    setProcessing(false);
                },
            },
        );
    };

    return (
        <>
            <Head title={t('movement_bulk.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="grid gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('movement_bulk.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('movement_bulk.subtitle')}
                    </p>
                    <p className="text-foreground/70 text-xs">
                        {t('movement_bulk.cart_count', {
                            count: cart.count,
                            max: maxAssets,
                        })}
                    </p>
                </div>

                {preset && (
                    <div className="bg-surface text-foreground grid gap-1 px-3 py-2.5 text-[13px]">
                        <p>
                            {t('movement_bulk.preset_notice', {
                                room: preset.label,
                            })}
                        </p>
                        <Link
                            href={QrRoomController.show(preset.id)}
                            className="inline-flex min-h-11 items-center underline underline-offset-4 md:min-h-0"
                        >
                            {t('movement_bulk.preset_back')}
                        </Link>
                    </div>
                )}

                {outcome && (
                    <BulkTransferResult
                        result={outcome.result}
                        skipped={outcome.skipped}
                        canViewHistory={can.view_history}
                    />
                )}

                {droppedCount > 0 && (
                    <p
                        role="status"
                        className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                    >
                        {t('movement_bulk.dropped', { count: droppedCount })}
                    </p>
                )}

                {truncated && (
                    <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                        {t('movement_bulk.truncated', { max: maxAssets })}
                    </p>
                )}

                {!cart.persistent && (
                    <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                        {t('movement_bulk.no_storage')}
                    </p>
                )}

                <FormErrorBox
                    title={t('movement_bulk.error_title')}
                    messages={errors}
                />

                {loading ? (
                    <div
                        role="status"
                        aria-label={t('movement_bulk.loading')}
                        className="grid gap-2"
                    >
                        {Array.from({ length: cart.count }, (_, index) => (
                            <Skeleton key={index} className="h-14 w-full" />
                        ))}
                    </div>
                ) : visible.length === 0 ? (
                    <div className="grid justify-items-center gap-3 py-8 text-center">
                        <p className="text-foreground text-sm">
                            {t('movement_bulk.empty')}
                        </p>
                        <div className="flex flex-wrap justify-center gap-2">
                            {can.scan && (
                                <Button asChild className="min-h-11">
                                    <Link href={scanIndex()}>
                                        {t('movement_bulk.scan')}
                                    </Link>
                                </Button>
                            )}
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link href={AssetController.index()}>
                                    {t('movement_bulk.asset_list')}
                                </Link>
                            </Button>
                        </div>
                    </div>
                ) : (
                    <>
                        <section
                            aria-labelledby={`${uid}-all-title`}
                            className="bg-surface grid gap-3 px-3 py-3 md:grid-cols-2"
                        >
                            <h2
                                id={`${uid}-all-title`}
                                className="text-foreground text-[13px] font-bold md:col-span-2"
                            >
                                {t('movement_bulk.apply_all_title')}
                            </h2>
                            <div className="grid gap-1.5">
                                <Label htmlFor={`${uid}-destination-all`}>
                                    {t('movement_bulk.destination_all')}
                                </Label>
                                <div className="flex flex-wrap items-start gap-2">
                                    <div className="min-w-56 flex-1">
                                        <SearchableSelect
                                            id={`${uid}-destination-all`}
                                            label={t(
                                                'asset_transfer.destination_placeholder',
                                            )}
                                            value={destinationAll}
                                            options={rooms.map((room) => ({
                                                value: room.id,
                                                label: room.label,
                                                searchText:
                                                    room.main_location ??
                                                    undefined,
                                            }))}
                                            onChange={setDestinationAll}
                                            texts={{
                                                searchPlaceholder: t(
                                                    'asset_transfer.destination_search.placeholder',
                                                ),
                                                allOption: t(
                                                    'asset_transfer.destination_placeholder',
                                                ),
                                                empty: t(
                                                    'asset_transfer.destination_search.empty',
                                                ),
                                                emptyDetail: t(
                                                    'asset_transfer.destination_search.empty_detail',
                                                ),
                                                hint: (count) =>
                                                    t(
                                                        'asset_transfer.destination_search.hint',
                                                        { count },
                                                    ),
                                                results: (count) =>
                                                    t(
                                                        'asset_transfer.destination_search.results',
                                                        { count },
                                                    ),
                                                selected: (room) =>
                                                    t(
                                                        'asset_transfer.destination_search.selected',
                                                        { room },
                                                    ),
                                            }}
                                        />
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={
                                            processing ||
                                            destinationAll === '' ||
                                            movable.length === 0
                                        }
                                        aria-label={t(
                                            'movement_bulk.apply_all_destination_label',
                                        )}
                                        onClick={applyDestinationToAll}
                                        className="min-h-11 disabled:opacity-45 md:min-h-9"
                                    >
                                        {t('movement_bulk.apply_all')}
                                    </Button>
                                </div>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor={`${uid}-reason-all`}>
                                    {t('movement_bulk.reason_all')}
                                </Label>
                                <div className="flex flex-wrap items-start gap-2">
                                    <select
                                        id={`${uid}-reason-all`}
                                        value={reasonAll}
                                        onChange={(event) =>
                                            setReasonAll(event.target.value)
                                        }
                                        className={`${selectClass} min-w-44 flex-1`}
                                    >
                                        <option value="">
                                            {t(
                                                'asset_transfer.reason_placeholder',
                                            )}
                                        </option>
                                        {reasons.map((reason) => (
                                            <option
                                                key={reason.id}
                                                value={reason.id}
                                            >
                                                {reason.name}
                                            </option>
                                        ))}
                                    </select>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={
                                            processing ||
                                            reasonAll === '' ||
                                            movable.length === 0
                                        }
                                        aria-label={t(
                                            'movement_bulk.apply_all_reason_label',
                                        )}
                                        onClick={applyReasonToAll}
                                        className="min-h-11 disabled:opacity-45 md:min-h-9"
                                    >
                                        {t('movement_bulk.apply_all')}
                                    </Button>
                                </div>
                            </div>
                            {appliedCount !== null && (
                                <p
                                    role="status"
                                    className="text-foreground text-xs md:col-span-2"
                                >
                                    {t('movement_bulk.apply_all_done', {
                                        count: appliedCount,
                                    })}
                                </p>
                            )}
                        </section>

                        <BulkTransferRows
                            rows={visible}
                            rooms={rooms}
                            reasons={reasons}
                            choices={effective}
                            disabled={processing}
                            onChoose={choose}
                            onRemove={(id) => removeFromCart([id])}
                        />

                        <div className="bg-surface sticky bottom-0 z-10 grid gap-2 px-3 py-2.5">
                            <p className="text-foreground text-sm font-bold">
                                {t('movement_bulk.summary', {
                                    move: movable.length,
                                    skip: skippedCount,
                                })}
                            </p>
                            {processing ? (
                                <p
                                    role="status"
                                    className="text-foreground text-[13px]"
                                >
                                    {t('movement_bulk.processing', {
                                        count: movable.length,
                                    })}
                                </p>
                            ) : (
                                !canSave &&
                                movable.length > 0 && (
                                    <p
                                        id={`${uid}-incomplete-hint`}
                                        className="text-foreground text-xs"
                                    >
                                        {t('movement_bulk.incomplete_hint')}
                                    </p>
                                )
                            )}
                            <div className="flex flex-wrap items-center gap-2">
                                <Button
                                    type="button"
                                    disabled={!canSave}
                                    aria-describedby={
                                        !canSave &&
                                        !processing &&
                                        movable.length > 0
                                            ? `${uid}-incomplete-hint`
                                            : undefined
                                    }
                                    onClick={save}
                                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                                >
                                    {t('movement_bulk.save')}
                                </Button>
                                <Button
                                    asChild
                                    variant="outline"
                                    className="min-h-11 flex-1 sm:flex-none"
                                >
                                    <Link href={AssetController.index()}>
                                        {t('movement_bulk.back')}
                                    </Link>
                                </Button>
                            </div>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

BulkTransfer.layout = {
    breadcrumbs: [
        {
            titleKey: 'movement_bulk.title',
            href: BulkTransferController.create(),
        },
    ],
};
