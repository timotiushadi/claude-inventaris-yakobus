import { takeUrlFragment } from './url-fragment';

/**
 * Modul efek samping: membuang fragmen URL SEGERA saat dimuat. Harus menjadi impor PERTAMA
 * `app.tsx` (modul dievaluasi sesuai urutan impor), sehingga `location.hash` sudah bersih
 * sebelum kode Inertia mana pun sempat menyalinnya ke `history.state` (ADR-0013 butir 8).
 * Query tetap (halaman Inertia).
 */
takeUrlFragment(true);
