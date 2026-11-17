/**
 * Jalur Portal Vendor di klien (checkpoint 6.8c, DA-6.8c): SATU sumber, tanpa Wayfinder (bundel portal tidak
 * boleh menyeret rute aplikasi, V5). Nomor aset berasal dari server dan SELALU lewat `encodeURIComponent`
 * (mis. `#` dan `/` pada nomor tidak boleh memecah jalur).
 */
export const portalUrls = {
    entry: '/portal',
    workList: '/portal/pekerjaan',
    scan: '/portal/pindai',
    submit: '/portal/kirim',
    item: (assetNumber: string): string =>
        `/portal/aset/${encodeURIComponent(assetNumber)}`,
    start: (assetNumber: string): string =>
        `/portal/aset/${encodeURIComponent(assetNumber)}/mulai`,
    photo: (assetNumber: string): string =>
        `/portal/aset/${encodeURIComponent(assetNumber)}/foto`,
    finish: (assetNumber: string): string =>
        `/portal/aset/${encodeURIComponent(assetNumber)}/selesai`,
    proposal: (assetNumber: string): string =>
        `/portal/aset/${encodeURIComponent(assetNumber)}/usulan`,
} as const;
