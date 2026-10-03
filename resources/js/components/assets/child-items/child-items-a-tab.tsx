import { useId, useState } from 'react';
import { AssetFormSection } from '@/components/assets/asset-form-section';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';
import { ChildItemDialog } from './child-item-dialog';
import { ChildItemList } from './child-item-list';
import { ChildItemSettleDialog } from './child-item-settle-dialog';
import { ChildItemSettlementHistory } from './child-item-settlement-history';
import type { ChildItemA, ChildItemAsset, ChildItemSettlement } from './types';

type Props = {
    asset: ChildItemAsset;
    /** Nama status aset, untuk teks alasan terkunci. */
    statusName: string;
    items: ChildItemA[];
    settlements: ChildItemSettlement[];
    /** `can.manage_child_items`: false = tidak ada tombol sama sekali. */
    canManage: boolean;
    /** `child_items_locked_reason`: terisi = aset dipegang proses, tombol nonaktif (S-01). */
    lockedReason: string | null;
};

/**
 * Isi tab "Item Anak Tipe A" di Detail Aset (SCR-C03, checkpoint 4.5a):
 * panel penegas, Daftar Kewajiban, lalu Riwayat Penuntasan. Keadaan layar:
 * kosong, terkunci (tombol tampil nonaktif beralasan), dan tanpa
 * kapabilitas (tanpa tombol; data tetap terbaca). Penulisan seluruhnya lewat
 * dialog yang memanggil server; tab ini tidak menghitung apa pun.
 */
export function ChildItemsATab({
    asset,
    statusName,
    items,
    settlements,
    canManage,
    lockedReason,
}: Props) {
    const t = useTranslation();
    const lockedId = useId();
    const locked = canManage && lockedReason !== null;
    const [adding, setAdding] = useState(false);
    // Item terakhir yang diubah tetap disimpan setelah dialog menutup, supaya
    // judul dan isi tidak berganti menjadi "Tambah" selama animasi tutup Radix.
    const [editing, setEditing] = useState<ChildItemA | null>(null);
    const [editOpen, setEditOpen] = useState(false);
    const [settling, setSettling] = useState<ChildItemA | null>(null);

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
            {t('child_item.actions.add')}
        </Button>
    ) : undefined;

    // Item yang dialognya terbuka dibaca ulang dari daftar terbaru bila masih ada.
    const current = (item: ChildItemA | null) =>
        item === null
            ? null
            : (items.find((candidate) => candidate.id === item.id) ?? item);
    const editingItem = current(editing);

    return (
        <div className="grid gap-6">
            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                {t('child_item.notice')}
            </p>

            {locked && (
                <p
                    id={lockedId}
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {t('child_item.locked', { status: statusName })}
                </p>
            )}

            <AssetFormSection
                id="child-item-list"
                title={t('child_item.sections.list')}
                action={addButton}
            >
                {items.length === 0 ? (
                    <div className="grid gap-1">
                        <p className="text-foreground text-sm">
                            {t('child_item.empty')}
                        </p>
                        {!canManage && (
                            <p className="text-foreground/70 text-xs">
                                {t('child_item.empty_readonly')}
                            </p>
                        )}
                    </div>
                ) : (
                    <ChildItemList
                        items={items}
                        canManage={canManage}
                        locked={locked}
                        lockedReasonId={lockedId}
                        onSettle={setSettling}
                        onEdit={(item) => {
                            setEditing(item);
                            setEditOpen(true);
                        }}
                    />
                )}
            </AssetFormSection>

            <AssetFormSection
                id="child-item-history"
                title={t('child_item.sections.history')}
            >
                <ChildItemSettlementHistory settlements={settlements} />
            </AssetFormSection>

            {canManage && !locked && (
                <>
                    <ChildItemDialog
                        open={adding}
                        onOpenChange={setAdding}
                        asset={asset}
                    />
                    <ChildItemDialog
                        open={editOpen}
                        onOpenChange={setEditOpen}
                        asset={asset}
                        item={editingItem ?? undefined}
                    />
                    {settling !== null && (
                        <ChildItemSettleDialog
                            open
                            onOpenChange={(open) => {
                                if (!open) {
                                    setSettling(null);
                                }
                            }}
                            asset={asset}
                            item={settling}
                        />
                    )}
                </>
            )}
        </div>
    );
}
