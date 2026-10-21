import { fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AssetLoanDialog } from './asset-loan-dialog';
import { AssetLoanTrigger } from './asset-loan-trigger';
import type {
    CurrentLoan,
    LoanAsset,
    LoanOptions,
} from '@/components/loans/types';

const inertia = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
    processing: false,
    calls: [] as {
        method: string;
        url: string;
        payload: Record<string, unknown>;
    }[],
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: inertia.errors,
                processing: inertia.processing,
                post: (url: string, options: object) => {
                    (options as { onStart?: () => void }).onStart?.();
                    inertia.calls.push({ method: 'post', url, payload: data });
                },
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

// Popover berportal sulit dioperasikan di jsdom; perilaku pencariannya diuji di komponennya sendiri.
vi.mock('@/components/ui/searchable-select', () => ({
    SearchableSelect: (props: {
        id?: string;
        label: string;
        value: string;
        options: { value: string; label: string; searchText?: string }[];
        onChange: (value: string) => void;
        invalid?: boolean;
        describedBy?: string;
    }) => (
        <select
            id={props.id}
            aria-label="borrower"
            value={props.value}
            onChange={(event) => props.onChange(event.target.value)}
            aria-invalid={props.invalid ? true : undefined}
            aria-describedby={props.describedBy}
        >
            <option value="">{props.label}</option>
            {props.options.map((option) => (
                <option
                    key={option.value}
                    value={option.value}
                    data-search={option.searchText}
                >
                    {option.label}
                </option>
            ))}
        </select>
    ),
}));

const asset: LoanAsset = {
    id: 'a1',
    asset_number: 'SY-0102-001',
    room: '0102 · Aula',
    main_location: 'Gedung Utama',
};

const options: LoanOptions = {
    borrowers: [
        {
            id: 'b1',
            name: 'Komunitas Lansia',
            institution: 'Paroki Barat',
            internal_tenant: null,
        },
        {
            id: 'b2',
            name: 'OMK',
            institution: 'Paroki SY',
            internal_tenant: null,
        },
    ],
};

const currentLoan: CurrentLoan = {
    id: 'l1',
    borrower: {
        name: 'Komunitas Lansia',
        institution: 'Paroki Barat',
        internal_tenant: null,
    },
    loan_date: '2026-10-01',
    planned_return_date: '2026-10-05',
    note: 'Untuk misa',
    state: 'overdue',
    days_overdue: 6,
    days_remaining: null,
};

const dialog = (
    overrides: { asset?: LoanAsset; options?: LoanOptions } = {},
) => (
    <AssetLoanDialog
        open
        onOpenChange={vi.fn()}
        asset={overrides.asset ?? asset}
        options={overrides.options ?? options}
    />
);

const saveButton = () =>
    screen.getByRole('button', { name: /^asset_loan\.record\.(save|saving)$/ });

const chooseBorrower = (id: string) =>
    fireEvent.change(screen.getByLabelText('borrower'), {
        target: { value: id },
    });

const setPlanned = (value: string) =>
    fireEvent.change(
        screen.getByLabelText('asset_loan.record.planned_return_date'),
        {
            target: { value },
        },
    );

beforeEach(() => {
    inertia.errors = {};
    inertia.processing = false;
    inertia.calls = [];
    // Siang 11 Oktober 2026 WIB; hanya Date yang dipalsukan supaya timer React tetap jalan.
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-10-11T05:00:00Z'));
});

afterEach(() => {
    vi.useRealTimers();
});

