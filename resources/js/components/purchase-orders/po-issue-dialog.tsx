import { useForm } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import PurchaseOrderController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import type { PoIssueLimits } from '@/components/purchase-orders/types';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { formatFileSize } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    order: { id: string; po_number: string; revision: number; status: string };
    limits: PoIssueLimits;
    /**
     * Pemicu yang menerima fokus saat dialog ditutup. Radix Dialog hanya tahu `DialogTrigger`; dialog terkendali
     * yang dibuka dari menu atau tombol biasa tanpa ini mengembalikan fokus ke <body>.
     */
    restoreFocusTo?: RefObject<HTMLElement | null>;
};

/** Kunci galat yang punya tempatnya sendiri; sisanya (issue, expected_revision) masuk kotak galat form. */
const FIELD_KEYS = ['signed_scan'];

/**
 * Dialog Unggah PO bertanda tangan = Terbit (SCR-G08, checkpoint 6.6b, ST-P5, Q3, Q4). Hanya dirender bagi
 * pemegang `po.upload-signed` pada Draft; tombol pemicunya nonaktif beralasan bila ada penghalang (Q8). Id, revisi,
 * dan status DIBEKUKAN saat dialog dibuka (isi dialog hanya ada saat terbuka); centang "cetakan Revisi N" hanya
 * penjaga di layar, yang dikirim persis {signed_scan, expected_revision} (DA-6b-9). Konflik Inertia (revisi basi,
 * PO berubah, status berubah) dijawab server dengan 302 + toast sehingga bagi `useForm` tampak SUKSES: dialog hanya
 * menutup bila status di props berubah (T2), selain itu tetap terbuka dengan berkas dan centang utuh. Ukuran berkas
 * tidak diperiksa di klien (DA-6b-4); penolakan dari server (422 `signed_scan`) atau 413 (`onHttpException`).
 * Dialog tidak bisa ditutup di tengah unggahan.
 */
