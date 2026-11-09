import { useTranslation } from '@/lib/translations';

/**
 * SCR-H07 (ADR-0013 butir 9, 10): satu judul dan satu paragraf per varian, TANPA tautan dan TANPA
 * tombol (vendor tidak diberi jalan keluar selain membuka kembali tautan dari petugas). Prop `variant`
 * adalah kunci teks `ended.*` dari server.
 */
export default function PortalSessionEnded({ variant }: { variant: string }) {
    const t = useTranslation();

    return (
        <>
            <h1 className="text-h4">{t(`ended.${variant}.title`)}</h1>
            <p className="text-body text-neutral-700">
                {t(`ended.${variant}.body`)}
            </p>
        </>
    );
}
