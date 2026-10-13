import { fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import GrantCreate from './create';

const inertia = vi.hoisted(() => ({
    posts: [] as { url: string; data: unknown }[],
    errors: {} as Record<string, string>,
    processing: false,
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
                processing: inertia.processing,
                post: (url: string) => {
                    inertia.posts.push({ url, data });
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
    inertia.processing = false;
});

const props = (
    overrides: Partial<ComponentProps<typeof GrantCreate>> = {},
): ComponentProps<typeof GrantCreate> => ({
    asset: {
        id: 'a1',
        asset_number: 'SY-070-000015-2026',
        name: 'Kursi Lipat',
        name_note: null,
        room: '0102 · Aula',
        status: 'Baik',
        acquisition_value: '1500000.00',
        book_value_accounting: '900000.00',
        book_value_tax: '800000.00',
    },
    grant_blocked_reason: null,
    target_tenants: [
        { id: 't-jp', code: 'JP', name: 'Kapel John Paul' },
        { id: 't-ag', code: 'AG', name: 'Stasi Agung' },
    ],
    defaults: { to_tenant_id: null },
    ...overrides,
});

const choose = (value: string) =>
    fireEvent.change(screen.getByLabelText('grant_create.target.label'), {
        target: { value },
    });

describe('SCR-F08 Hibah Antar Tenant', () => {
    it('menampilkan ringkasan aset baca-saja dan panel penegas bukan amber', () => {
        render(<GrantCreate {...props()} />);

        expect(screen.getByText('SY-070-000015-2026')).toBeInTheDocument();
        expect(screen.getByText('0102 · Aula')).toBeInTheDocument();
        expect(screen.getByText('Rp 1.500.000')).toBeInTheDocument();
        expect(screen.getByText('Rp 900.000')).toBeInTheDocument();

        const panel = screen.getByRole('region', {
            name: 'grant_create.notice.title',
        });
        expect(panel).toHaveClass('bg-surface');
        expect(panel.className).not.toMatch(/warning|amber/);
        for (const key of [
            'archive',
            'new_number',
            'signers',
            'not_copied',
            'still_free',
        ]) {
            expect(panel).toHaveTextContent(`grant_create.notice.${key}`);
        }
    });

    it('memilih tenant tujuan dengan select berlabel lalu mengirim ke rute simpan', () => {
        render(<GrantCreate {...props()} />);

        const button = screen.getByRole('button', {
            name: 'grant_create.submit',
        });
        expect(button).toBeDisabled();

        const select = screen.getByLabelText('grant_create.target.label');
        expect(
            Array.from((select as HTMLSelectElement).options).map(
                (option) => option.value,
            ),
        ).toEqual(['', 't-jp', 't-ag']);

        choose('t-jp');
        expect(button).toBeEnabled();
        fireEvent.click(button);

        expect(inertia.posts).toHaveLength(1);
        expect(inertia.posts[0].url).toBe('/assets/a1/grants');
        expect(inertia.posts[0].data).toEqual({ to_tenant_id: 't-jp' });
    });

    it('terhalang: alasan tampil, tombol aria-disabled dan tidak mengirim', () => {
        render(
            <GrantCreate
                {...props({ grant_blocked_reason: 'Aset sedang dipinjam.' })}
            />,
        );

        expect(screen.getByText('Aset sedang dipinjam.')).toBeInTheDocument();
        choose('t-jp');
        const button = screen.getByRole('button', {
            name: 'grant_create.submit',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button.getAttribute('aria-describedby')).not.toBeNull();

        fireEvent.click(button);
        expect(inertia.posts).toHaveLength(0);
    });

    it('menjaga kirim ganda: klik kedua sebelum selesai tidak mengirim lagi', () => {
        render(<GrantCreate {...props()} />);
        choose('t-jp');
        const form = screen
            .getByRole('button', { name: 'grant_create.submit' })
            .closest('form') as HTMLFormElement;

        fireEvent.submit(form);
        fireEvent.submit(form);

        expect(inertia.posts).toHaveLength(1);
    });

    it('galat to_tenant_id tampil pada kolomnya dan galat lain di kotak galat form', () => {
        inertia.errors = {
            to_tenant_id: 'Tenant tujuan tidak tersedia.',
            asset: 'Aset sedang dipinjam.',
        };
        render(<GrantCreate {...props()} />);

        const select = screen.getByLabelText('grant_create.target.label');
        expect(select).toHaveAttribute('aria-invalid', 'true');
        expect(
            screen.getAllByText('Tenant tujuan tidak tersedia.').length,
        ).toBeGreaterThan(0);
        expect(screen.getByRole('alert')).toHaveTextContent(
            'Aset sedang dipinjam.',
        );
    });

    it('tanpa tenant tujuan aktif: pesan, bukan select', () => {
        render(<GrantCreate {...props({ target_tenants: [] })} />);

        expect(
            screen.getByText('grant_create.target.none'),
        ).toBeInTheDocument();
        expect(screen.queryByLabelText('grant_create.target.label')).toBeNull();
        expect(
            screen.getByRole('button', { name: 'grant_create.submit' }),
        ).toBeDisabled();
    });
});
