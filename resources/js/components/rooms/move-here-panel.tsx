import { Link } from '@inertiajs/react';
import { useId } from 'react';
import BulkTransferController from '@/actions/App/Http/Controllers/Movements/BulkTransferController';
import { Button } from '@/components/ui/button';
import { useMoveCart } from '@/hooks/use-move-cart';
import { useTranslation } from '@/lib/translations';
import { index as scanIndex } from '@/routes/scan';

type Props = {
    roomId: string;
    canScan: boolean;
    /** Alasan dari server bila Ruangan ini tidak boleh jadi tujuan (nonaktif/placeholder); null bila boleh. */
    blockedReason: string | null;
};

/**
 * Panel "Pindahkan Aset ke Ruangan Ini" di SCR-D02 (checkpoint 5.7, G-183).
 * Tujuan terisi lewat keranjang: tidak ada pemindai di halaman ini. Keranjang
 * Pemindahan Massal dibaca lewat `useMoveCart` (satu-satunya jalur); tombol
 * membuka SCR-F03 dengan isi keranjang dan `to=<ruangan>`. Terkunci karena
 * aturan bisnis (keranjang kosong, Ruangan tak bisa jadi tujuan) tampil
 * nonaktif beserta alasannya (S-01). Pemanggil tidak merender panel ini bagi
 * pengguna tanpa `asset.move` (terkunci karena wewenang).
 */
export function MoveHerePanel({ roomId, canScan, blockedReason }: Props) {
    const t = useTranslation();
    const uid = useId();
    const cart = useMoveCart();
    const hintId = `${uid}-hint`;
    const emptyCart = cart.count === 0;
    const locked = blockedReason !== null || emptyCart;

    return (
        <section
            aria-labelledby={`${uid}-title`}
            className="bg-surface grid gap-2 px-3 py-3"
        >
            <h2
                id={`${uid}-title`}
                className="text-foreground text-[13px] font-bold"
            >
                {t('room_qr.move_here.title')}
            </h2>

            {!emptyCart && (
                <p role="status" className="text-foreground text-xs">
                    {t('room_qr.move_here.count', { count: cart.count })}
                </p>
            )}

            {locked ? (
                <>
                    <Button
                        type="button"
                        aria-disabled="true"
                        aria-describedby={hintId}
                        className="min-h-11 w-full aria-disabled:opacity-45 sm:w-fit"
                    >
                        {t('room_qr.move_here.button')}
                    </Button>
                    <p id={hintId} className="text-foreground text-xs">
                        {blockedReason ??
                            t('room_qr.move_here.empty_cart_hint')}
                    </p>
                    {blockedReason === null && canScan && (
                        <Button
                            asChild
                            variant="outline"
                            className="min-h-11 w-full sm:w-fit"
                        >
                            <Link href={scanIndex()}>
                                {t('room_qr.move_here.scan')}
                            </Link>
                        </Button>
                    )}
                </>
            ) : (
                <Button asChild className="min-h-11 w-full sm:w-fit">
                    <Link
                        href={BulkTransferController.create({
                            query: { ids: cart.ids, to: roomId },
                        })}
                    >
                        {t('room_qr.move_here.button')}
                    </Link>
                </Button>
            )}
        </section>
    );
}
