import { useTranslation } from '@/lib/translations';
import type { PieceCount } from './types';

type Props = {
    pieceCount: PieceCount;
    /** Ada komponen Tipe B pada daftar (terhitung atau tidak). */
    hasComponents: boolean;
};

/**
 * Panel "Hitungan per Biji" aset ini (FR-08, BR-74). Angka datang dari server
 * (`PieceCounter::forAsset`); klien tidak menghitung ulang. Satu-satunya
 * turunan: pada Benda Sendiri yang ikut dihitung, bagian komponen = `pieces`
 * dikurangi 1 (induknya), persis rumus BR-74, hanya untuk teks rincian.
 */
export function PieceCountPanel({ pieceCount, hasComponents }: Props) {
    const t = useTranslation();
    const { unit_type: unitType, counted_parent: counted, pieces } = pieceCount;

    const summary = !counted
        ? t('child_item_b.piece_count.parent_not_counted')
        : unitType === 'benda_sendiri'
          ? t('child_item_b.piece_count.benda_sendiri', {
                pieces,
                components: Math.max(0, pieces - 1),
            })
          : pieces === 0 && !hasComponents
            ? t('child_item_b.piece_count.wadah_set_empty')
            : t('child_item_b.piece_count.wadah_set', { pieces });

    return (
        <section
            aria-labelledby="piece-count-title"
            className="bg-surface grid gap-1 px-3 py-2.5"
        >
            <h3
                id="piece-count-title"
                className="text-foreground text-[13px] font-bold"
            >
                {t('child_item_b.piece_count.title')}
            </h3>
            <p data-testid="piece-count" className="text-foreground text-sm">
                {summary}
            </p>
        </section>
    );
}
