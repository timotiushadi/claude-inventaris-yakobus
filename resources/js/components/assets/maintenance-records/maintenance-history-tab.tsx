import { Link } from '@inertiajs/react';
import { useId, useState } from 'react';
import { AssetFormSection } from '@/components/assets/asset-form-section';
import { ZoomablePhoto } from '@/components/photos/photo-zoom-dialog';
import type { ZoomPhoto } from '@/components/photos/photo-zoom-dialog';
import { Button } from '@/components/ui/button';
import {
    formatCalendarDate,
    formatDateTimeWib,
    formatRupiahExact,
} from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { MaintenanceRecordDialog } from './maintenance-record-dialog';
import { MAINTENANCE_RECORD_LIMIT } from './types';
import type {
    MaintenanceHistoryEntry,
    MaintenanceRecord,
    MaintenanceRecordAsset,
    MaintenanceRecordSchedule,
    MaintenanceVendorRecord,
    WorkTypeOption,
} from './types';

/** Entri vendor dikenali dari penanda sumber dari server; selain itu catatan internal. */
function isVendor(
    entry: MaintenanceHistoryEntry,
): entry is MaintenanceVendorRecord {
    return entry.source === 'vendor';
}

type Props = {
    asset: MaintenanceRecordAsset;
    /** `maintenance_history` (gabungan internal + vendor, 6.11d) atau `maintenance_records`: urutan dari server apa adanya (terbaru di atas). */
    records: MaintenanceHistoryEntry[];
    /** `can.record_maintenance`. */
    canRecord: boolean;
    /** `maintenance_record_locked_reason`: terisi = aset dipegang proses, tombol Catat nonaktif beralasan. */
    lockedReason: string | null;
    /** `maintenance_record_options`: null bila tidak berwenang mencatat. */
    options: WorkTypeOption[] | null;
    /** `maintenance_record_schedule`: jadwal AKTIF aset ini atau null. */
    schedule: MaintenanceRecordSchedule | null;
};

/**
 * Isi tab "Riwayat Pemeliharaan" di Detail Aset (SCR-C03 / SCR-G02, checkpoint
 * 6.3b). Hanya MEMBACA payload 6.3a: tab tidak mengurutkan, tidak menghitung
 * tenggat, dan tidak menebak izin. Catatan hanya-tambah (BR-20, S-04), jadi
 * tidak ada tombol ubah, hapus, atau menu per baris; satu-satunya tombol di
 * baris adalah pemicu zoom foto. Satu tata letak untuk semua lebar.
 *
 * Tombol "Catat Pemeliharaan" hanya dirender bagi yang berwenang (S-01); pada
 * aset yang dipegang proses ia nonaktif beralasan (ST-P4) dan dialognya tidak
 * dirender, sedangkan riwayat tetap tampil.
 */
export function MaintenanceHistoryTab({
    asset,
    records,
    canRecord,
    lockedReason,
    options,
    schedule,
}: Props) {
    const t = useTranslation();
    const lockedId = useId();
    const noTypesId = useId();
    const [open, setOpen] = useState(false);

    const locked = canRecord && lockedReason !== null;
    const noWorkTypes = canRecord && !locked && (options?.length ?? 0) === 0;
    const disabled = locked || noWorkTypes;
    const canOpen = canRecord && !disabled;
    // Teks kosong tidak boleh menyuruh memakai tombol yang tidak dapat dibuka.
    const emptyKey = canOpen
        ? 'maintenance_record.empty'
        : noWorkTypes
          ? 'maintenance_record.empty_no_work_types'
          : 'maintenance_record.empty_readonly';

    const actions = canRecord ? (
        <Button
            type="button"
            size="sm"
            aria-disabled={disabled}
            aria-describedby={
                locked ? lockedId : noWorkTypes ? noTypesId : undefined
            }
            onClick={() => {
                if (canOpen) {
                    setOpen(true);
                }
            }}
            className="aria-disabled:hover:bg-primary min-h-11 aria-disabled:opacity-45"
        >
            {t('maintenance_record.actions.record')}
        </Button>
    ) : undefined;

    return (
        <div className="grid gap-6">
            {locked && (
                <p
                    id={lockedId}
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {lockedReason}
                </p>
            )}
            {noWorkTypes && (
                <p
                    id={noTypesId}
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {t('maintenance_record.no_work_types')}
                </p>
            )}

            <AssetFormSection
                id="maintenance-records"
                title={t('maintenance_record.title')}
                action={actions}
            >
                {records.length === 0 ? (
                    <p className="text-foreground text-sm">{t(emptyKey)}</p>
                ) : (
                    <ul className="grid gap-0">
                        {records.map((record, index) =>
                            isVendor(record) ? (
                                <VendorRow
                                    key={`vendor-${index}`}
                                    record={record}
                                />
                            ) : (
                                <RecordRow
                                    key={record.id}
                                    record={record}
                                    assetNumber={asset.asset_number}
                                />
                            ),
                        )}
                    </ul>
                )}

                {records.filter((record) => !isVendor(record)).length ===
                    MAINTENANCE_RECORD_LIMIT && (
                    <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                        {t('maintenance_record.limit_note', {
                            count: MAINTENANCE_RECORD_LIMIT,
                        })}
                    </p>
                )}
            </AssetFormSection>

            {canOpen && (
                <MaintenanceRecordDialog
                    open={open}
                    onOpenChange={setOpen}
                    asset={asset}
                    options={options ?? []}
                    schedule={schedule}
                />
            )}
        </div>
    );
}