describe('AssetLoanDialog', () => {
    it('menampilkan lokasi tercatat, tanggal pinjam hari ini WIB, dan panel penegas', () => {
        render(dialog());

        expect(
            screen.getByText(
                'asset_loan.record.title {"number":"SY-0102-001"}',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('group', {
                name: 'asset_loan.record.current_location',
            }),
        ).toHaveTextContent('Gedung Utama › 0102 · Aula');
        expect(
            screen.getByLabelText('asset_loan.record.loan_date'),
        ).toHaveValue('11/10/2026');
        expect(
            screen.getByLabelText('asset_loan.record.planned_return_date'),
        ).toHaveValue('');
        expect(
            screen.getByText('asset_loan.record.notice.location_unchanged'),
        ).toBeInTheDocument();
        expect(
            screen.getByText('asset_loan.record.notice.status_unchanged'),
        ).toBeInTheDocument();
        // Instansi ikut dicari lewat searchText.
        expect(
            screen
                .getByRole('option', {
                    name: 'Komunitas Lansia · Paroki Barat',
                })
                .getAttribute('data-search'),
        ).toBe('Paroki Barat');
    });

    it('tanggal pinjam bawaan memakai hari WIB, bukan hari UTC', () => {
        // 18.00 UTC tanggal 11 sudah 01.00 WIB tanggal 12.
        vi.setSystemTime(new Date('2026-10-11T18:00:00Z'));
        render(dialog());

        expect(
            screen.getByLabelText('asset_loan.record.loan_date'),
        ).toHaveValue('12/10/2026');
    });

    it('tombol simpan terkunci sampai Peminjam dan rencana kembali terisi', () => {
        render(dialog());

        expect(saveButton()).toBeDisabled();

        chooseBorrower('b1');
        expect(saveButton()).toBeDisabled();

        setPlanned('20/10/2026');
        expect(saveButton()).toBeEnabled();
    });

    it('mengirim ke rute peminjaman dengan isian apa adanya', () => {
        render(dialog());
        chooseBorrower('b2');
        setPlanned('20/10/2026');
        fireEvent.change(screen.getByLabelText('asset_loan.record.note'), {
            target: { value: 'Untuk misa' },
        });
        fireEvent.click(saveButton());

        expect(inertia.calls).toHaveLength(1);
        expect(inertia.calls[0].url).toBe('/assets/a1/loans');
        expect(inertia.calls[0].payload).toEqual({
            borrower_id: 'b2',
            loan_date: '2026-10-11',
            planned_return_date: '2026-10-20',
            note: 'Untuk misa',
        });
    });

    it('id aset (URL) dan Ruangan dibekukan walau prop aset berganti', () => {
        const { rerender } = render(dialog());
        chooseBorrower('b1');
        setPlanned('20/10/2026');

        rerender(
            dialog({
                asset: {
                    ...asset,
                    id: 'a2',
                    room: '0999 · Baru',
                    main_location: null,
                },
            }),
        );
        fireEvent.click(saveButton());

        expect(inertia.calls[0].url).toBe('/assets/a1/loans');
        expect(
            screen.getByRole('group', {
                name: 'asset_loan.record.current_location',
            }),
        ).toHaveTextContent('Gedung Utama › 0102 · Aula');
    });

    it('tidak mengirim dua kali pada klik beruntun', () => {
        render(dialog());
        chooseBorrower('b1');
        setPlanned('20/10/2026');
        const form = saveButton().closest('form') as HTMLFormElement;
        fireEvent.submit(form);
        fireEvent.submit(form);

        expect(inertia.calls).toHaveLength(1);
    });

    it('galat kolom tampil di bawah kolomnya dengan aria-invalid', () => {
        inertia.errors = {
            borrower_id: 'Peminjam tidak tersedia.',
            planned_return_date: 'Rencana kembali sebelum tanggal pinjam.',
        };
        render(dialog());

        const borrower = screen.getByLabelText('borrower');
        const planned = screen.getByLabelText(
            'asset_loan.record.planned_return_date',
        );

        expect(borrower).toHaveAttribute('aria-invalid', 'true');
        expect(borrower.getAttribute('aria-describedby')).toContain(
            screen.getByText('Peminjam tidak tersedia.').id,
        );
        expect(planned).toHaveAttribute('aria-invalid', 'true');
        expect(planned.getAttribute('aria-describedby')).toContain(
            screen.getByText('Rencana kembali sebelum tanggal pinjam.').id,
        );
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('galat larangan pada kolom asset masuk kotak form beralert', () => {
        inertia.errors = { asset: 'Aset ini sudah tercatat sedang dipinjam.' };
        render(dialog());

        expect(
            within(screen.getByRole('alert')).getByText(
                'Aset ini sudah tercatat sedang dipinjam.',
            ),
        ).toBeInTheDocument();
        expect(screen.getByLabelText('borrower')).not.toHaveAttribute(
            'aria-invalid',
        );
    });

    it('tombol terkunci dan tidak bisa dibatalkan saat processing', () => {
        inertia.processing = true;
        render(dialog());
        chooseBorrower('b1');
        setPlanned('20/10/2026');

        expect(saveButton()).toBeDisabled();
        expect(saveButton()).toHaveTextContent('asset_loan.record.saving');
        expect(
            screen.getByRole('button', { name: 'asset_loan.record.cancel' }),
        ).toBeDisabled();
    });

    it('tanpa Peminjam aktif: keterangan dan tombol Tutup saja', () => {
        render(dialog({ options: { borrowers: [] } }));

        expect(
            screen.getByText('asset_loan.record.no_borrower'),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'asset_loan.record.close' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: 'asset_loan.record.save' }),
        ).toBeNull();
        expect(screen.queryByLabelText('borrower')).toBeNull();
    });

    describe('Peminjam Internal (5.5b)', () => {
        const withInternal: LoanOptions = {
            borrowers: [
                ...options.borrowers,
                {
                    id: 'b3',
                    name: 'Internal — Tenant KJP',
                    institution: 'Kapel JP',
                    internal_tenant: { code: 'KJP' },
                },
            ],
        };

        it('wilayah aria-live selalu ada; panel penegas bg-surface muncul hanya untuk Peminjam Internal', () => {
            const { container } = render(dialog({ options: withInternal }));
            const live = container.ownerDocument.querySelector(
                '[aria-live="polite"]',
            ) as HTMLElement;

            expect(live).not.toBeNull();
            expect(live.children).toHaveLength(0);

            chooseBorrower('b1');
            expect(live.children).toHaveLength(0);

            chooseBorrower('b3');

            const panel = within(live).getByRole('region', {
                name: 'asset_loan.internal_notice.title {"code":"KJP"}',
            });

            expect(panel).toHaveClass('bg-surface');
            expect(panel.className).not.toMatch(/warning|accent|destructive/);

            for (const key of [
                'data_stays',
                'no_access',
                'physical_confirm',
                'ledger_created',
            ]) {
                expect(
                    within(panel).getByText(
                        `asset_loan.internal_notice.${key} {"code":"KJP"}`,
                    ),
                ).toBeInTheDocument();
            }

            // Panel penegas lokasi/status yang lama tetap ada.
            expect(
                screen.getByText('asset_loan.record.notice.title'),
            ).toBeInTheDocument();

            chooseBorrower('b2');
            expect(live.children).toHaveLength(0);
        });

        it('opsi memuat penanda Internal dan searchText tetap instansi', () => {
            render(dialog({ options: withInternal }));

            const option = screen.getByRole('option', {
                name: /Internal — Tenant KJP/,
            });

            expect(option).toHaveTextContent(
                'borrower_internal.tag {"code":"KJP"}',
            );
            expect(option).toHaveAttribute('data-search', 'Kapel JP');
            expect(
                screen.getByRole('option', { name: /^OMK/ }),
            ).not.toHaveTextContent('borrower_internal.tag');
        });

        it('galat tenant sasaran nonaktif tampil pada kolom Peminjam, bukan di kotak form', () => {
            inertia.errors = {
                borrower_id:
                    'Tenant tujuan Peminjam Internal ini sedang nonaktif.',
            };
            render(dialog({ options: withInternal }));

            const borrower = screen.getByLabelText('borrower');

            expect(borrower).toHaveAttribute('aria-invalid', 'true');
            expect(borrower.getAttribute('aria-describedby')).toContain(
                screen.getByText(
                    'Tenant tujuan Peminjam Internal ini sedang nonaktif.',
                ).id,
            );
            expect(screen.queryByRole('alert')).toBeNull();
        });
    });
});

describe('AssetLoanTrigger', () => {
    const trigger = (
        props: Partial<React.ComponentProps<typeof AssetLoanTrigger>> = {},
    ) => (
        <AssetLoanTrigger
            allowed
            blockedReason={null}
            currentLoan={null}
            canReturn
            asset={asset}
            options={options}
            {...props}
        />
    );

    it('tidak dirender tanpa wewenang dan tanpa peminjaman berjalan', () => {
        const { container } = render(trigger({ allowed: false }));

        expect(container).toBeEmptyDOMElement();
    });

    it('membuka dialog Pinjamkan saat diklik', () => {
        render(trigger());

        expect(screen.queryByRole('dialog')).toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'asset_loan.trigger' }),
        );

        expect(screen.getByRole('dialog')).toBeInTheDocument();
    });

    it('terhalang: aria-disabled, alasan terlihat dan terhubung, klik tidak membuka dialog', () => {
        render(
            trigger({
                blockedReason: 'Aset ini sudah tercatat sedang dipinjam.',
                options: null,
            }),
        );

        const button = screen.getByRole('button', {
            name: 'asset_loan.trigger',
        });

        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button.getAttribute('aria-describedby')).toBe(
            screen.getByText('Aset ini sudah tercatat sedang dipinjam.').id,
        );

        fireEvent.click(button);

        expect(screen.queryByRole('dialog')).toBeNull();
        // Keadaan macet: tidak ada jalan pemulihan lewat tombol Kembalikan.
        expect(
            screen.queryByRole('button', { name: 'asset_loan.return_trigger' }),
        ).toBeNull();
    });

    it('peminjaman berjalan: panel ringkas dan Catat Pengembalian, tanpa Pinjamkan', () => {
        render(trigger({ currentLoan }));

        expect(
            screen.queryByRole('button', { name: 'asset_loan.trigger' }),
        ).toBeNull();

        const panel = screen.getByRole('region', {
            name: 'asset_loan.current.title',
        });

        expect(within(panel).getByText('Komunitas Lansia')).toBeInTheDocument();
        expect(within(panel).getByText('Paroki Barat')).toBeInTheDocument();
        expect(within(panel).getByText('1 Oktober 2026')).toBeInTheDocument();
        expect(within(panel).getByText('5 Oktober 2026')).toBeInTheDocument();
        expect(within(panel).getByText('Untuk misa')).toBeInTheDocument();
        // Angka hari dari server, chip varian terlambat.
        expect(
            within(panel).getByText('asset_loan.state.overdue_days {"days":6}'),
        ).toBeInTheDocument();
        expect(panel.querySelector('[data-variant="overdue"]')).not.toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'asset_loan.return_trigger' }),
        );

        expect(screen.getByRole('dialog')).toBeInTheDocument();
    });

    it('peminjaman berjalan ke Peminjam Internal menampilkan penanda teks tanpa garis tepi', () => {
        render(
            trigger({
                currentLoan: {
                    ...currentLoan,
                    borrower: {
                        ...currentLoan.borrower,
                        internal_tenant: { code: 'KJP' },
                    },
                },
            }),
        );

        const tag = screen.getByText('borrower_internal.tag {"code":"KJP"}');

        expect(tag).toHaveAttribute('data-internal-borrower', 'KJP');
        expect(tag.className).not.toMatch(/border|bg-/);
    });

    it('peminjaman berjalan tanpa wewenang kembali: hanya panel', () => {
        render(trigger({ allowed: false, canReturn: false, currentLoan }));

        expect(
            screen.getByRole('region', { name: 'asset_loan.current.title' }),
        ).toBeInTheDocument();
        expect(screen.queryByRole('button')).toBeNull();
    });

    it('peminjaman berjalan belum terlambat menampilkan sisa hari', () => {
        render(
            trigger({
                currentLoan: {
                    ...currentLoan,
                    state: 'running',
                    days_overdue: null,
                    days_remaining: 3,
                },
            }),
        );

        expect(
            screen.getByText('asset_loan.state.remaining {"days":3}'),
        ).toBeInTheDocument();
        expect(document.querySelector('[data-variant="overdue"]')).toBeNull();
    });
});
