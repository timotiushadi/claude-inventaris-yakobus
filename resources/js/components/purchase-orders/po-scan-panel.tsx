import { ScanLine } from 'lucide-react';
import { useCallback, useEffect, useId, useRef, useState } from 'react';
import PurchaseOrderScanController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScanController';
import { QrCamera } from '@/components/scan/qr-camera';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';
import type { PoCandidate } from './types';

type Props = {
    /** Id aset yang sudah ada di daftar form (dari SERVER: klien tidak mengurai kode). */
    existingIds: ReadonlySet<string>;
    /** Daftar sudah penuh: pembacaan dihentikan dan server tidak dipanggil. */
    atLimit: boolean;
    maxItems: number;
    onAdd: (candidate: PoCandidate) => void;
};

type Note =
    | { kind: 'added' | 'duplicate'; number: string }
    | { kind: 'error'; text: string };

/** Bentuk minimal jawaban kandidat yang dipercaya; sisanya urusan server (daftar putih). */
function isCandidate(body: unknown): body is PoCandidate {
    return (
        typeof body === 'object' &&
        body !== null &&
        typeof (body as PoCandidate).asset_id === 'string' &&
        typeof (body as PoCandidate).asset_number === 'string'
    );
}

/**
 * Pindai QR aset di form PO (6.5b, S1 sampai S4): panel SEBARIS, satu set DOM di semua lebar (tanpa dialog).
 * Kamera (`QrCamera`, dipakai apa adanya) dipasang HANYA saat panel dibuka dan dilepas saat ditutup. Klien hanya
 * mengirim teks kode ke endpoint JSON baca-saja (`purchase-orders.scan-candidate`) dan menampilkan jawabannya:
 * tidak ada pola nomor aset atau URL ruangan di sini (pembeda kode ada di server). Duplikat dibandingkan lewat
 * `asset_id` jawaban server. Permintaan memakai `fetch` + `AbortController` (bukan `useHttp`: GET baca-saja yang
 * butuh header `Accept: application/json` dan pembatalan per permintaan); `abort()` saat panel ditutup atau
 * halaman dilepas, dan hasil yang terlambat dibuang. Kamera ditahan (`paused`) selama permintaan berjalan dan
 * saat daftar penuh.
 */
export function PoScanPanel({ existingIds, atLimit, maxItems, onAdd }: Props) {
    const t = useTranslation();
    const id = useId();
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [note, setNote] = useState<Note | null>(null);
    // Kode yang sudah ditangani (ditolak server, duplikat, atau berhasil ditambah): kamera tidak mengirim ulang
    // selama masih terbaca. `assetId` terisi bila kodenya menunjuk aset di daftar: pengabaian gugur begitu baris
    // aset itu dihapus, sehingga aset yang dibuang dapat dipindai ulang.
    const [ignored, setIgnored] = useState<{
        code: string;
        assetId: string | null;
    } | null>(null);
    const ignoredCode =
        ignored === null ||
        (ignored.assetId !== null && !existingIds.has(ignored.assetId))
            ? null
            : ignored.code;

    const controllerRef = useRef<AbortController | null>(null);
    const busyRef = useRef(false);
    const existingRef = useRef(existingIds);
    const atLimitRef = useRef(atLimit);
    const onAddRef = useRef(onAdd);

    useEffect(() => {
        existingRef.current = existingIds;
        atLimitRef.current = atLimit;
        onAddRef.current = onAdd;
    });

    // Halaman dilepas: batalkan permintaan yang masih berjalan.
    useEffect(
        () => () => {
            controllerRef.current?.abort();
        },
        [],
    );

    const close = () => {
        controllerRef.current?.abort();
        controllerRef.current = null;
        busyRef.current = false;
        setBusy(false);
        setNote(null);
        setIgnored(null);
        setOpen(false);
    };

    const handleDetected = useCallback(
        async (code: string) => {
            if (busyRef.current || atLimitRef.current) {
                return;
            }

            busyRef.current = true;
            setBusy(true);
            setIgnored(null);
            setNote(null);

            const controller = new AbortController();
            controllerRef.current = controller;

            try {
                const response = await fetch(
                    PurchaseOrderScanController.candidate.url({
                        query: { code },
                    }),
                    {
                        signal: controller.signal,
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    },
                );
                const body: unknown = await response.json().catch(() => null);

                if (controller.signal.aborted) {
                    return;
                }

                if (response.ok && isCandidate(body)) {
                    setIgnored({ code, assetId: body.asset_id });

                    if (existingRef.current.has(body.asset_id)) {
                        setNote({
                            kind: 'duplicate',
                            number: body.asset_number,
                        });
                    } else {
                        onAddRef.current(body);
                        setNote({ kind: 'added', number: body.asset_number });
                    }
                } else if (
                    response.status === 422 &&
                    typeof (body as { message?: unknown } | null)?.message ===
                        'string'
                ) {
                    setIgnored({ code, assetId: null });
                    setNote({
                        kind: 'error',
                        text: (body as { message: string }).message,
                    });
                } else {
                    setNote({
                        kind: 'error',
                        text: t('purchase_order.scan.network_error'),
                    });
                }
            } catch {
                if (!controller.signal.aborted) {
                    setNote({
                        kind: 'error',
                        text: t('purchase_order.scan.network_error'),
                    });
                }
            } finally {
                if (controllerRef.current === controller) {
                    controllerRef.current = null;
                    busyRef.current = false;

                    if (!controller.signal.aborted) {
                        setBusy(false);
                    }
                }
            }
        },
        [t],
    );

    const panelId = `${id}-panel`;
    const noteText =
        note === null
            ? null
            : note.kind === 'error'
              ? note.text
              : t(`purchase_order.scan.${note.kind}`, { number: note.number });

    return (
        <div className="grid gap-2">
            <div>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    aria-expanded={open}
                    aria-controls={panelId}
                    onClick={() => (open ? close() : setOpen(true))}
                >
                    <ScanLine aria-hidden="true" className="size-4" />
                    {open
                        ? t('purchase_order.scan.close')
                        : t('purchase_order.scan.open')}
                </Button>
            </div>

            <div
                id={panelId}
                data-testid="po-scan-panel"
                role="region"
                aria-label={t('purchase_order.scan.panel_label')}
                hidden={!open}
                className="grid gap-2"
            >
                {open && (
                    <>
                        <p className="text-foreground/70 text-xs">
                            {t('purchase_order.scan.hint')}
                        </p>
                        <QrCamera
                            onDetected={(code) => void handleDetected(code)}
                            paused={busy || atLimit}
                            rejectedCode={ignoredCode}
                        />
                    </>
                )}
                {/* Wilayah pengumuman selalu ada di DOM supaya perubahan teksnya dibacakan. */}
                <p
                    role="status"
                    aria-live="polite"
                    className={
                        note?.kind === 'error'
                            ? 'text-destructive text-[13px]'
                            : 'text-foreground text-[13px]'
                    }
                >
                    {open && atLimit
                        ? t('purchase_order.scan.limit', { max: maxItems })
                        : noteText}
                </p>
            </div>
        </div>
    );
}