function RecordRow({
    record,
    assetNumber,
}: {
    record: MaintenanceRecord;
    assetNumber: string;
}) {
    const t = useTranslation();
    const date = formatCalendarDate(record.maintenance_date);
    // URL foto dipakai apa adanya dari server (tautan ke controller, bukan jalur berkas).
    const photos: (ZoomPhoto & { kind: 'before' | 'after' })[] = [
        ...(record.photo_before_url
            ? [{ url: record.photo_before_url, kind: 'before' as const }]
            : []),
        ...(record.photo_after_url
            ? [{ url: record.photo_after_url, kind: 'after' as const }]
            : []),
    ];
    const time = formatDateTimeWib(record.created_at);

    return (
        <li
            data-record-id={record.id}
            className="border-divider grid gap-2 border-b py-3 last:border-b-0"
        >
            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-0.5">
                <p className="text-foreground text-sm font-bold">{date}</p>
                <p className="text-foreground text-sm">
                    {record.work_type_name}
                </p>
            </div>

            {record.cost !== null && (
                <p className="text-foreground text-sm">
                    <span className="text-foreground/70 mr-1 text-xs">
                        {t('maintenance_record.row.cost')}
                    </span>
                    {formatRupiahExact(record.cost)}
                </p>
            )}

            {record.condition_note !== null && record.condition_note !== '' && (
                <p className="text-foreground text-sm break-words whitespace-pre-line">
                    {record.condition_note}
                </p>
            )}

            {photos.length > 0 && (
                <ul className="flex flex-wrap gap-3">
                    {photos.map((photo, index) => (
                        <li key={photo.kind} className="grid gap-1">
                            <ZoomablePhoto
                                photos={photos.map(({ url }) => ({ url }))}
                                index={index}
                                title={assetNumber}
                                kind="asset"
                                label={t(
                                    `maintenance_record.row.open_photo_${photo.kind}`,
                                    { date },
                                )}
                                imgClassName="size-16 object-cover"
                            />
                            <p className="text-foreground/70 text-xs">
                                {t(
                                    `maintenance_record.row.photo_${photo.kind}`,
                                )}
                            </p>
                        </li>
                    ))}
                </ul>
            )}

            <p className="text-foreground/70 text-xs">
                {record.created_by_name !== null
                    ? t('maintenance_record.row.recorded_by', {
                          time,
                          name: record.created_by_name,
                      })
                    : t('maintenance_record.row.recorded_at', { time })}
            </p>
        </li>
    );
}

/**
 * Baris pekerjaan vendor yang selesai (6.11d, Q-G5 = A): hanya dibaca, TANPA tombol (hanya tautan PO bagi pemegang
 * `maintenance.view`). Biaya dari server (total harga baris PO); PO dibatalkan tampil tanpa biaya berlabel (Q-H4b). Catatan URGENT
 * tidak dikirim, hanya penanda "tidak dapat diperbaiki". Semua teks bebas dirender sebagai teks React.
 */
function VendorRow({ record }: { record: MaintenanceVendorRecord }) {
    const t = useTranslation();
    const label =
        record.po_number === null
            ? t('maintenance_record.vendor.label_plain')
            : t('maintenance_record.vendor.label', { po: record.po_number });

    return (
        <li
            data-vendor-record
            className="border-divider grid gap-2 border-b py-3 last:border-b-0"
        >
            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-0.5">
                <p className="text-foreground text-sm font-bold">
                    {formatCalendarDate(record.finished_on)}
                </p>
                {record.po_url === null ? (
                    <p className="text-foreground text-sm">{label}</p>
                ) : (
                    <Link
                        href={record.po_url}
                        className="text-foreground text-sm underline underline-offset-2"
                    >
                        {label}
                    </Link>
                )}
            </div>

            {record.po_cancelled ? (
                <p className="text-foreground text-sm">
                    {t('maintenance_record.vendor.cancelled')}
                </p>
            ) : (
                record.cost !== null && (
                    <p className="text-foreground text-sm">
                        <span className="text-foreground/70 mr-1 text-xs">
                            {t('maintenance_record.row.cost')}
                        </span>
                        {formatRupiahExact(record.cost)}
                    </p>
                )
            )}

            {record.is_unrepairable && (
                <p className="text-foreground text-sm font-bold">
                    {t('maintenance_record.vendor.unrepairable')}
                </p>
            )}

            {record.work_note !== null && record.work_note !== '' && (
                <p className="text-foreground text-sm break-words whitespace-pre-line">
                    {t('maintenance_record.vendor.work_note', {
                        note: record.work_note,
                    })}
                </p>
            )}

            <p className="text-foreground/70 text-xs">
                {t('maintenance_record.vendor.finished_at', {
                    time: formatDateTimeWib(record.finished_at),
                })}
            </p>
        </li>
    );
}
