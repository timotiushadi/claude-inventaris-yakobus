import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import BulkTransferController from '@/actions/App/Http/Controllers/Movements/BulkTransferController';
import LoanController from '@/actions/App/Http/Controllers/Movements/LoanController';
import MovementController from '@/actions/App/Http/Controllers/Movements/MovementController';
import TransferLedgerController from '@/actions/App/Http/Controllers/Movements/TransferLedgerController';
import type { CorrectionOptions } from '@/components/movements/movement-correction-dialog';
import { MovementTable } from '@/components/movements/movement-table';
import type { MovementRow } from '@/components/movements/movement-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useMoveCart } from '@/hooks/use-move-cart';
import { useTranslation } from '@/lib/translations';
import { index as scanIndex } from '@/routes/scan';

type Filters = { from?: string; to?: string; kind?: string };

const KINDS = ['permanen', 'massal', 'peminjaman'] as const;

const selectClass =
    'bg-surface border-divider text-foreground focus-visible:border-primary h-11 w-full border px-2.5 text-sm md:h-9';

type Props = {
    movements: {
        data: MovementRow[];
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
        prev_url: string | null;
        next_url: string | null;
    };
    filters: Filters;
    /** Ada riwayat sama sekali di tenant ini (ST-P1: beda dengan hasil filter kosong). */
    has_any: boolean;
    can: { move_cta: boolean; view_asset: boolean; move: boolean };
    /** Pilihan Alasan dialog Koreksi (SCR-F09); null tanpa wewenang `asset.move`. */
    correction_options: CorrectionOptions | null;
};

/**
 * SCR-F01 Riwayat Pemindahan (`movement_history`), checkpoint 5.1b. Pola
 * ST-P1, mengikuti Daftar Aset: penyaringan dan paginasi dijalankan server
 * (`MovementHistoryQuery`); halaman hanya mengirim rentang tanggal WIB lewat
 * query string. Layar baca: tanpa tombol ubah atau hapus (BR-20, S-04); satu-satunya
 * tombol per baris adalah Koreksi (5.2, `correction_options`). Tombol
 * Pindahkan Aset (`can.move_cta`) menuju pemindai, tempat aset dipilih dan
 * dialog pemindahan dibuka dari kartunya. Tombol Pemindahan Massal (`can.move`,
 * 5.3) membuka SCR-F03 dengan isi keranjang; filter Bentuk (`kind`) menyaring
 * permanen/massal/peminjaman, tanpa saringan per batch (G-125). Sejak 5.4b baris
 * peminjaman (`type = loan`, satu per peminjaman, tanpa Ruangan dan tanpa Koreksi)
 * ikut tampil, dan tautan Peminjaman Aktif menuju SCR-F05.
 */
