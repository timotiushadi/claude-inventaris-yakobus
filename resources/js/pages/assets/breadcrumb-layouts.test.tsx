import { describe, expect, it, vi } from 'vitest';
import AssetCreate from './create';
import AssetDraftsIndex from './drafts';
import AssetFinalize from './drafts/finalize';
import AssetFinalized from './finalized';
import AssetInvoice from './invoice';
import AssetStickers from './stickers';
import QrRoom from '../qr/room';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: () => null,
    Form: () => null,
    router: {},
    usePage: () => ({ props: {}, url: '/' }),
    useForm: () => ({}),
    useHttp: () => ({}),
}));

type Crumb = { titleKey: string; href: { url: string } | string };
type LayoutFn = (props: unknown) => { breadcrumbs: Crumb[] };

function crumbs(page: unknown, props: unknown): { key: string; url: string }[] {
    const layout = (page as { layout: LayoutFn | ReturnType<LayoutFn> }).layout;
    const resolved = typeof layout === 'function' ? layout(props) : layout;

    return resolved.breadcrumbs.map((c) => ({
        key: c.titleKey,
        url: typeof c.href === 'string' ? c.href : c.href.url,
    }));
}

describe('Remah roti layar aset (issue #192)', () => {
    it('L1 Finalisasi: butir terakhir = URL halaman draft itu sendiri; "Aset" ke Daftar Aset; "Draft Aset" tetap di tengah', () => {
        const list = crumbs(AssetFinalize, { draft: { id: 'd-7' } });

        expect(list.map((c) => c.url)).toEqual([
            '/assets',
            '/assets/drafts',
            '/assets/drafts/d-7/finalize',
        ]);
        expect(list[1].key).toBe('asset_breadcrumb.drafts');
    });

    it('L2 Aset Terbit: butir terakhir = /assets/{id}/finalized; "Aset" ke Daftar Aset', () => {
        expect(
            crumbs(AssetFinalized, { asset: { id: 'a-3' } }).map((c) => c.url),
        ).toEqual(['/assets', '/assets/a-3/finalized']);
    });

    it('L3 QR Ruangan: butir terakhir = /qr/ruangan/{id}, bukan daftar Ruangan', () => {
        expect(
            crumbs(QrRoom, { room: { id: 'r-5' } }).map((c) => c.url),
        ).toEqual(['/qr/ruangan/r-5']);
    });

    it('L4 Catat Aset Baru: butir "Aset" ke Daftar Aset, bukan Draft Aset', () => {
        expect(crumbs(AssetCreate, {})[0].url).toBe('/assets');
    });

    it('L5 Daftar Draft: "Aset" ke Daftar Aset, butir terakhir Draft Aset', () => {
        expect(crumbs(AssetDraftsIndex, {}).map((c) => c.url)).toEqual([
            '/assets',
            '/assets/drafts',
        ]);
    });

    it('L6 Dari Invoice: butir "Aset" ke Daftar Aset', () => {
        expect(crumbs(AssetInvoice, {})[0].url).toBe('/assets');
    });

    it('L7 Cetak Stiker: "Aset" ke Daftar Aset; butir terakhir membawa pilihan ?ids[]= saat ini, tanpa pilihan = tanpa query', () => {
        expect(
            crumbs(AssetStickers, {
                assets: [{ id: 'a 1' }, { id: 'a2' }],
            }).map((c) => c.url),
        ).toEqual(['/assets', '/assets/stickers?ids[]=a%201&ids[]=a2']);
        expect(crumbs(AssetStickers, { assets: [] })[1].url).toBe(
            '/assets/stickers',
        );
    });
});
