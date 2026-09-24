import { ChevronDown } from 'lucide-react';
import { TENANT_CODE_CLASS } from '@/lib/tenant-colors';

type Props = {
    code: string;
    name: string;
    onClick?: () => void;
};

/**
 * Indikator tenant aktif (K-03). Tanpa `onClick`: varian "Tidak dapat
 * diklik", dipakai SCR-A06/A07 (checkpoint 2.8) dan App Shell saat pengguna
 * hanya punya satu tenant (UI Blueprint komponen "Indikator Tenant Aktif" --
 * chevron tidak dirender pada keadaan itu). Dengan `onClick`: varian "Dapat
 * diklik" dipakai App Shell (checkpoint 2.9, §4.1/§4.2) untuk memicu Tenant
 * Switcher (SCR-A03) -- pemanggil yang memutuskan kapan mengirim `onClick`
 * berdasarkan jumlah tenant yang dipegang pengguna, komponen ini murni
 * tampilan + satu titik keputusan render tombol vs div.
 *
 * Kelas mengikuti `docs/design/FOUNDATION.md` §5 "Indikator tenant", bukan
 * markup mentah Figma. Lebar 200px Figma cuma titik awal -- nama tenant
 * sungguhan bisa lebih panjang dari itu, jadi lebar dibiarkan mengikuti isi
 * (`w-fit`, minimum tetap 200px) dan teks nama dikunci satu baris
 * (`whitespace-nowrap`) supaya tidak pernah pecah dua baris (koreksi
 * pemilik proyek 23 September 2026).
 */
export function TenantIndicator({ code, name, onClick }: Props) {
    const badge = TENANT_CODE_CLASS[code] ?? 'bg-tenant-sy';

    const content = (
        <>
            <span
                className={`text-background flex items-center px-2.5 font-mono text-[20px] font-bold ${badge}`}
            >
                {code}
            </span>
            <span className="text-table flex items-center gap-1.5 px-2.5 whitespace-nowrap">
                {name}
                {onClick && <ChevronDown className="size-3.5 shrink-0" />}
            </span>
        </>
    );

    if (!onClick) {
        return (
            <div className="border-divider inline-flex h-[34px] w-fit min-w-[200px] items-stretch border-[1.5px]">
                {content}
            </div>
        );
    }

    return (
        <button
            type="button"
            onClick={onClick}
            data-test="tenant-switcher-trigger"
            className="border-divider focus-visible:ring-accent inline-flex h-[34px] w-fit min-w-[200px] items-stretch border-[1.5px] hover:opacity-85 focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none"
        >
            {content}
        </button>
    );
}
