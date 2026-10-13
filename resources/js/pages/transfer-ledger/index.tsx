import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import IncomingGrantController from '@/actions/App/Http/Controllers/Movements/IncomingGrantController';
import LoanController from '@/actions/App/Http/Controllers/Movements/LoanController';
import MovementController from '@/actions/App/Http/Controllers/Movements/MovementController';
import TransferLedgerController from '@/actions/App/Http/Controllers/Movements/TransferLedgerController';
import { WarningBanner } from '@/components/dashboard/warning-banner';
import { LedgerTable } from '@/components/transfer-ledger/ledger-table';
import type {
    LedgerRow,
    LedgerStepKey,
    LedgerType,
} from '@/components/transfer-ledger/types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';

type Filters = {
    type?: string;
    direction?: string;
    status?: string;
    from?: string;
    to?: string;
};

const TYPES: LedgerType[] = ['pinjam', 'hibah'];
const STATUSES: LedgerStepKey[] = [
    'diajukan',
    'berjalan',
    'dikembalikan',
    'ditutup_di_asal',
    'terbit_di_tujuan',
    'selesai',
    'dibatalkan',
];
/** Nilai filter Status untuk tampilan turunan Tertahan (bukan status yang disimpan). */
const STATUS_HELD = 'tertahan';

const selectClass =
    'bg-surface border-divider text-foreground focus-visible:border-primary h-11 w-full border px-2.5 text-sm md:h-9';

type Props = {
    transfers: {
        data: LedgerRow[];
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
        prev_url: string | null;
        next_url: string | null;
    };
    filters: Filters;
    /** Ada catatan Buku sama sekali di sisi tenant ini (ST-P1: beda dengan hasil filter kosong). */
    has_any: boolean;
    /** Jumlah catatan Tertahan di sisi tenant ini, TANPA filter. */
    held_count: number;
    /** Petunjuk tautan aset sudah ada di tiap baris asal (`asset_href`); tidak dipakai di klien. */
    can: { view_asset: boolean; receive_grant?: boolean };
};

/**
 * SCR-F11 Buku Perpindahan Antar Tenant (`transfer-ledger.index`), checkpoint 5.5b,
 * ADR-0012 butir 5. Pola ST-P1, mengikuti Peminjaman Aktif: penyaringan dan paginasi
 * dijalankan server (`TransferLedgerListQuery`); halaman hanya mengirim filter lewat
 * query string. Layar baca hanya-tambah (BR-20, BR-175, S-04): tanpa tombol ubah, hapus,
 * atau kolom Aksi. Tiap tenant hanya melihat sisinya sendiri; sisi tujuan tidak melihat
 * ruangan asal, catatan, pelaku, atau tautan aset. Pita amber bila ada yang Tertahan
 * adalah peringatan yang tidak memblokir (S-03); Tertahan adalah tampilan turunan dari
 * server, bukan status. Menu ponsel hanya merender induk "Pemindahan", jadi tautan
 * di header Riwayat Pemindahan dan Peminjaman Aktif menjadi satu-satunya jalan ke layar
 * ini di ponsel.
 */
