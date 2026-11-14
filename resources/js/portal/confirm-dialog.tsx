import { useEffect, useId, useRef } from 'react';
import type { ReactNode } from 'react';
import { ActionButton } from './portal-ui';

/**
 * Dialog konfirmasi Portal Vendor (checkpoint 6.8c, Q2 = A): elemen `<dialog>` bawaan peramban + `showModal()`,
 * BUKAN Radix (portal Radix menyisipkan gaya tanpa nonce yang diblokir CSP portal, M-1). Fokus awal di tombol
 * Batal; Esc menutup (lewat `onCancel`); fokus kembali ke elemen yang aktif saat dialog dibuka. Isi dirender
 * hanya saat terbuka. jsdom tidak punya `showModal`: di test di-stub.
 */
export function ConfirmDialog({
    open,
    title,
    children,
    confirmLabel,
    cancelLabel,
    onConfirm,
    onCancel,
    busy = false,
}: {
    open: boolean;
    title: string;
    children: ReactNode;
    confirmLabel: string;
    cancelLabel: string;
    onConfirm: () => void;
    onCancel: () => void;
    busy?: boolean;
}) {
    const titleId = useId();
    const dialogRef = useRef<HTMLDialogElement>(null);
    const cancelRef = useRef<HTMLButtonElement>(null);
    const opener = useRef<Element | null>(null);

    useEffect(() => {
        const dialog = dialogRef.current;

        if (dialog === null) {
            return;
        }

        if (open) {
            opener.current = document.activeElement;

            if (typeof dialog.showModal === 'function') {
                if (!dialog.open) {
                    dialog.showModal();
                }
            } else {
                dialog.setAttribute('open', '');
            }

            cancelRef.current?.focus();

            return;
        }

        if (dialog.open) {
            if (typeof dialog.close === 'function') {
                dialog.close();
            } else {
                dialog.removeAttribute('open');
            }
        }

        const previous = opener.current;
        opener.current = null;

        if (previous instanceof HTMLElement && previous.isConnected) {
            previous.focus();
        }
    }, [open]);

    return (
        <dialog
            ref={dialogRef}
            aria-labelledby={titleId}
            onCancel={(event) => {
                event.preventDefault();
                onCancel();
            }}
            className="bg-background text-foreground m-auto w-[calc(100%-2rem)] max-w-md p-6 backdrop:bg-neutral-900/60"
        >
            {open && (
                <div className="flex flex-col gap-4">
                    <h2 id={titleId} className="text-h4">
                        {title}
                    </h2>
                    <div className="text-body flex flex-col gap-2 break-words">
                        {children}
                    </div>
                    <div className="flex flex-col gap-2 sm:flex-row-reverse">
                        <ActionButton
                            inactive={busy}
                            onClick={onConfirm}
                            className="sm:flex-1"
                        >
                            {confirmLabel}
                        </ActionButton>
                        <button
                            ref={cancelRef}
                            type="button"
                            onClick={onCancel}
                            className="border-divider text-foreground inline-flex min-h-11 min-w-11 items-center justify-center border px-4 font-semibold sm:flex-1"
                        >
                            {cancelLabel}
                        </button>
                    </div>
                </div>
            )}
        </dialog>
    );
}
