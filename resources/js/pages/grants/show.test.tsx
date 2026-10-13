import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { GrantTransfer } from '@/components/grants/types';
import GrantPrint from './print';
import GrantShow from './show';

const inertia = vi.hoisted(() => ({
    posts: [] as { url: string; data: unknown; options: unknown }[],
    errors: {} as Record<string, string>,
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
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: inertia.errors,
                processing: false,
                post: (url: string, options: unknown) => {
                    inertia.posts.push({ url, data, options });
                },
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

afterEach(() => {
    inertia.posts = [];
    inertia.errors = {};
});

const transfer = (overrides: Partial<GrantTransfer> = {}): GrantTransfer => ({
    id: 'g1',
    transfer_number: 'SY-BP-2026-0001',
    status: 'diajukan',
    awaiting_ba: true,
    ba_status: 'draft',
    ba_number: null,
    has_document: false,
    cancel_reason: null,
    asset_number: 'SY-070-000015-2026',
    item_description: 'Kursi Lipat',
    from_room_text: '0102 · Aula',
    to_asset_number: null,
    target: { code: 'JP', name: 'Kapel John Paul' },
    asset_href: '/assets/a1',
    steps: [
        {
            step: 'diajukan',
            occurred_at: '2026-10-12T03:00:00+00:00',
            actor: 'Petugas Satu',
        },
    ],
    valuation: null,
    ...overrides,
});

const props = (
    overrides: Partial<ComponentProps<typeof GrantShow>> = {},
): ComponentProps<typeof GrantShow> => ({
    transfer: transfer(),
    signers: [
        { key: 'inventory', label: 'Inventaris' },
        { key: 'sarpras', label: 'Sie Sarpras' },
        { key: 'parish_priest', label: 'Romo Kepala Paroki' },
    ],
    can: { upload: true, cancel: true, print: true },
    document_href: null,
    max_kb: 10240,
    accepted_extensions: ['pdf', 'jpg', 'jpeg', 'png'],
    ...overrides,
});

describe('SCR-F12 BA Hibah: pratinjau', () => {
    it('menampilkan data Buku dan tiga kolom tanda tangan; tenant tujuan bukan penandatangan', () => {
        render(<GrantShow {...props()} />);

        const sheet = document.querySelector(
            '[data-grant-sheet]',
        ) as HTMLElement;
        expect(sheet).toHaveTextContent('SY-BP-2026-0001');
        expect(sheet).toHaveTextContent('SY-070-000015-2026');
        expect(sheet).toHaveTextContent('0102 · Aula');
        expect(sheet).toHaveTextContent('JP · Kapel John Paul');
        const signers = sheet.querySelectorAll('[data-signer]');
        expect(
            Array.from(signers).map((li) => li.getAttribute('data-signer')),
        ).toEqual(['inventory', 'sarpras', 'parish_priest']);
        expect(signers[2]).toHaveTextContent('Romo Kepala Paroki');
        expect(sheet).toHaveTextContent(
            'grant_document.signers.target_not_signer',
        );
    });

    it('linimasa langkah hanya dibaca: tanpa tombol ubah', () => {
        render(
            <GrantShow
                {...props({
                    can: { upload: false, cancel: false, print: false },
                })}
            />,
        );

        const steps = screen.getByRole('region', {
            name: 'grant_document.steps.title',
        });
        expect(within(steps).getAllByRole('listitem')).toHaveLength(1);
        expect(within(steps).queryAllByRole('button')).toHaveLength(0);
    });

    it('tautan Cetak ke halaman cetak hanya bila can.print', () => {
        const { unmount } = render(<GrantShow {...props()} />);
        expect(
            screen.getByRole('link', { name: 'grant_document.print.open' }),
        ).toHaveAttribute('href', '/grants/g1/print');
        unmount();

        render(
            <GrantShow
                {...props({
                    can: { upload: false, cancel: false, print: false },
                })}
            />,
        );
        expect(screen.queryByText('grant_document.print.open')).toBeNull();
    });
});

describe('SCR-F12 BA Hibah: unggah BA final (ST-P5)', () => {
    it('tanpa can.upload blok unggah tidak ada di DOM (bukan nonaktif)', () => {
        render(
            <GrantShow
                {...props({
                    can: { upload: false, cancel: false, print: true },
                })}
            />,
        );

        expect(screen.queryByText('grant_document.upload.title')).toBeNull();
        expect(document.querySelector('input[type="file"]')).toBeNull();
        expect(screen.queryByText('grant_document.upload.submit')).toBeNull();
    });

    it('dengan can.upload selama Diajukan: nomor BA, berkas, batas ukuran, dan penegasan', () => {
        render(<GrantShow {...props()} />);

        expect(
            screen.getByLabelText('grant_document.upload.ba_number'),
        ).toBeInTheDocument();
        const file = document.querySelector(
            'input[type="file"]',
        ) as HTMLInputElement;
        expect(file).toHaveAttribute('accept', '.pdf,.jpg,.jpeg,.png');
        expect(
            screen.getByText('grant_document.upload.document_hint {"size":10}'),
        ).toBeInTheDocument();
        expect(screen.getByText('grant_document.upload.warning')).toHaveClass(
            'bg-surface',
        );
        expect(
            screen.getByRole('button', {
                name: 'grant_document.upload.submit',
            }),
        ).toBeDisabled();
    });

    it('mengirim nomor BA dan berkas sebagai form data ke rute unggah', () => {
        render(<GrantShow {...props()} />);

        fireEvent.change(
            screen.getByLabelText('grant_document.upload.ba_number'),
            {
                target: { value: ' BA/012/2026 ' },
            },
        );
        const file = new File(['x'], 'ba.pdf', { type: 'application/pdf' });
        fireEvent.change(
            document.querySelector('input[type="file"]') as HTMLInputElement,
            {
                target: { files: [file] },
            },
        );
        fireEvent.click(
            screen.getByRole('button', {
                name: 'grant_document.upload.submit',
            }),
        );

        expect(inertia.posts).toHaveLength(1);
        expect(inertia.posts[0].url).toBe('/grants/g1/document');
        expect(inertia.posts[0].options).toMatchObject({ forceFormData: true });
        expect(inertia.posts[0].data).toMatchObject({ document: file });
    });

    it('galat per kolom ba_number dan document tampil pada kolomnya', () => {
        inertia.errors = {
            ba_number: 'Nomor BA wajib diisi.',
            document: 'Berkas BA harus PDF.',
        };
        render(<GrantShow {...props()} />);

        expect(
            screen.getByLabelText('grant_document.upload.ba_number'),
        ).toHaveAttribute('aria-invalid', 'true');
        expect(document.querySelector('input[type="file"]')).toHaveAttribute(
            'aria-invalid',
            'true',
        );
        expect(screen.getByText('Nomor BA wajib diisi.')).toBeInTheDocument();
        expect(screen.getByText('Berkas BA harus PDF.')).toBeInTheDocument();
    });

    it('galat tingkat aset (konflik/larangan) masuk kotak galat form', () => {
        inertia.errors = { asset: 'Aset sedang dipinjam.' };
        render(<GrantShow {...props()} />);

        expect(screen.getByRole('alert')).toHaveTextContent(
            'Aset sedang dipinjam.',
        );
    });

    it('setelah Ditutup di Asal blok unggah hilang walau can.upload; tautan berkas BA muncul', () => {
        render(
            <GrantShow
                {...props({
                    transfer: transfer({
                        status: 'ditutup_di_asal',
                        awaiting_ba: false,
                        ba_status: 'final',
                        ba_number: 'BA/1',
                        has_document: true,
                    }),
                    document_href: '/grants/g1/document/file',
                })}
            />,
        );

        expect(screen.queryByText('grant_document.upload.title')).toBeNull();
        expect(screen.queryByText('grant_document.cancel.trigger')).toBeNull();
        expect(
            screen.getByRole('link', { name: 'grant_document.file.link' }),
        ).toHaveAttribute('href', '/grants/g1/document/file');
        expect(
            screen.getByText('grant_document.state.ditutup_di_asal'),
        ).toBeInTheDocument();
    });
});

describe('SCR-F12 BA Hibah: batal', () => {
    it('tombol Batalkan hanya bila can.cancel dan Diajukan', () => {
        const { unmount } = render(<GrantShow {...props()} />);
        expect(
            screen.getByRole('button', {
                name: 'grant_document.cancel.trigger',
            }),
        ).toBeInTheDocument();
        unmount();

        render(
            <GrantShow
                {...props({
                    can: { upload: true, cancel: false, print: true },
                })}
            />,
        );
        expect(screen.queryByText('grant_document.cancel.trigger')).toBeNull();
    });

    it('dialog: alasan wajib, nomor dibekukan di judul, dan kirim ke rute batal', () => {
        render(<GrantShow {...props()} />);

        fireEvent.click(
            screen.getByRole('button', {
                name: 'grant_document.cancel.trigger',
            }),
        );
        const dialog = screen.getByRole('dialog');
        expect(dialog).toHaveTextContent(
            'grant_document.cancel.title {"number":"SY-BP-2026-0001"}',
        );

        const confirm = within(dialog).getByRole('button', {
            name: 'grant_document.cancel.confirm',
        });
        expect(confirm).toBeDisabled();

        fireEvent.change(
            within(dialog).getByLabelText('grant_document.cancel.reason'),
            {
                target: { value: 'Salah pilih aset' },
            },
        );
        fireEvent.click(confirm);

        expect(inertia.posts).toHaveLength(1);
        expect(inertia.posts[0].url).toBe('/grants/g1/cancellation');
        expect(inertia.posts[0].data).toEqual({
            cancel_reason: 'Salah pilih aset',
        });
    });

    it('nomor dan id dibekukan saat dialog dibuka walau prop berganti', () => {
        const { rerender } = render(<GrantShow {...props()} />);

        fireEvent.click(
            screen.getByRole('button', {
                name: 'grant_document.cancel.trigger',
            }),
        );

        rerender(
            <GrantShow
                {...props({
                    transfer: transfer({
                        id: 'g2',
                        transfer_number: 'SY-BP-2026-0002',
                    }),
                })}
            />,
        );

        const dialog = screen.getByRole('dialog');
        expect(dialog).toHaveTextContent(
            'grant_document.cancel.title {"number":"SY-BP-2026-0001"}',
        );
        expect(dialog).not.toHaveTextContent('SY-BP-2026-0002');

        fireEvent.change(
            within(dialog).getByLabelText('grant_document.cancel.reason'),
            { target: { value: 'Salah pilih aset' } },
        );
        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'grant_document.cancel.confirm',
            }),
        );

        expect(inertia.posts[0].url).toBe('/grants/g1/cancellation');
    });

    it('galat cancel_reason tampil pada kolomnya di dalam dialog', () => {
        inertia.errors = { cancel_reason: 'Alasan pembatalan wajib diisi.' };
        render(<GrantShow {...props()} />);

        fireEvent.click(
            screen.getByRole('button', {
                name: 'grant_document.cancel.trigger',
            }),
        );
        const dialog = screen.getByRole('dialog');
        expect(
            within(dialog).getByLabelText('grant_document.cancel.reason'),
        ).toHaveAttribute('aria-invalid', 'true');
        expect(
            within(dialog).getByText('Alasan pembatalan wajib diisi.'),
        ).toBeInTheDocument();
    });
});

