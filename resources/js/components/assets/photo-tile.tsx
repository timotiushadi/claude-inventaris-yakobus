import { ZoomablePhoto } from '@/components/photos/photo-zoom-dialog';
import type { ZoomPhoto } from '@/components/photos/photo-zoom-dialog';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

export function PhotoTile({
    url,
    primary,
    onPrimary,
    onRemove,
    removeDisabled = false,
    removeDescribedBy,
    photos,
    index = 0,
    zoomTitle,
}: {
    url: string;
    primary: boolean;
    onPrimary: () => void;
    onRemove: () => void;
    /** Hapus dikunci aturan bisnis (S-01): tetap tampil, nonaktif, alasannya di `removeDescribedBy`. */
    removeDisabled?: boolean;
    removeDescribedBy?: string;
    /** Urutan tampil seluruh foto agar zoom bisa berpindah antar foto; default hanya foto ini. */
    photos?: ZoomPhoto[];
    /** Posisi foto ini di `photos`. */
    index?: number;
    /** Kode aset untuk judul zoom (kosong saat aset belum punya nomor). */
    zoomTitle?: string;
}) {
    const t = useTranslation();

    return (
        <div className="border-divider flex flex-col gap-2 border p-2">
            <ZoomablePhoto
                photos={photos ?? [{ url, isPrimary: primary }]}
                index={photos ? index : 0}
                title={zoomTitle}
                className="w-full"
                imgClassName="aspect-square w-full object-cover"
            />
            {primary ? (
                <p className="text-foreground text-xs font-bold">
                    {t('asset_create.fields.primary_photo')}
                </p>
            ) : (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={onPrimary}
                >
                    {t('asset_create.fields.make_primary')}
                </Button>
            )}
            <Button
                type="button"
                size="sm"
                variant="outline"
                disabled={removeDisabled}
                aria-describedby={
                    removeDisabled ? removeDescribedBy : undefined
                }
                onClick={onRemove}
            >
                {t('asset_create.fields.remove_photo')}
            </Button>
        </div>
    );
}
