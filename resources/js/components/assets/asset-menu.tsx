import { useRef } from 'react';

/**
 * Bagian bersama menu aksi Detail Aset di tata letak ponsel (issue #192):
 * menu Aksi (`AssetActionsMenu`). Primitif `components/ui/dropdown-menu.tsx`
 * sengaja tidak diubah (dipakai menu profil); penyesuaiannya lewat kelas di sini.
 */

/**
 * Kelas butir menu: target sentuh 44px, sorotan token `ink`, dan garis fokus
 * global TIDAK dihapus (FOUNDATION §9). `outline-hidden` bawaan primitif
 * diganti `outline-none` lalu garis fokus dipulihkan hanya pada
 * `focus-visible`, di dalam butir supaya tidak terpotong tepi menu.
 */
export const menuItemClass =
    'min-h-11 gap-2 rounded-none px-3 py-2 text-[13px] text-foreground outline-none focus:bg-ink/[0.07] focus:text-foreground hover:bg-ink/[0.07] focus-visible:outline-2 focus-visible:outline-solid focus-visible:-outline-offset-2 focus-visible:outline-ring';

/** Kelas isi menu: persegi seperti bagian lain fondasi, tidak melebihi lebar layar. */
export const menuContentClass =
    'bg-popover text-popover-foreground min-w-48 max-w-[calc(100vw-2rem)] rounded-none p-0';

/**
 * Kelas kontrol header Detail Aset di ponsel dan tablet (G-191, amandemen
 * FOUNDATION §5): Pindahkan, pemicu Aksi, dan badge status memakai satu
 * ukuran, 44px tinggi dan lebar minimum, supaya baris badge + Aksi sama tinggi.
 */
export const headerControlClass = 'min-h-11 min-w-24';

/**
 * Tinggi tetap SEMUA tombol aksi di kluster header Detail Aset desktop (#196,
 * G-191 butir 6): 44px, tanpa lebar minimum supaya tombol pendek (Edit) tidak
 * melebar. Dipasang pada Ubah Status, Pindahkan, Pinjamkan, Hibahkan, Edit, dan
 * Cetak Stiker; badge status tidak ikut kluster.
 */
export const desktopActionClass = 'h-11';

/**
 * Aksi yang dijalankan SETELAH menu tertutup dan fokus kembali ke pemicu.
 * Dialog yang dibuka langsung dari `onSelect` berebut fokus dan kunci
 * pointer dengan menu yang sedang menutup; membukanya di `onCloseAutoFocus`
 * (tanpa `preventDefault`) membuat Radix mengembalikan fokus ke pemicu
 * lebih dulu, dan dialog yang kemudian ditutup mengembalikan fokus ke
 * pemicu itu juga.
 */
export function useDeferredMenuAction() {
    const pending = useRef<(() => void) | null>(null);

    return {
        /** Catat aksi yang dijalankan saat menu selesai menutup. */
        defer: (action: () => void) => {
            pending.current = action;
        },
        /** Pasang di `onCloseAutoFocus` isi menu. */
        run: () => {
            const action = pending.current;

            pending.current = null;
            action?.();
        },
    };
}