export default function MovementsIndex({
    movements,
    filters,
    has_any: hasAny,
    can,
    correction_options: correctionOptions,
}: Props) {
    const t = useTranslation();
    const cart = useMoveCart();
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');
    const [kind, setKind] = useState(filters.kind ?? '');
    const hasFilter = Boolean(filters.from || filters.to || filters.kind);

    const visit = (next: Filters) => {
        const params = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value),
        );

        router.get(MovementController.index().url, params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const apply = (event: FormEvent) => {
        event.preventDefault();
        visit({ from, to, kind });
    };

    const reset = () => {
        setFrom('');
        setTo('');
        setKind('');
        visit({});
    };

    return (
        <>
            <Head title={t('movement_history.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('movement_history.title')}
                    </h1>
                    <div className="flex flex-wrap items-start gap-2">
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={LoanController.index()}>
                                {t('movement_history.loans_link')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={TransferLedgerController.index()}>
                                {t('movement_history.ledger_link')}
                            </Link>
                        </Button>
                        {can.move && (
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11"
                            >
                                <Link
                                    href={BulkTransferController.create({
                                        query: { ids: cart.ids },
                                    })}
                                >
                                    {cart.count > 0
                                        ? t('movement_history.bulk_cta_count', {
                                              count: cart.count,
                                          })
                                        : t('movement_history.bulk_cta')}
                                </Link>
                            </Button>
                        )}
                        {can.move_cta && (
                            <div className="grid max-w-64 justify-items-start gap-1">
                                <Button asChild className="min-h-11">
                                    <Link href={scanIndex()}>
                                        {t('movement_history.move_cta')}
                                    </Link>
                                </Button>
                                <p className="text-foreground text-xs">
                                    {t('movement_history.move_cta_hint')}
                                </p>
                            </div>
                        )}
                    </div>
                </div>

                <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                    {t('movement_history.append_only')}
                </p>

                {hasAny && (
                    <form
                        onSubmit={apply}
                        className="flex flex-wrap items-end gap-2"
                        role="search"
                    >
                        <div className="grid gap-1.5">
                            <Label htmlFor="movement-from">
                                {t('movement_history.filters.from')}
                            </Label>
                            <Input
                                id="movement-from"
                                type="date"
                                value={from}
                                max={to || undefined}
                                onChange={(event) =>
                                    setFrom(event.target.value)
                                }
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="movement-to">
                                {t('movement_history.filters.to')}
                            </Label>
                            <Input
                                id="movement-to"
                                type="date"
                                value={to}
                                min={from || undefined}
                                onChange={(event) => setTo(event.target.value)}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="movement-kind">
                                {t('movement_history.filters.kind')}
                            </Label>
                            <select
                                id="movement-kind"
                                value={kind}
                                onChange={(event) =>
                                    setKind(event.target.value)
                                }
                                className={selectClass}
                            >
                                <option value="">
                                    {t('movement_history.filters.kind_all')}
                                </option>
                                {KINDS.map((value) => (
                                    <option key={value} value={value}>
                                        {t(`movement_history.kind.${value}`)}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <Button type="submit" className="h-11 md:h-9">
                            {t('movement_history.filters.apply')}
                        </Button>
                        {hasFilter && (
                            <Button
                                type="button"
                                className="h-11 md:h-9"
                                variant="outline"
                                onClick={reset}
                            >
                                {t('movement_history.filters.reset')}
                            </Button>
                        )}
                        <p className="text-foreground/70 w-full text-xs">
                            {t('movement_history.filters.note')}
                        </p>
                    </form>
                )}

                {movements.data.length === 0 ? (
                    <div className="grid justify-items-center gap-3 py-8 text-center">
                        <p className="text-foreground text-sm">
                            {hasAny
                                ? t('movement_history.no_results')
                                : can.move_cta
                                  ? t('movement_history.empty')
                                  : t('movement_history.empty_readonly')}
                        </p>
                        {hasAny && hasFilter && (
                            <Button
                                type="button"
                                className="h-11 md:h-9"
                                variant="outline"
                                onClick={reset}
                            >
                                {t('movement_history.filters.reset')}
                            </Button>
                        )}
                    </div>
                ) : (
                    <>
                        <MovementTable
                            rows={movements.data}
                            canViewAsset={can.view_asset}
                            correctionOptions={correctionOptions}
                        />

                        <div className="flex flex-wrap items-center justify-between gap-2 text-[13px]">
                            <span>
                                {t('movement_history.range', {
                                    from: movements.from ?? 0,
                                    to: movements.to ?? 0,
                                    total: movements.total,
                                })}
                            </span>
                            <div className="flex items-center gap-2">
                                <span>
                                    {t('movement_history.page', {
                                        page: movements.current_page,
                                        last: movements.last_page,
                                    })}
                                </span>
                                {movements.prev_url && (
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="outline"
                                        className="h-11 md:h-8"
                                    >
                                        <Link href={movements.prev_url}>
                                            {t('movement_history.previous')}
                                        </Link>
                                    </Button>
                                )}
                                {movements.next_url && (
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="outline"
                                        className="h-11 md:h-8"
                                    >
                                        <Link href={movements.next_url}>
                                            {t('movement_history.next')}
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

MovementsIndex.layout = {
    breadcrumbs: [
        {
            titleKey: 'movement_history.title',
            href: MovementController.index(),
        },
    ],
};
