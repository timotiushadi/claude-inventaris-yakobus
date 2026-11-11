import type { ReactNode, RefObject } from 'react';
import { TokenReveal } from '@/components/purchase-orders/work-sessions/token-reveal';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/** Jawaban sukses Buka dan Terbitkan Ulang (`WorkSessionController::tokenResponse`); hanya hidup di state dialog. */
export type IssuedLink = { link: string; token: string };

/**
 * Kerangka dialog sesi kerja (checkpoint 6.7c, G-322). `locked` = sedang memproses ATAU sedang menampilkan token: klik luar,
 * Esc, dan tombol silang ditolak, sehingga token tidak hilang tanpa disengaja (keputusan pemilik 3); dialog hanya ditutup
 * lewat tombol di dalam isi (yang memanggil penutup langsung, bukan `onOpenChange`). Isi hanya dirender saat terbuka (Radix
 * melepasnya saat tertutup), jadi isian dan token mulai bersih di tiap pembukaan. Fokus kembali ke pemicu lewat
 * `restoreFocusTo` (Radix hanya mengembalikannya ke `DialogTrigger`).
 */
export function WorkSessionDialog({
    open,
    onOpenChange,
    locked,
    restoreFocusTo,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    locked: boolean;
    restoreFocusTo?: RefObject<HTMLElement | null>;
    children: ReactNode;
}) {
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!locked) {
                    onOpenChange(next);
                }
            }}
        >
            <DialogContent
                onCloseAutoFocus={(event) => {
                    if (restoreFocusTo?.current) {
                        event.preventDefault();
                        restoreFocusTo.current.focus();
                    }
                }}
                onInteractOutside={(event) => {
                    if (locked) {
                        event.preventDefault();
                    }
                }}
                onEscapeKeyDown={(event) => {
                    if (locked) {
                        event.preventDefault();
                    }
                }}
                className={cn(
                    'bg-ground gap-5 p-6 sm:max-w-[560px]',
                    locked && '[&>button]:hidden',
                )}
            >
                {children}
            </DialogContent>
        </Dialog>
    );
}

/** Fase hasil: peringatan "tampil sekali", tautan dan token, dan satu-satunya tombol penutup "Selesai". */
export function IssuedPhase({
    title,
    issued,
    onDone,
}: {
    title: string;
    issued: IssuedLink;
    onDone: () => void;
}) {
    const t = useTranslation();

    return (
        <>
            <DialogHeader>
                <DialogTitle className="text-[15px] font-bold">
                    {title}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px]">
                    {t('work_session.dialog.result_warning')}
                </DialogDescription>
            </DialogHeader>

            <TokenReveal link={issued.link} token={issued.token} />

            <DialogFooter className="flex-row justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    onClick={onDone}
                    className="min-h-11 flex-1 sm:flex-none"
                >
                    {t('work_session.dialog.done')}
                </Button>
            </DialogFooter>
        </>
    );
}