export default function TransferLedgerIndex({
    transfers,
    filters,
    has_any: hasAny,
    held_count: heldCount,
    can,
}: Props) {
    const t = useTranslation();
    const [type, setType] = useState(filters.type ?? '');
    const [direction, setDirection] = useState(filters.direction ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');
    const hasFilter = Boolean(
        filters.type ||
        filters.direction ||
        filters.status ||
        filters.from ||
        filters.to,
    );

    const visit = (next: Filters) => {
        const params = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value),
        );

        router.get(TransferLedgerController.index().url, params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const apply = (event: FormEvent) => {
        event.preventDefault();
        visit({ type, direction, status, from, to });
    };

    const reset = () => {
        setType('');
        setDirection('');
        setStatus('');
        setFrom('');
        setTo('');
        visit({});
    };

    return (
        <>
            <Head title={t('transfer_ledger.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="grid gap-1">
                        <h1 className="text-h5 text-foreground font-extrabold">
                            {t('transfer_ledger.title')}
                        </h1>
                        <p className="text-foreground text-[13px]">
                            {t('transfer_ledger.subtitle')}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-start gap-2">
                        {can?.receive_grant === true && (
                            <Button asChild className="min-h-11">
                                <Link href={IncomingGrantController.index()}>
                                    {t('transfer_ledger.receive_link')}
                                </Link>
                            </Button>
                        )}
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={MovementController.index()}>
                                {t('transfer_ledger.movements_link')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={LoanController.index()}>
                                {t('transfer_ledger.loans_link')}
                            </Link>
                        </Button>
                    </div>
                </div>

                {heldCount > 0 && (
                    <WarningBanner>
                        <span>
                            {t('transfer_ledger.held_banner', {
                                count: heldCount,
                            })}
                        </span>
                        {filters.status !== STATUS_HELD && (
                            <Link
                                href={TransferLedgerController.index({
                                    query: { status: STATUS_HELD },
                                })}
                                className="inline-flex min-h-11 shrink-0 items-center font-bold underline underline-offset-2"
                            >
                                {t('transfer_ledger.held_banner_action')}
                            </Link>
                        )}
                    </WarningBanner>
                )}

                {hasAny && (
                    <form
                        onSubmit={apply}
                        className="flex flex-wrap items-end gap-2"
                        role="search"
                    >
                        <div className="grid gap-1.5">
                            <Label htmlFor="ledger-type">
                                {t('transfer_ledger.filters.type')}
                            </Label>
                            <select
                                id="ledger-type"
                                value={type}
                                onChange={(event) =>
                                    setType(event.target.value)
                                }
                                className={selectClass}
                            >
                                <option value="">
                                    {t('transfer_ledger.filters.all')}
                                </option>
                                {TYPES.map((value) => (
                                    <option key={value} value={value}>
                                        {t(`transfer_ledger.type.${value}`)}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ledger-direction">
                                {t('transfer_ledger.filters.direction')}
                            </Label>
                            <select
                                id="ledger-direction"
                                value={direction}
                                onChange={(event) =>
                                    setDirection(event.target.value)
                                }
                                className={selectClass}
                            >
                                <option value="">
                                    {t('transfer_ledger.filters.all')}
                                </option>
                                <option value="out">
                                    {t('transfer_ledger.filters.direction_out')}
                                </option>
                                <option value="in">
                                    {t('transfer_ledger.filters.direction_in')}
                                </option>
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ledger-status">
                                {t('transfer_ledger.filters.status')}
                            </Label>
                            <select
                                id="ledger-status"
                                value={status}
                                onChange={(event) =>
                                    setStatus(event.target.value)
                                }
                                className={selectClass}
                            >
                                <option value="">
                                    {t('transfer_ledger.filters.all')}
                                </option>
                                <option value={STATUS_HELD}>
                                    {t('transfer_ledger.filters.held')}
                                </option>
                                {STATUSES.map((value) => (
                                    <option key={value} value={value}>
                                        {t(`transfer_ledger.status.${value}`)}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ledger-from">
                                {t('transfer_ledger.filters.from')}
                            </Label>
                            <Input
                                id="ledger-from"
                                type="date"
                                value={from}
                                max={to || undefined}
                                onChange={(event) =>
                                    setFrom(event.target.value)
                                }
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ledger-to">
                                {t('transfer_ledger.filters.to')}
                            </Label>
                            <Input
                                id="ledger-to"
                                type="date"
                                value={to}
                                min={from || undefined}
                                onChange={(event) => setTo(event.target.value)}
                            />
                        </div>
                        <Button type="submit" className="h-11 md:h-9">
                            {t('transfer_ledger.filters.apply')}
                        </Button>
                        {hasFilter && (
                            <Button
                                type="button"
                                className="h-11 md:h-9"
                                variant="outline"
                                onClick={reset}
                            >
                                {t('transfer_ledger.filters.reset')}
                            </Button>
                        )}
                    </form>
                )}

                {transfers.data.length === 0 ? (
                    <div className="grid justify-items-center gap-3 py-8 text-center">
                        <h2 className="text-foreground text-sm font-bold">
                            {hasAny
                                ? t('transfer_ledger.empty.filtered_title')
                                : t('transfer_ledger.empty.none_title')}
                        </h2>
                        <p className="text-foreground max-w-prose text-sm">
                            {hasAny
                                ? t('transfer_ledger.empty.filtered_body')
                                : t('transfer_ledger.empty.none_body')}
                        </p>
                        {hasAny && hasFilter && (
                            <Button
                                type="button"
                                className="h-11 md:h-9"
                                variant="outline"
                                onClick={reset}
                            >
                                {t('transfer_ledger.filters.reset')}
                            </Button>
                        )}
                    </div>
                ) : (
                    <>
                        <LedgerTable rows={transfers.data} />

                        <div className="flex flex-wrap items-center justify-between gap-2 text-[13px]">
                            <span>
                                {t('transfer_ledger.range', {
                                    from: transfers.from ?? 0,
                                    to: transfers.to ?? 0,
                                    total: transfers.total,
                                })}
                            </span>
                            <div className="flex items-center gap-2">
                                <span>
                                    {t('transfer_ledger.page', {
                                        page: transfers.current_page,
                                        last: transfers.last_page,
                                    })}
                                </span>
                                {transfers.prev_url && (
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="outline"
                                        className="h-11 md:h-8"
                                    >
                                        <Link href={transfers.prev_url}>
                                            {t('transfer_ledger.previous')}
                                        </Link>
                                    </Button>
                                )}
                                {transfers.next_url && (
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="outline"
                                        className="h-11 md:h-8"
                                    >
                                        <Link href={transfers.next_url}>
                                            {t('transfer_ledger.next')}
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

TransferLedgerIndex.layout = {
    breadcrumbs: [
        {
            titleKey: 'transfer_ledger.title',
            href: TransferLedgerController.index(),
        },
    ],
};
