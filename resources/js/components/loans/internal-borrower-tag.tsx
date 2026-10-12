import type { InternalTenantRef } from '@/components/loans/types';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    /** `internal_tenant` dari `BorrowerSummary`; null = Peminjam biasa, tidak dirender. */
    internalTenant: InternalTenantRef | null;
    className?: string;
};

/**
 * Penanda Peminjam Internal "Internal · {Kode}" (checkpoint 5.5b, G-163), satu-satunya
 * tempat bunyinya ditulis. SENGAJA teks sekunder biasa: tanpa garis tepi, tanpa isian
 * warna, dan tanpa warna tenant. Chip bergaris adalah bahasa Kanal 2 (kondisi
 * transaksi) dan warna tenant adalah milik indikator tenant aktif (K-03); keduanya
 * akan tertukar dengan penanda ini bila dipinjam bentuknya.
 */
export function InternalBorrowerTag({ internalTenant, className }: Props) {
    const t = useTranslation();

    if (internalTenant === null) {
        return null;
    }

    return (
        <span
            data-internal-borrower={internalTenant.code}
            className={cn('text-foreground/70 text-xs', className)}
        >
            {t('borrower_internal.tag', { code: internalTenant.code })}
        </span>
    );
}
