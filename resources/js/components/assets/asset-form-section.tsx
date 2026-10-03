import type { ReactNode } from 'react';

/**
 * Satu sekat halaman Edit Aset (SCR-C11): garis tebal 2px selebar penuh di
 * atas, lalu penegas judul -- bilah aksen vertikal di kiri judul dan
 * deskripsi kecil di sampingnya bila ada. `action` (mis. tombol Tambah) ditaruh
 * di sisi kanan header. Sekat menjadi wilayah bernama
 * (`aria-labelledby`) untuk pembaca layar.
 */
export function AssetFormSection({
    id,
    title,
    description,
    action,
    children,
}: {
    id: string;
    title: string;
    description?: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section
            aria-labelledby={`${id}-title`}
            data-slot="asset-form-section"
            className="border-foreground grid gap-4 border-t-2 pt-4"
        >
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span
                    aria-hidden="true"
                    className="bg-primary h-[22px] w-[5px] shrink-0"
                />
                <h2
                    id={`${id}-title`}
                    className="text-foreground text-[17px] font-bold"
                >
                    {title}
                </h2>
                {description && (
                    <p className="text-foreground/70 text-xs">{description}</p>
                )}
                {action && <div className="ml-auto">{action}</div>}
            </div>
            {children}
        </section>
    );
}
