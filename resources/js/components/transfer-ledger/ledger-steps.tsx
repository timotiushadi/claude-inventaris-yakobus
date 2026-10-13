import { Hourglass } from 'lucide-react';
import type { LedgerRow } from '@/components/transfer-ledger/types';
import { formatCalendarDate, formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/**
 * Chip Tertahan bersama (F11 dan F13): kelas varian chip kondisi dengan ikon wajib, satu-satunya tempat
 * kelasnya ditulis. Teks diberikan pemanggil.
 */
export function HeldChip({ label }: { label: string }) {
    return (
        <span
            data-held="true"
            className="border-accent-700 text-accent-700 dark:border-accent-500 dark:text-accent-500 inline-flex items-center gap-1.5 border-[1.5px] px-2 py-0.5 text-xs font-medium"
        >
            <Hourglass className="size-3" aria-hidden="true" />
            {label}
        </span>
    );
}

/**
 * Penanda Tertahan (G-157, G-169 butir 6 dan 7). Bentuk lain dari chip kondisi
 * (FOUNDATION §5 "Chip kondisi -- varian": `border-accent-700 text-accent-700`, ikon wajib),
 * BUKAN amber (itu milik pita peringatan) dan bukan destructive. Langkah yang belum
 * selesai dibaca dari `held_step` server, tidak pernah ditebak dari status.
 */
export function HeldMarker({
    row,
    className,
}: {
    row: LedgerRow;
    className?: string;
}) {
    const t = useTranslation();

    if (!row.held || row.held_step === null) {
        return null;
    }

    return (
        <span className={cn('grid justify-items-start gap-0.5', className)}>
            <HeldChip
                label={t(
                    row.held_step === 'dikembalikan' ||
                        row.held_step === 'berjalan' ||
                        row.held_step === 'terbit_di_tujuan'
                        ? `transfer_ledger.held.${row.held_step}`
                        : 'transfer_ledger.held.generic',
                )}
            />
            <span className="text-foreground/70 text-xs">
                {t(
                    row.type === 'hibah'
                        ? 'transfer_ledger.grant.held_hint'
                        : 'transfer_ledger.held_hint',
                )}
            </span>
        </span>
    );
}

/**
 * Daftar langkah satu catatan Buku, hanya-tambah (S-04). Sisi asal: tanggal dan jam WIB
 * lewat `formatDateTimeWib` ditambah "oleh {nama}". Sisi tujuan: TANGGAL SAJA lewat
 * `formatCalendarDate`, tanpa jam dan tanpa pelaku (G-168 butir 2).
 */
export function LedgerSteps({ row }: { row: LedgerRow }) {
    const t = useTranslation();

    return (
        <ol className="grid gap-0.5 text-[13px]">
            {row.direction === 'out'
                ? row.steps.map((step) => (
                      <li key={step.step}>
                          <span className="font-bold">
                              {t(`transfer_ledger.status.${step.step}`)}
                          </span>
                          {' · '}
                          <time dateTime={step.occurred_at}>
                              {formatDateTimeWib(step.occurred_at)}
                          </time>
                          {step.actor !== null && (
                              <>
                                  {' · '}
                                  {t('transfer_ledger.step_by', {
                                      name: step.actor,
                                  })}
                              </>
                          )}
                      </li>
                  ))
                : row.steps.map((step) => (
                      <li key={step.step}>
                          <span className="font-bold">
                              {t(`transfer_ledger.status.${step.step}`)}
                          </span>
                          {' · '}
                          <time dateTime={step.occurred_at}>
                              {formatCalendarDate(step.occurred_at)}
                          </time>
                      </li>
                  ))}
        </ol>
    );
}
