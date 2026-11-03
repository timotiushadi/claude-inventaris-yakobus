import { router } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';
import { fieldClass } from '@/components/assets/child-items/form-parts';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';
import type { PoCandidate } from './types';

/** Jeda sebelum pencarian dikirim (ms) dan panjang minimum kata kunci (sama dengan server). */
export const SEARCH_DEBOUNCE_MS = 300;
export const SEARCH_MIN_LENGTH = 2;

type Props = {
    /** Prop `asset_candidates` (optional di server): undefined sampai pencarian pertama kembali. */
    candidates: PoCandidate[] | undefined;
    /** Prop `asset_candidates_q`: kata kunci yang DIJAWAB `candidates` (dari server, hanya di-trim). */
    answeredFor: string | undefined;
    /** Id aset yang sudah ada di daftar: tombol Tambah diganti keterangan. */
    existingIds: ReadonlySet<string>;
    /** Alasan tambah dinonaktifkan (mis. batas 100 baris); null bila boleh. */
    disabledReason: string | null;
    onAdd: (candidate: PoCandidate) => void;
};

/**
 * Kotak cari aset form PO (Q1 pintu b). Pencarian = PARTIAL RELOAD ke halaman yang sama dengan `asset_q`, hanya
 * meminta prop `asset_candidates` (`replace`, tanpa menambah riwayat dan tanpa menyentuh isian form). Server
 * membatasi 20 hasil dan tenant aktif; klien tidak menyaring apa pun. Hasil terhalang tetap bisa ditambahkan dengan
 * petunjuk (S6): yang memutuskan adalah penulis saat simpan.
 */
export function AssetCandidateSearch({
    candidates,
    answeredFor,
    existingIds,
    disabledReason,
    onAdd,
}: Props) {
    const t = useTranslation();
    const id = useId();
    const [term, setTerm] = useState('');
    const trimmed = term.trim();
    const active = trimmed.length >= SEARCH_MIN_LENGTH;

    // Hasil hanya tampil bila dijawab untuk kata kunci SEKARANG; hasil lama atau jawaban tak berurutan tidak.
    const current =
        active && candidates !== undefined && answeredFor === trimmed;

    useEffect(() => {
        // Sudah dijawab untuk kata kunci ini: tidak perlu meminta lagi. Jawaban yang tidak cocok (mis. jawaban lama
        // datang belakangan) memicu permintaan ulang sampai jawaban terbaru yang tampil.
        if (!active || answeredFor === trimmed) {
            return;
        }

        const timer = setTimeout(() => {
            router.reload({
                only: ['asset_candidates', 'asset_candidates_q'],
                data: { asset_q: trimmed },
                replace: true,
            });
        }, SEARCH_DEBOUNCE_MS);

        return () => clearTimeout(timer);
    }, [active, trimmed, answeredFor]);

    return (
        <div className="grid gap-2">
            <Label htmlFor={`${id}-search`}>
                {t('purchase_order.candidates.label')}
            </Label>
            <input
                id={`${id}-search`}
                type="search"
                value={term}
                onChange={(event) => setTerm(event.target.value)}
                placeholder={t('purchase_order.candidates.placeholder')}
                aria-describedby={`${id}-hint`}
                autoComplete="off"
                className={fieldClass}
            />
            <p id={`${id}-hint`} className="text-foreground/70 text-xs">
                {disabledReason ?? t('purchase_order.candidates.hint')}
            </p>

            {current && candidates !== undefined && (
                <div
                    role="region"
                    aria-label={t('purchase_order.candidates.results_label')}
                    aria-live="polite"
                >
                    {candidates.length === 0 ? (
                        <p className="text-foreground text-[13px]">
                            {t('purchase_order.candidates.none')}
                        </p>
                    ) : (
                        <ul className="grid gap-2">
                            {candidates.map((candidate) => {
                                const inList = existingIds.has(
                                    candidate.asset_id,
                                );

                                return (
                                    <li
                                        key={candidate.asset_id}
                                        className="border-divider flex items-start justify-between gap-3 border p-2.5"
                                    >
                                        <div className="grid min-w-0 gap-0.5">
                                            <p className="font-mono text-xs break-all">
                                                {candidate.asset_number}
                                            </p>
                                            <p className="text-foreground text-sm font-bold">
                                                {candidate.name}
                                            </p>
                                            <p className="text-foreground/70 text-xs">
                                                {candidate.room}
                                            </p>
                                            {candidate.blocked_reason !==
                                                null && (
                                                <p className="text-foreground text-xs">
                                                    {candidate.blocked_reason}
                                                </p>
                                            )}
                                        </div>
                                        {inList ? (
                                            <span className="text-foreground/70 shrink-0 text-xs">
                                                {t(
                                                    'purchase_order.candidates.in_list',
                                                )}
                                            </span>
                                        ) : (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                className="min-h-11 shrink-0 aria-disabled:opacity-45"
                                                aria-disabled={
                                                    disabledReason !== null
                                                        ? true
                                                        : undefined
                                                }
                                                aria-describedby={
                                                    disabledReason !== null
                                                        ? `${id}-hint`
                                                        : undefined
                                                }
                                                aria-label={t(
                                                    'purchase_order.candidates.add_label',
                                                    {
                                                        number: candidate.asset_number,
                                                    },
                                                )}
                                                onClick={() => {
                                                    if (
                                                        disabledReason === null
                                                    ) {
                                                        onAdd(candidate);
                                                    }
                                                }}
                                            >
                                                {t(
                                                    'purchase_order.candidates.add',
                                                )}
                                            </Button>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}
