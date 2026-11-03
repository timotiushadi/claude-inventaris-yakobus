import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import PurchaseOrdersForm from './form';

// Form PO dengan panel pindai sungguhan; QrCamera dan fetch ditiru (V13, V18, V20, V21).
const camera = vi.hoisted(() => ({
    props: null as null | { onDetected: (code: string) => void },
    refused: false,
}));

vi.mock('@/components/scan/qr-camera', () => ({
    QrCamera: (props: NonNullable<typeof camera.props>) => {
        camera.props = props;

        return camera.refused ? (
            <p role="status">kamera ditolak</p>
        ) : (
            <div data-testid="qr-camera" />
        );
    },
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        Head: () => null,
        Link: ({
            href,
            children,
        }: {
            href: string | { url: string };
            children: ReactNode;
        }) => (
            <a href={typeof href === 'string' ? href : href.url}>{children}</a>
        ),
        router: { reload: vi.fn() },
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: {},
                processing: false,
                transform: () => undefined,
                post: () => undefined,
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

type Props = ComponentProps<typeof PurchaseOrdersForm>;

const baseProps = (overrides: Partial<Props> = {}): Props => ({
    po_type: 'rutin',
    purchase_order: null,
    rows: [],
    unavailable_count: 0,
    truncated: false,
    mitra_options: [],
    limits: { max_items: 100, offer_max_mb: 5, offer_extensions: ['pdf'] },
    can: { scan_assets: true },
    ...overrides,
});

beforeEach(() => {
    camera.props = null;
    camera.refused = false;
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('Pindai QR di form PO', () => {
    it('V13: tombol Pindai QR dan kotak cari hanya bila can.scan_assets', () => {
        const { unmount } = render(<PurchaseOrdersForm {...baseProps()} />);
        expect(
            screen.getByRole('button', { name: 'purchase_order.scan.open' }),
        ).toBeInTheDocument();
        unmount();

        render(
            <PurchaseOrdersForm
                {...baseProps({ can: { scan_assets: false } })}
            />,
        );
        expect(
            screen.queryByRole('button', { name: 'purchase_order.scan.open' }),
        ).not.toBeInTheDocument();
    });

    it('V18: kamera ditolak, kotak cari tetap dirender dan dapat difokus', () => {
        camera.refused = true;
        render(<PurchaseOrdersForm {...baseProps()} />);

        fireEvent.click(
            screen.getByRole('button', { name: 'purchase_order.scan.open' }),
        );

        expect(screen.getByText('kamera ditolak')).toBeInTheDocument();
        const search = screen.getByLabelText('purchase_order.candidates.label');
        expect(search).toBeVisible();
        search.focus();
        expect(search).toHaveFocus();
    });

    it('V20: aset terhalang dari scan tetap ditambahkan; petunjuk server terhubung lewat aria-describedby', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => ({
                ok: true,
                status: 200,
                json: async () => ({
                    asset_id: 'a7',
                    asset_number: 'SY-070-000007-2026',
                    name: 'Genset',
                    room: '010-01 · Sakristi',
                    blocked_reason: 'Aset ini sudah ada di PO aktif lain.',
                }),
            })),
        );
        render(<PurchaseOrdersForm {...baseProps()} />);
        fireEvent.click(
            screen.getByRole('button', { name: 'purchase_order.scan.open' }),
        );

        await act(async () => {
            camera.props?.onDetected('SY-070-000007-2026');
        });

        await waitFor(() =>
            expect(screen.getAllByTestId('po-item-row')).toHaveLength(1),
        );
        const hint = screen.getByText('Aset ini sudah ada di PO aktif lain.');
        expect(hint.id).not.toBe('');
        expect(
            screen.getByLabelText('purchase_order.form.unit_price'),
        ).toHaveAttribute('aria-describedby', expect.stringContaining(hint.id));
    });

    it('V21: panel pindai dirender tepat satu kali', () => {
        render(<PurchaseOrdersForm {...baseProps()} />);

        expect(screen.getAllByTestId('po-scan-panel')).toHaveLength(1);
    });
});

describe('Sumber komponen PO (V21, penjaga statis)', () => {
    const sources = import.meta.glob<string>(
        [
            '/resources/js/components/purchase-orders/*.tsx',
            '/resources/js/pages/purchase-orders/form.tsx',
        ],
        { query: '?raw', import: 'default', eager: true },
    );

    const code = (source: string) =>
        source.replace(/\/\*[\s\S]*?\*\//g, '').replace(/\n\s*\/\/.*$/gm, '');

    it('klien tidak memuat pola nomor aset maupun jalur QR ruangan (pembeda kode hanya di server)', () => {
        const checked = Object.entries(sources).filter(
            ([path]) => !path.endsWith('.test.tsx'),
        );

        expect(checked.length).toBeGreaterThanOrEqual(6);

        for (const [path, source] of checked) {
            const stripped = code(source);

            expect(stripped, path).not.toMatch(
                /\\d\{6\}|\{1,8\}|qr\/ruangan|\/qr\//i,
            );
        }
    });
});
