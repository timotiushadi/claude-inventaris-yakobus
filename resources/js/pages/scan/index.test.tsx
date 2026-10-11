import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ScanIndex from './index';

const page = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { post: vi.fn() },
    usePage: () => ({
        props: {
            errors: page.errors,
            auth: { user: { id: 7 }, active_tenant: { id: 'sy' } },
        },
    }),
    Link: ({
        href,
        children,
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
    Form: ({ children }: { children: (state: unknown) => ReactNode }) => (
        <form>{children({ processing: false })}</form>
    ),
}));

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string) => key,
}));

vi.mock('@/components/assets/asset-status-change-trigger', () => ({
    AssetStatusChangeTrigger: () => null,
}));

afterEach(() => {
    page.errors = {};
    delete (window as unknown as Record<string, unknown>).BarcodeDetector;
});

describe('pages/scan/index', () => {
    it('tanpa BarcodeDetector hanya input manual yang bisa dipakai, dengan pesan tidak didukung', async () => {
        render(<ScanIndex result={null} />);

        expect(
            await screen.findByText('asset_scan.camera.unsupported'),
        ).toBeTruthy();
        expect(screen.getByLabelText('asset_scan.manual_label')).toBeTruthy();
        expect(document.querySelector('video')).toBeNull();
    });

    it('menampilkan galat code sebagai teks destructive dan tetap di pemindai', () => {
        page.errors = { code: 'Kode tidak dikenali.' };
        render(<ScanIndex result={null} />);

        expect(screen.getByText('Kode tidak dikenali.')).toHaveClass(
            'text-destructive',
        );
        expect(screen.getByLabelText('asset_scan.manual_label')).toBeTruthy();
    });

    it('menampilkan kartu hasil, bukan pemindai, saat result ada', () => {
        render(
            <ScanIndex
                result={{
                    id: 'a1',
                    location_id: 'loc-1',
                    asset_number: 'SY-070-000015-2026',
                    name: 'Kursi Lipat',
                    category: 'Perabot › Kursi',
                    room: '0102 · Aula',
                    main_location: null,
                    status: {
                        name: 'Baik',
                        dihitung_aset_aktif: true,
                        wajib_diaudit: true,
                        mengunci_transaksi: false,
                    },
                    is_on_loan: false,
                    photo_url: null,
                    can: {
                        view_detail: true,
                        change_status: false,
                        move: false,
                        lend: false,
                        return_loan: false,
                    },
                    changeable_statuses: [],
                    change_status_blocked_reason: null,
                    move_blocked_reason: null,
                    transfer_options: null,
                    current_loan: null,
                    lend_blocked_reason: null,
                    loan_options: null,
                }}
            />,
        );

        expect(screen.getByText('Kursi Lipat')).toBeTruthy();
        expect(screen.queryByLabelText('asset_scan.manual_label')).toBeNull();
    });
});
