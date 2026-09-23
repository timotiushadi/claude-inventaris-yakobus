import { TENANT_CODE_CLASS } from '@/lib/tenant-colors';

type Props = {
    code: string;
    name: string;
};

/**
 * Indikator tenant aktif (K-03), varian "Tidak dapat diklik" -- dipakai
 * SCR-A06/A07 (checkpoint 2.8) saat halaman pesan muncul di dalam sesi
 * bertenant (UI Blueprint §0.2). Berbeda dari `TenantSwitcherTrigger`
 * (checkpoint 2.7): itu memicu panel pindah tenant, ini murni tampilan.
 *
 * Kelas mengikuti `docs/design/FOUNDATION.md` §5 "Indikator tenant", bukan
 * markup mentah Figma.
 */
export function TenantIndicator({ code, name }: Props) {
    return (
        <div className="border-divider inline-flex h-[34px] w-[200px] items-stretch border-[1.5px]">
            <span
                className={`text-background flex items-center px-2.5 font-mono text-[20px] font-bold ${TENANT_CODE_CLASS[code] ?? 'bg-tenant-sy'}`}
            >
                {code}
            </span>
            <span className="text-table flex flex-1 items-center justify-center px-2.5">
                {name}
            </span>
        </div>
    );
}