export function PoIssueDialog({
    open,
    onOpenChange,
    order,
    limits,
    restoreFocusTo,
}: Props) {
    const t = useTranslation();
    const [processing, setProcessing] = useState(false);

    // Dialog tidak boleh ditutup di tengah pengiriman.
    const handleOpenChange = (next: boolean) => {
        if (!processing) {
            onOpenChange(next);
        }
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent
                onCloseAutoFocus={(event) => {
                    if (restoreFocusTo?.current) {
                        event.preventDefault();
                        restoreFocusTo.current.focus();
                    }
                }}
                className={cn(
                    'bg-ground gap-5 p-6 sm:max-w-[600px]',
                    // Tombol X bawaan tidak boleh tampak aktif saat dialog terkunci.
                    processing && '[&>button]:hidden',
                )}
            >
                <DialogHeader>
                    <DialogTitle className="text-[15px] font-bold">
                        {t('purchase_order.issue.title')}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('purchase_order.issue.description')}
                    </DialogDescription>
                </DialogHeader>

                {/* Isi hanya ada saat dialog terbuka: isian mulai bersih dan id/revisi beku di setiap pembukaan. */}
                <IssueForm
                    order={order}
                    limits={limits}
                    processing={processing}
                    setProcessing={setProcessing}
                    onClose={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function IssueForm({
    order,
    limits,
    processing,
    setProcessing,
    onClose,
}: {
    order: Props['order'];
    limits: PoIssueLimits;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onClose: () => void;
}) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka: yang dilihat pengguna, bukan yang terkini dari prop.
    const [seen] = useState({
        id: order.id,
        revision: order.revision,
        status: order.status,
    });
    const [confirmed, setConfirmed] = useState(false);
    const [tooLarge, setTooLarge] = useState(false);
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);

    const form = useForm<{ signed_scan: File | null }>({ signed_scan: null });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;
    const file = data.signed_scan;
    const complete = file !== null && confirmed;
    // Batas dan jenis berkas dari konfigurasi server (petunjuk saja), bukan angka atau daftar yang ditulis di klien.
    const maxSize = formatFileSize(limits.max_kb * 1024);
    const types = limits.extensions
        .map((extension) => extension.toUpperCase())
        .join(', ');
    const percent = form.progress?.percentage ?? 0;
    const id = (name: string) => `${uid}-${name}`;

    // Pratinjau gambar lewat URL objek; dibuang saat berkas diganti atau dialog dilepas.
    useEffect(() => {
        if (file === null || !file.type.startsWith('image/')) {
            setPreviewUrl(null);

            return;
        }

        const url = URL.createObjectURL(file);
        setPreviewUrl(url);

        return () => URL.revokeObjectURL(url);
    }, [file]);

    const fileError =
        errors.signed_scan ??
        (tooLarge ? t('purchase_order.issue.too_large', { max: maxSize }) : '');

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current || !complete) {
            return;
        }

        submitting.current = true;
        setTooLarge(false);

        form.transform((current) => ({
            signed_scan: current.signed_scan,
            expected_revision: seen.revision,
        }));

        form.post(PurchaseOrderController.issue(seen.id).url, {
            forceFormData: true,
            preserveScroll: true,
            // Konflik datang sebagai 302 + toast (tampak sukses) dan halaman Detail dimuat ulang pada komponen yang
            // sama: state dipertahankan supaya dialog, berkas, dan centang tidak hilang.
            preserveState: true,
            onStart: () => setProcessing(true),
            onSuccess: (page) => {
                const status = (
                    page.props as { purchase_order?: { status?: string } }
                ).purchase_order?.status;

                // Tutup hanya bila status berubah (Terbit berhasil); status sama = konflik, dialog tetap terbuka.
                if (status !== undefined && status !== seen.status) {
                    onClose();
                }
            },
            // 413 dilempar server web/PHP sebelum aplikasi (HTML bawaan); jangan biarkan Inertia membuka modal galat.
            onHttpException: (response) => {
                if (response.status === 413) {
                    setTooLarge(true);

                    return false;
                }
            },
            onFinish: () => {
                submitting.current = false;
                setProcessing(false);
            },
        });
    };

    return (
        <form onSubmit={submit} noValidate className="flex flex-col gap-5">
            <FormErrorBox
                title={t('purchase_order.issue.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <p className="text-foreground text-[13px]">
                {t('purchase_order.issue.revision_current', {
                    revision: seen.revision,
                })}
            </p>

            <Field>
                <Label htmlFor={id('signed_scan')}>
                    {t('purchase_order.issue.file_label')}
                </Label>
                <input
                    id={id('signed_scan')}
                    type="file"
                    accept={limits.extensions
                        .map((extension) => `.${extension}`)
                        .join(',')}
                    disabled={busy}
                    onChange={(event) => {
                        setTooLarge(false);
                        setData('signed_scan', event.target.files?.[0] ?? null);
                    }}
                    required
                    aria-invalid={fileError ? true : undefined}
                    aria-describedby={
                        [
                            fileError ? id('signed_scan-error') : null,
                            id('signed_scan-hint'),
                        ]
                            .filter(Boolean)
                            .join(' ') || undefined
                    }
                    className={cn(fieldClass, fileError && invalidClass)}
                />
                <p
                    id={id('signed_scan-hint')}
                    className="text-foreground/70 text-xs"
                >
                    {t('purchase_order.issue.file_hint', {
                        types,
                        max: maxSize,
                    })}
                </p>
                <InputError
                    id={id('signed_scan-error')}
                    className="text-xs"
                    message={fileError}
                />
            </Field>

            {file !== null && (
                <section
                    aria-label={t('purchase_order.issue.preview_label')}
                    className="bg-surface text-foreground flex items-center gap-3 px-3 py-2.5 text-[13px]"
                >
                    {previewUrl !== null ? (
                        <img
                            src={previewUrl}
                            alt=""
                            className="size-16 shrink-0 object-cover"
                        />
                    ) : (
                        <FileText
                            aria-hidden="true"
                            className="size-8 shrink-0"
                        />
                    )}
                    <span className="grid min-w-0 gap-0.5">
                        <span className="font-bold break-all">{file.name}</span>
                        <span className="text-foreground/70 text-xs">
                            {formatFileSize(file.size)}
                        </span>
                    </span>
                </section>
            )}

            <label className="text-foreground flex items-start gap-2 text-[13px]">
                <input
                    type="checkbox"
                    checked={confirmed}
                    disabled={busy}
                    onChange={(event) => setConfirmed(event.target.checked)}
                    className="accent-primary mt-0.5 size-5 shrink-0"
                />
                <span>
                    {t('purchase_order.issue.confirm_revision', {
                        revision: seen.revision,
                    })}
                </span>
            </label>

            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                {t('purchase_order.issue.warning')}
            </p>

            {busy && (
                <div
                    role="progressbar"
                    aria-label={t('purchase_order.issue.uploading', {
                        percent,
                    })}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={percent}
                    className="grid gap-1"
                >
                    <div className="bg-surface h-2 w-full">
                        <div
                            className="bg-primary h-full"
                            style={{ width: `${percent}%` }}
                        />
                    </div>
                    <span className="text-foreground text-xs">
                        {t('purchase_order.issue.uploading', { percent })}
                    </span>
                </div>
            )}

            <DialogFooter className="flex-row justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    disabled={busy}
                    onClick={onClose}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {t('purchase_order.issue.close')}
                </Button>
                <Button
                    type="submit"
                    disabled={busy || !complete}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {busy
                        ? t('purchase_order.issue.submitting')
                        : t('purchase_order.issue.submit')}
                </Button>
            </DialogFooter>
        </form>
    );
}
