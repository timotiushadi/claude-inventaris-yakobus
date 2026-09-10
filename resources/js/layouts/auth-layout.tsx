import AuthLayoutTemplate from '@/layouts/auth/auth-simple-layout';
import { useTranslation } from '@/lib/translations';
import type { AuthLayoutProps } from '@/types';

/**
 * `title` dan `description` diterima sebagai kunci teks lang/id/ui.php, bukan
 * teks jadi (ADR-0010). Halaman memberikannya lewat objek `layout` statis yang
 * tidak dapat memanggil hook, jadi penerjemahannya dilakukan di sini.
 *
 * Kunci yang tidak ditemukan dikembalikan apa adanya, sehingga layar auth yang
 * belum diterjemahkan tetap menampilkan teksnya sendiri.
 */
export default function AuthLayout({
    title = '',
    description = '',
    children,
}: AuthLayoutProps) {
    const t = useTranslation();

    return (
        <AuthLayoutTemplate title={t(title)} description={t(description)}>
            {children}
        </AuthLayoutTemplate>
    );
}
