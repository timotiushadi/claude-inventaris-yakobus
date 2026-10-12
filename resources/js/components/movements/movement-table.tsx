import { Link } from '@inertiajs/react';
import { useId, useState } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import { InternalBorrowerTag } from '@/components/loans/internal-borrower-tag';
import { LoanDue } from '@/components/loans/loan-due';
import type { LoanBorrower, LoanStateValue } from '@/components/loans/types';
import { MovementCorrectionDialog } from '@/components/movements/movement-correction-dialog';
import type { CorrectionOptions } from '@/components/movements/movement-correction-dialog';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatCalendarDate, formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/**
 * Baris Riwayat Pemindahan (SCR-F01) adalah gabungan terdiskriminasi menurut
 * `type` (checkpoint 5.4b): `transfer` (pemindahan) dan `loan` (peminjaman,
 * satu baris per peminjaman, tanpa Ruangan dan tanpa Koreksi). Hibah antar
 * tenant (5.5) menambah jenisnya sendiri. Semuanya berbagi kolom dasar.
 */
type BaseRow = {
    id: string;
    kind: string;
    occurred_at: string;
    asset: { id: string; asset_number: string; name: string };
    actor: string;
};

/**
 * Baris pemindahan. `during_audit_period` ikut dikirim tetapi baru dirender di
 * Fase 7. Koreksi (5.2): `cancels` menandai baris pembatalan, `cancelled_at`
 * menandai baris asal yang sudah dibatalkan, dan `correction` terisi hanya bagi
 * pemegang `asset.move` pada baris biasa yang belum dibatalkan (S-01):
 * `blocked_reason` terisi = tombol tampil nonaktif beralasan.
 */
export type TransferRow = BaseRow & {
    type: 'transfer';
    from_room: string;
    to_room: string;
    reason: string;
    during_audit_period: boolean;
    is_cancellation: boolean;
    cancels: { id: string; occurred_at: string } | null;
    cancelled_at: string | null;
    correction: { blocked_reason: string | null } | null;
};

/** Baris peminjaman: hanya nama dan instansi Peminjam; keadaan dari server. */
export type LoanRow = BaseRow & {
    type: 'loan';
    borrower: LoanBorrower;
    loan_date: string;
    planned_return_date: string;
    actual_return_date: string | null;
    state: LoanStateValue;
};

export type MovementRow = TransferRow | LoanRow;

type Props = {
    rows: MovementRow[];
    /** `can.view_asset`: nomor aset menjadi tautan ke Detail Aset. */
    canViewAsset: boolean;
    /** `correction_options`; null tanpa wewenang `asset.move` (tombol Koreksi tidak dirender). */
    correctionOptions?: CorrectionOptions | null;
};

function AssetCell({
    row,
    canViewAsset,
}: {
    row: MovementRow;
    canViewAsset: boolean;
}) {
    const content = (
        <>
            <span className="block font-mono text-xs">
                {row.asset.asset_number}
            </span>
            <span className="block text-sm">{row.asset.name}</span>
        </>
    );

    return canViewAsset ? (
        <Link
            href={AssetController.show(row.asset.id)}
            className="inline-block min-h-11 underline-offset-2 hover:underline md:min-h-0"
        >
            {content}
        </Link>
    ) : (
        <span>{content}</span>
    );
}

/**
 * Penanda koreksi dalam teks (bukan hanya warna): baris pembatalan diberi label
 * "Pembatalan" dan menyebut baris yang dibatalkan; baris asal yang sudah
 * dibatalkan diberi label "Dibatalkan" beserta waktunya.
 */
function CorrectionMarker({ row }: { row: TransferRow }) {
    const t = useTranslation();

    if (row.cancels) {
        return (
            <span className="mt-1 grid gap-0.5 font-normal">
                <span className="border-foreground w-fit border px-1.5 text-xs font-bold">
                    {t('movement_history.cancellation_badge')}
                </span>
                <span className="text-foreground text-xs">
                    {t('movement_history.cancels', {
                        date: formatDateTimeWib(row.cancels.occurred_at),
                    })}
                </span>
            </span>
        );
    }

    if (row.cancelled_at) {
        return (
            <span className="mt-1 grid gap-0.5 font-normal">
                <span className="border-foreground w-fit border px-1.5 text-xs font-bold">
                    {t('movement_history.cancelled_badge')}
                </span>
                <span className="text-foreground text-xs">
                    {t('movement_history.cancelled_at', {
                        date: formatDateTimeWib(row.cancelled_at),
                    })}
                </span>
            </span>
        );
    }

    return null;
}