describe('SCR-F12 BA Hibah: keadaan akhir', () => {
    it('Dibatalkan: judul, alasan, tanpa unggah dan tanpa batal', () => {
        render(
            <GrantShow
                {...props({
                    transfer: transfer({
                        status: 'dibatalkan',
                        awaiting_ba: false,
                        cancel_reason: 'Salah pilih aset',
                    }),
                })}
            />,
        );

        expect(
            screen.getByText('grant_document.state.dibatalkan_title'),
        ).toBeInTheDocument();
        expect(
            screen.getByText(
                'grant_document.state.dibatalkan {"reason":"Salah pilih aset"}',
            ),
        ).toBeInTheDocument();
        expect(screen.queryByText('grant_document.upload.title')).toBeNull();
        expect(screen.queryByText('grant_document.cancel.trigger')).toBeNull();
    });

    it('Selesai: nomor aset di tujuan tampil sebagai teks', () => {
        render(
            <GrantShow
                {...props({
                    transfer: transfer({
                        status: 'selesai',
                        awaiting_ba: false,
                        to_asset_number: 'KJP-070-000009-2026',
                    }),
                })}
            />,
        );

        expect(
            screen.getByText('grant_document.state.selesai'),
        ).toBeInTheDocument();
        const number = screen.getAllByText('KJP-070-000009-2026')[0];
        expect(number.closest('a')).toBeNull();
    });

    it('potret nilai tampil bila ada', () => {
        render(
            <GrantShow
                {...props({
                    transfer: transfer({
                        status: 'ditutup_di_asal',
                        awaiting_ba: false,
                        valuation: {
                            purchase_price: '1000000.00',
                            other_costs: '0.00',
                            acquisition_value: '1000000.00',
                            acquired_day: 15,
                            acquired_month: 3,
                            acquired_year: 2024,
                            useful_life_years: 5,
                            tax_group: 'I',
                            book_value_accounting: '800000.00',
                            book_value_tax: null,
                        },
                    }),
                })}
            />,
        );

        const valuation = screen.getByRole('region', {
            name: 'grant_document.valuation.title',
        });
        expect(valuation).toHaveTextContent('Rp 1.000.000');
        expect(valuation).toHaveTextContent('Rp 800.000');
        expect(valuation).toHaveTextContent(
            'grant_document.valuation.years {"count":5}',
        );
    });
});

describe('Halaman cetak BA Hibah', () => {
    it('hanya lembar BA dengan tombol Cetak yang memanggil window.print', () => {
        const print = vi.spyOn(window, 'print').mockImplementation(() => {});
        render(<GrantPrint {...props()} />);

        expect(document.querySelector('[data-grant-sheet]')).not.toBeNull();
        expect(document.querySelectorAll('[data-signer]')).toHaveLength(3);
        expect(screen.queryByText('grant_document.upload.title')).toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'grant_document.print.now' }),
        );
        expect(print).toHaveBeenCalledTimes(1);
        expect(
            screen.getByRole('link', { name: 'grant_document.print.back' }),
        ).toHaveAttribute('href', '/grants/g1');
        print.mockRestore();
    });

    it('CSS cetak menyembunyikan segala selain lembar', () => {
        render(<GrantPrint {...props()} />);

        const css = Array.from(document.querySelectorAll('style'))
            .map((style) => style.textContent)
            .join('');
        expect(css).toContain('@media print');
        expect(css).toContain('body * { visibility: hidden; }');
        expect(css).toContain('[data-grant-sheet]');
    });
});
