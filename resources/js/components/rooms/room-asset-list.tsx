import { Link } from '@inertiajs/react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { useId, useState } from 'react';
import { AssetTable } from '@/components/assets/asset-table';
import type { AssetRow } from '@/components/assets/asset-table';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

/** Halaman daftar aset aktif satu Ruangan, bentuk `RoomAssetsPayload` (checkpoint 5.7). */
export type RoomAssetsPage = {
    data: AssetRow[];
    total: number;
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    /** Terisi hanya di SCR-D02; di SCR-E03 selalu null (layar menautkan ke Daftar Aset). */
    prev_url: string | null;
    next_url: string | null;
};

/** Aset yang sudah keluar (`dihitung_aset_aktif = false`), dipisah dari daftar utama (G-183 Q1). */
export type RoomArchive = {
    count: number;
    data: AssetRow[];
    truncated: boolean;
};

type Props = {
    assets: RoomAssetsPage;
    archived: RoomArchive | null;
    /** Pemegang `asset.manage`: petunjuk keadaan kosong menyebut tombol Tambah Aset. */
    canAddAsset?: boolean;
    /** Tautan "Detail Ruangan" (dipakai SCR-D02). */
    detailHref?: string;
    /** Tautan "Lihat semua di Daftar Aset" (dipakai SCR-E03); hanya tampil bila total melebihi baris yang dimuat. */
    viewAllHref?: string;
};

/**
 * Daftar aset satu Ruangan untuk SCR-D02 dan tab Daftar Aset SCR-E03
 * (checkpoint 5.7, G-183). Daftar utama hanya aset yang masih dihitung;
 * aset yang sudah keluar ada di bagian arsip yang tertutup secara bawaan.
 * Tabel memakai `AssetTable` tanpa pilih-banyak, tanpa tombol urut (urutan
 * tetap nomor aset dari server), dan tanpa kolom Ruangan. Tidak ada tombol
 * ubah di sini: perubahan lewat transaksi resmi (BR-19).
 */
export function RoomAssetList({
    assets,
    archived,
    canAddAsset = false,
    detailHref,
    viewAllHref,
}: Props) {
    const t = useTranslation();
    const archiveId = useId();
    const [archiveOpen, setArchiveOpen] = useState(false);
    const hasPagination = assets.prev_url !== null || assets.next_url !== null;
    const showViewAll =
        viewAllHref !== undefined && assets.total > assets.data.length;

    return (
        <section className="grid gap-3" aria-labelledby={`${archiveId}-title`}>
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h2
                    id={`${archiveId}-title`}
                    className="text-foreground text-[15px] font-extrabold"
                >
                    {t('room_assets.title')}
                    <span className="text-foreground/70 font-normal">
                        {' · '}
                        {t('room_assets.count', { count: assets.total })}
                    </span>
                </h2>
                {detailHref !== undefined && (
                    <Link
                        href={detailHref}
                        className="text-foreground inline-flex min-h-11 items-center text-[13px] underline underline-offset-4 md:min-h-0"
                    >
                        {t('room_qr.detail_link')}
                    </Link>
                )}
            </div>

            {assets.total === 0 ? (
                <div className="bg-surface text-foreground grid gap-1 px-3 py-2.5 text-[13px]">
                    <p className="font-bold">{t('room_assets.empty')}</p>
                    <p>
                        {canAddAsset
                            ? t('room_assets.empty_add_hint')
                            : t('room_assets.empty_hint')}
                    </p>
                </div>
            ) : (
                <>
                    <AssetTable
                        rows={assets.data}
                        selectable={false}
                        sortable={false}
                        showRoom={false}
                    />

                    {showViewAll && (
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px]">
                            <p className="text-foreground">
                                {t('room_assets.showing_first', {
                                    shown: assets.data.length,
                                    total: assets.total,
                                })}
                            </p>
                            <Link
                                href={viewAllHref}
                                className="text-foreground inline-flex min-h-11 items-center underline underline-offset-4 md:min-h-0"
                            >
                                {t('room_assets.view_all')}
                            </Link>
                        </div>
                    )}

                    {hasPagination && (
                        <nav
                            aria-label={t('room_assets.pagination_label')}
                            className="flex flex-wrap items-center gap-2"
                        >
                            <PageLink
                                href={assets.prev_url}
                                label={t('room_assets.previous')}
                            />
                            <p className="text-foreground text-xs">
                                {t('room_assets.page_info', {
                                    from: assets.from ?? 0,
                                    to: assets.to ?? 0,
                                    total: assets.total,
                                })}
                            </p>
                            <PageLink
                                href={assets.next_url}
                                label={t('room_assets.next')}
                            />
                        </nav>
                    )}
                </>
            )}

            {archived !== null && archived.count > 0 && (
                <div className="border-divider grid gap-3 border-t pt-3">
                    <button
                        type="button"
                        aria-expanded={archiveOpen}
                        aria-controls={`${archiveId}-archive`}
                        onClick={() => setArchiveOpen((open) => !open)}
                        className="text-foreground hover:bg-ink/[0.07] flex min-h-11 items-center gap-2 text-left text-[13px] font-bold"
                    >
                        {archiveOpen ? (
                            <ChevronDown
                                aria-hidden="true"
                                className="size-4"
                            />
                        ) : (
                            <ChevronRight
                                aria-hidden="true"
                                className="size-4"
                            />
                        )}
                        {t('room_assets.archived_title')}
                        {' · '}
                        {archived.count}
                    </button>
                    <div id={`${archiveId}-archive`} hidden={!archiveOpen}>
                        {archiveOpen && (
                            <div className="grid gap-3">
                                <p className="text-foreground text-xs">
                                    {t('room_assets.archived_count', {
                                        count: archived.count,
                                    })}
                                </p>
                                {archived.truncated && (
                                    <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                                        {t('room_assets.archived_truncated', {
                                            shown: archived.data.length,
                                            count: archived.count,
                                        })}
                                    </p>
                                )}
                                <AssetTable
                                    rows={archived.data}
                                    selectable={false}
                                    sortable={false}
                                    showRoom={false}
                                />
                            </div>
                        )}
                    </div>
                </div>
            )}
        </section>
    );
}

/** Tautan halaman sebelumnya/berikutnya; di ujung daftar menjadi tombol nonaktif (`aria-disabled`). */
function PageLink({ href, label }: { href: string | null; label: string }) {
    if (href === null) {
        return (
            <Button
                type="button"
                variant="outline"
                aria-disabled="true"
                className="min-h-11 aria-disabled:opacity-45 md:min-h-9"
            >
                {label}
            </Button>
        );
    }

    return (
        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
            <Link href={href} preserveScroll>
                {label}
            </Link>
        </Button>
    );
}