function Route({ row }: { row: TransferRow }) {
    const t = useTranslation();

    return (
        <>
            <span
                className={cn(
                    row.cancelled_at && 'text-muted-foreground line-through',
                )}
            >
                {t('movement_history.transition', {
                    from: row.from_room,
                    to: row.to_room,
                })}
            </span>
            <CorrectionMarker row={row} />
        </>
    );
}

/** Ringkasan Peminjam satu baris peminjaman (mengisi kolom Asal → Tujuan di desktop). */
function LoanBorrowerText({ row }: { row: LoanRow }) {
    const t = useTranslation();

    return (
        <>
            {t('movement_history.loan.borrower', {
                name: row.borrower.name,
                institution: row.borrower.institution,
            })}
            <InternalBorrowerTag
                internalTenant={row.borrower.internal_tenant}
                className="mt-0.5 block font-normal"
            />
        </>
    );
}

/**
 * Tanggal pinjam, rencana kembali, dan tanggal kembali (kalender murni, tanpa
 * pergeseran zona waktu), disusul keadaan sebagai teks (bukan hanya warna).
 */
function LoanDetails({ row }: { row: LoanRow }) {
    const t = useTranslation();

    return (
        <span className="grid gap-1">
            <span>
                {t('movement_history.loan.loan_date', {
                    date: formatCalendarDate(row.loan_date),
                })}
                {' · '}
                {t('movement_history.loan.planned', {
                    date: formatCalendarDate(row.planned_return_date),
                })}
                {' · '}
                {row.actual_return_date
                    ? t('movement_history.loan.returned_on', {
                          date: formatCalendarDate(row.actual_return_date),
                      })
                    : t('movement_history.loan.not_returned')}
            </span>
            <LoanDue
                state={row.state}
                daysOverdue={null}
                daysRemaining={null}
            />
        </span>
    );
}

/**
 * Tombol Koreksi satu baris (SCR-F09). Tanpa `correction` tidak ada di DOM.
 * Terhalang aturan bisnis = tampil nonaktif dengan alasan terlihat; memakai
 * `aria-disabled`, bukan `disabled`, supaya tetap dapat difokus dan alasannya
 * terbaca lewat `aria-describedby`. Alasan hanya petunjuk; penolakan sebenarnya
 * tetap dari server saat simpan.
 */
function CorrectionButton({
    row,
    onOpen,
}: {
    row: TransferRow;
    onOpen: (row: TransferRow) => void;
}) {
    const t = useTranslation();
    const blockedId = useId();

    if (!row.correction) {
        return null;
    }

    const blocked = row.correction.blocked_reason !== null;

    return (
        <div className="grid max-w-56 justify-items-start gap-1">
            <Button
                type="button"
                variant="outline"
                aria-disabled={blocked}
                aria-describedby={blocked ? blockedId : undefined}
                aria-label={t('movement_correction.trigger_label', {
                    number: row.asset.asset_number,
                    date: formatDateTimeWib(row.occurred_at),
                })}
                onClick={() => {
                    if (!blocked) {
                        onOpen(row);
                    }
                }}
                className="min-h-11 aria-disabled:opacity-45"
            >
                {t('movement_correction.trigger')}
            </Button>
            {blocked && (
                <p id={blockedId} className="text-foreground text-xs">
                    {row.correction.blocked_reason}
                </p>
            )}
        </div>
    );
}

/**
 * Tabel Riwayat Pemindahan (SCR-F01), hanya-tambah (BR-20, S-04). Di desktop
 * berupa tabel; di ponsel menjadi kartu vertikal, tidak pernah tabel yang
 * digulir menyamping (FOUNDATION §7). Tanpa tombol ubah, hapus, atau menu
 * tiga titik; satu-satunya tombol adalah Koreksi (5.2), hanya pada baris
 * pemindahan yang membawa `correction`. Baris peminjaman (5.4b) tidak punya
 * Ruangan dan tidak pernah punya tombol Koreksi. Tanggal diformat WIB.
 */
