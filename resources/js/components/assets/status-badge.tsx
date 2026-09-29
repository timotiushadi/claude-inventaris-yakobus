import { CircleDot, LogOut, Lock } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

export type AssetStatus = {
    name: string;
    dihitung_aset_aktif: boolean;
    wajib_diaudit: boolean;
    mengunci_transaksi: boolean;
};

export type StatusGroup = 'aktif' | 'terkunci' | 'keluar';

/**
 * Kelompok badge Kanal 1 (FOUNDATION.md §4), dihitung dari tiga penanda
 * perilaku, bukan dari nama status (BR-165, DD-46): status tambahan buatan
 * Admin ikut berperilaku benar tanpa perubahan kode.
 *
 * - tidak dihitung aset aktif -> keluar (keluar dari pembukuan);
 * - dihitung aktif dan mengunci transaksi -> terkunci;
 * - selebihnya -> aktif.
 *
 * Pembeda "aktif -- perlu perhatian" (Rusak Ringan/Berat) di tabel fondasi
 * tidak dapat diturunkan dari ketiga penanda: Baik, Rusak Ringan, dan Rusak
 * Berat berpenanda sama. Karena itu tidak ada kelompok keempat di sini.
 */
export function statusGroup(status: AssetStatus): StatusGroup {
    if (!status.dihitung_aset_aktif) {
        return 'keluar';
    }

    return status.mengunci_transaksi ? 'terkunci' : 'aktif';
}

const groupStyle: Record<StatusGroup, string> = {
    aktif: 'bg-neutral-800 text-white',
    terkunci: 'bg-accent-700 text-white',
    keluar: 'bg-neutral-300 text-neutral-900',
};

const groupIcon = {
    aktif: CircleDot,
    terkunci: Lock,
    keluar: LogOut,
} as const;

/**
 * Badge status Kanal 1: padat (berisi warna), persegi -- tanpa `rounded-full`
 * -- dan selalu satu per aset. Ikon dan teks tersembunyi menyampaikan
 * kelompoknya supaya makna tidak bergantung pada warna saja. Sengaja tidak
 * berbagi kode dengan ConditionChip (Kanal 2) dan DraftBanner (Kanal 3).
 */
export function StatusBadge({
    status,
    className,
}: {
    status: AssetStatus;
    className?: string;
}) {
    const t = useTranslation();
    const group = statusGroup(status);
    const Icon = groupIcon[group];

    return (
        <Badge
            data-group={group}
            className={cn(
                'rounded-none border-transparent px-2 py-1 text-[13px] font-bold',
                groupStyle[group],
                className,
            )}
        >
            <Icon aria-hidden="true" />
            {status.name}
            <span className="sr-only">
                {' '}
                ({t(`status_badge.group.${group}`)})
            </span>
        </Badge>
    );
}
