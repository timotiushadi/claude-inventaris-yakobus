import { useId, useState } from 'react';
import { AssetFormSection } from '@/components/assets/asset-form-section';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';
import { ComponentDialog } from './component-dialog';
import { ComponentList } from './component-list';
import { ComponentStatusDialog } from './component-status-dialog';
import { ComponentStatusHistory } from './component-status-history';
import { PieceCountPanel } from './piece-count-panel';
import type {
    ChildItemAsset,
    ChildItemB,
    ChildItemBOptions,
    ComponentStatusHistoryEntry,
    PieceCount,
} from './types';

type Props = {
    asset: ChildItemAsset;
    /** Nama status aset, untuk teks alasan terkunci. */
    statusName: string;
    items: ChildItemB[];
    history: ComponentStatusHistoryEntry[];
    pieceCount: PieceCount;
    /** `child_item_b_options`: null bila tidak berwenang atau aset terkunci. */
    options: ChildItemBOptions | null;
    /** `can.manage_child_items`: false = tidak ada tombol sama sekali. */
    canManage: boolean;
    /** `child_items_locked_reason`: terisi = aset dipegang proses, tombol nonaktif (S-01). */
    lockedReason: string | null;
};

/**
 * Isi tab "Item Anak Tipe B" di Detail Aset (SCR-C03, checkpoint 4.5b):
 * panel penegas (BR-32, BR-66, BR-67), hitungan per biji, Daftar Komponen,
 * lalu Riwayat Status Komponen. Keadaan layar: kosong (berwenang / hanya
 * baca), terkunci (tombol tampil nonaktif beralasan), tanpa kapabilitas
 * (tanpa tombol; data tetap terbaca). Penulisan seluruhnya lewat dialog yang
 * memanggil server; tab ini tidak menghitung apa pun.
 */
export function ChildItemsBTab({
    asset,
    statusName,
    items,
    history,
    pieceCount,
    options,
    canManage,
    lockedReason,
}: Props) {
    const t = useTranslation();
    const lockedId = useId();
    const locked = canManage && lockedReason !== null;
    const [adding, setAdding] = useState(false);
    // Komponen terakhir yang diubah tetap disimpan setelah dialog menutup, supaya
    // judul dan isi tidak berganti menjadi "Tambah" selama animasi tutup Radix.
    const [editing, setEditing] = useState<ChildItemB | null>(null);
    const [editOpen, setEditOpen] = useState(false);
    const [changing, setChanging] = useState<ChildItemB | null>(null);

    const addButton = canManage ? (
        <Button
            type="button"
            size="sm"
            aria-disabled={locked}
            aria-describedby={locked ? lockedId : undefined}
            onClick={() => {
                if (!locked) {
                    setAdding(true);
                }
            }}
            className="aria-disabled:hover:bg-primary min-h-11 aria-disabled:opacity-45"
        >
            {t('child_item_b.actions.add')}
        </Button>
    ) : undefined;

    // Komponen yang dialognya terbuka dibaca ulang dari daftar terbaru bila masih ada.
    const current = (item: ChildItemB | null) =>
        item === null
            ? null
            : (items.find((candidate) => candidate.id === item.id) ?? item);
    const editingItem = current(editing);
    const changingItem = current(changing);

    return (
        <div className="grid gap-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-foreground text-[15px] font-bold">
                    {t('child_item_b.title', { code: asset.asset_number })}
                </h2>
                {addButton}
            </div>

            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                {t('child_item_b.notice')}
            </p>

            {locked && (
                <p
                    id={lockedId}
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {t('child_item_b.locked', { status: statusName })}
                </p>
            )}

            <PieceCountPanel
                pieceCount={pieceCount}
                hasComponents={items.length > 0}
            />

            <AssetFormSection
                id="component-list"
                title={t('child_item_b.sections.list')}
            >
                {items.length === 0 ? (
                    <div className="grid gap-1">
                        <p className="text-foreground text-sm">
                            {t('child_item_b.empty')}
                        </p>
                        {!canManage && (
                            <p className="text-foreground/70 text-xs">
                                {t('child_item_b.empty_readonly')}
                            </p>
                        )}
                    </div>
                ) : (
                    <ComponentList
                        items={items}
                        canManage={canManage}
                        locked={locked}
                        lockedReasonId={lockedId}
                        onChangeStatus={setChanging}
                        onEdit={(item) => {
                            setEditing(item);
                            setEditOpen(true);
                        }}
                    />
                )}
            </AssetFormSection>

            <AssetFormSection
                id="component-history"
                title={t('child_item_b.sections.history')}
            >
                <ComponentStatusHistory history={history} />
            </AssetFormSection>

            {canManage && !locked && options !== null && (
                <>
                    <ComponentDialog
                        open={adding}
                        onOpenChange={setAdding}
                        asset={asset}
                        options={options}
                    />
                    <ComponentDialog
                        open={editOpen}
                        onOpenChange={setEditOpen}
                        asset={asset}
                        options={options}
                        item={editingItem ?? undefined}
                    />
                    {changingItem !== null && (
                        <ComponentStatusDialog
                            open
                            onOpenChange={(open) => {
                                if (!open) {
                                    setChanging(null);
                                }
                            }}
                            asset={asset}
                            item={changingItem}
                            statuses={options.statuses}
                        />
                    )}
                </>
            )}
        </div>
    );
}