export function MovementTable({
    rows,
    canViewAsset,
    correctionOptions = null,
}: Props) {
    const t = useTranslation();
    // Baris yang dikoreksi dibekukan saat tombol ditekan (ringkasan dialog tidak ikut berubah).
    const [target, setTarget] = useState<TransferRow | null>(null);
    const showActions =
        correctionOptions !== null &&
        rows.some((row) => row.type === 'transfer' && row.correction);

    return (
        <>
            {target && correctionOptions && (
                <MovementCorrectionDialog
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setTarget(null);
                        }
                    }}
                    row={target}
                    options={correctionOptions}
                />
            )}

            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">
                        {t('movement_history.caption')}
                    </caption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('movement_history.columns.date')}
                            </TableHead>
                            <TableHead>
                                {t('movement_history.columns.asset')}
                            </TableHead>
                            <TableHead>
                                {t('movement_history.columns.route')}
                            </TableHead>
                            <TableHead>
                                {t('movement_history.columns.reason')}
                            </TableHead>
                            <TableHead>
                                {t('movement_history.columns.actor')}
                            </TableHead>
                            <TableHead>
                                {t('movement_history.columns.kind')}
                            </TableHead>
                            {showActions && (
                                <TableHead>
                                    {t('movement_history.columns.actions')}
                                </TableHead>
                            )}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={`${row.type}-${row.id}`}>
                                <TableCell className="whitespace-nowrap">
                                    <time dateTime={row.occurred_at}>
                                        {formatDateTimeWib(row.occurred_at)}
                                    </time>
                                </TableCell>
                                <TableCell>
                                    <AssetCell
                                        row={row}
                                        canViewAsset={canViewAsset}
                                    />
                                </TableCell>
                                <TableCell>
                                    {row.type === 'loan' ? (
                                        <LoanBorrowerText row={row} />
                                    ) : (
                                        <Route row={row} />
                                    )}
                                </TableCell>
                                <TableCell>
                                    {row.type === 'loan' ? (
                                        <LoanDetails row={row} />
                                    ) : (
                                        row.reason
                                    )}
                                </TableCell>
                                <TableCell>{row.actor}</TableCell>
                                <TableCell>
                                    {t(`movement_history.kind.${row.kind}`)}
                                </TableCell>
                                {showActions && (
                                    <TableCell>
                                        {row.type === 'transfer' && (
                                            <CorrectionButton
                                                row={row}
                                                onOpen={setTarget}
                                            />
                                        )}
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul className="grid gap-3 md:hidden">
                {rows.map((row) => (
                    <li
                        key={`${row.type}-${row.id}`}
                        className="border-divider grid gap-1.5 border p-3"
                    >
                        <AssetCell row={row} canViewAsset={canViewAsset} />
                        <p className="text-foreground text-[13px] font-bold">
                            {row.type === 'loan' ? (
                                <LoanBorrowerText row={row} />
                            ) : (
                                <Route row={row} />
                            )}
                        </p>
                        {row.type === 'loan' && (
                            <div className="text-foreground text-[13px]">
                                <LoanDetails row={row} />
                            </div>
                        )}
                        <p className="text-foreground text-[13px]">
                            {row.type === 'transfer' && (
                                <>
                                    {row.reason}
                                    {' · '}
                                </>
                            )}
                            {t('movement_history.by', { name: row.actor })}
                            {' · '}
                            {t(`movement_history.kind.${row.kind}`)}
                        </p>
                        <p className="text-foreground/70 text-xs">
                            <time dateTime={row.occurred_at}>
                                {formatDateTimeWib(row.occurred_at)}
                            </time>
                        </p>
                        {showActions && row.type === 'transfer' && (
                            <CorrectionButton row={row} onOpen={setTarget} />
                        )}
                    </li>
                ))}
            </ul>
        </>
    );
}
