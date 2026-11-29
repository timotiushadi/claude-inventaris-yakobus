import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { AnchorHTMLAttributes, ReactNode } from 'react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';
import { PoConfirmationCloseDialog } from './po-confirmation-close-dialog';
import { PoHeaderActions } from './po-header-actions';
import type { PoClosingSchedules, PoDetailOrder } from './types';

/**
 * Checkpoint 6.11e, SV1 sampai SV6: kotak "Perbarui jadwal aset PO ini" di dialog Unggah Draft Konfirmasi. Dibuktikan: kapan
 * kotak dirender, badan POST persis tanpa dan dengan centang, peta DIBEKUKAN saat dibuka, ringkasan beserta alasan, pembekuan
 * ulang sesudah kirim yang gagal, dan prop yang sama di cabang ponsel maupun desktop.
 */
type Options = {
    onStart?: () => void;
    onSuccess?: (page: { props: unknown }) => void;
    onFinish?: () => void;
};
type PostCall = { options: Options; payload: Record<string, unknown> };

const env = vi.hoisted(() => ({
    mobile: false,
    errors: {} as Record<string, string>,
    transformer: null as ((data: never) => Record<string, unknown>) | null,
    calls: [] as unknown[],
}));

vi.mock('@/hooks/use-mobile-shell', () => ({
    useIsMobileShell: () => env.mobile,
}));

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        Link: ({
            href,
            children,
            ...rest
        }: {
            href: string | { url: string };
            children: ReactNode;
        } & Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href'>) => (
            <a href={typeof href === 'string' ? href : href.url} {...rest}>
                {children}
            </a>
        ),
        useForm: (initial: Record<string, unknown>) => {
            const [data, setState] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: unknown) =>
                    setState((current) => ({ ...current, [key]: value })),
                errors: env.errors,
                processing: false,
                progress: null,
                transform: (
                    callback: (data: never) => Record<string, unknown>,
                ) => {
                    env.transformer = callback;
                },
                post: (_url: string, options: Options) => {
                    options.onStart?.();
                    env.calls.push({
                        options,
                        payload: env.transformer
                            ? env.transformer(data as never)
                            : data,
                    });
                },
            };
        },
    };
});

vi.mock('@/lib/translations', () => ({
    useTranslation: () => (key: string, replacements?: object) =>
        replacements ? `${key} ${JSON.stringify(replacements)}` : key,
}));

// Popper Radix membutuhkan ResizeObserver, yang tidak ada di jsdom.
beforeAll(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

beforeEach(() => {
    env.mobile = false;
    env.errors = {};
    env.transformer = null;
    env.calls = [];
});

afterEach(() => cleanup());

const KEY = 'purchase_order.confirmation.upload.schedules';
const UPDATE = `${KEY}.update`;

const calls = () => env.calls as PostCall[];

const schedules = (due = '2026-12-10'): PoClosingSchedules => ({
    advance_count: 1,
    items: [
        {
            asset_id: 'a1',
            asset_number: 'SY-0102-001',
            name: 'AC Aula',
            next_due_at: due,
            outcome: 'advance',
            skip_reason: null,
        },
        {
            asset_id: 'a2',
            asset_number: 'SY-0102-002',
            name: 'Genset',
            next_due_at: '2027-01-05',
            outcome: 'skip',
            skip_reason: 'unrepairable',
        },
        {
            asset_id: 'a3',
            asset_number: 'SY-0102-003',
            name: 'Pompa',
            next_due_at: null,
            outcome: 'skip',
            skip_reason: 'no_active_schedule',
        },
    ],
});

const order = (status = 'selesai') => ({
    id: 'po1',
    po_number: 'SY/PO/R/0001/2026',
    revision: 6,
    status,
    pending_proposal_count: null,
});

const dialog = (
    value: PoClosingSchedules | null,
    onOpenChange: (open: boolean) => void = vi.fn(),
    status = 'selesai',
) => (
    <PoConfirmationCloseDialog
        open
        onOpenChange={onOpenChange}
        order={order(status)}
        limits={{ max_kb: 10240, extensions: ['pdf'] }}
        schedules={value}
    />
);

const updateBox = () =>
    screen.queryByRole('checkbox', { name: UPDATE }) as HTMLInputElement | null;
const file = new File(['x'], 'konfirmasi.pdf', { type: 'application/pdf' });

/** Pilih berkas dan centang "scan ini benar", lalu kirim. */
const send = () => {
    fireEvent.change(
        screen.getByLabelText('purchase_order.confirmation.upload.file_label'),
        { target: { files: [file] } },
    );
    const confirm = screen.getByRole('checkbox', {
        name: /confirm_scan/,
    }) as HTMLInputElement;

    if (!confirm.checked) {
        fireEvent.click(confirm);
    }

    fireEvent.click(
        screen.getByRole('button', {
            name: 'purchase_order.confirmation.upload.submit',
        }),
    );
};

describe('SV1: kapan kotak dirender', () => {
    it('tidak ada bila prop null atau tidak ada aset yang akan dimajukan', () => {
        const nothing: PoClosingSchedules = {
            advance_count: 0,
            items: schedules().items.slice(1),
        };

        for (const value of [null, nothing]) {
            const view = render(dialog(value));

            expect(updateBox()).toBeNull();
            expect(screen.getByRole('dialog')).not.toHaveTextContent(KEY);
            view.unmount();
        }
    });
});

describe('SV2 dan SV3: badan POST', () => {
    it('tidak dicentang bawaan; badan persis {confirmation_scan, expected_revision}', () => {
        render(dialog(schedules()));

        expect(updateBox()).not.toBeChecked();
        send();

        expect(calls()[0].payload).toStrictEqual({
            confirmation_scan: file,
            expected_revision: 6,
        });
    });

    it('dicentang: peta berisi aset yang dimajukan saja, dengan tenggat yang DIBEKUKAN walau prop berubah sebelum kirim', () => {
        const view = render(dialog(schedules('2026-12-10')));

        fireEvent.click(updateBox() as HTMLInputElement);
        view.rerender(dialog(schedules('2026-12-31')));
        send();

        expect(calls()[0].payload).toStrictEqual({
            confirmation_scan: file,
            expected_revision: 6,
            update_schedules: '1',
            expected_schedules: { a1: '2026-12-10' },
        });
    });
});

describe('SV4: ringkasan dan alasan', () => {
    it('menyebut jumlah dimajukan dan dilewati, tenggat sekarang, dan alasan tiap aset dilewati', () => {
        render(dialog(schedules()));
        const content = screen.getByRole('dialog');

        expect(content).toHaveTextContent(
            `${KEY}.summary {"advance":1,"skip":2}`,
        );
        const rows = screen
            .getAllByRole('listitem')
            .map((li) => li.textContent);

        expect(rows).toHaveLength(3);
        expect(rows[0]).toContain('SY-0102-001 AC Aula');
        expect(rows[0]).toContain(`${KEY}.current_due`);
        expect(rows[0]).toContain('2026');
        expect(rows[1]).toContain(`${KEY}.skip_unrepairable`);
        expect(rows[1]).not.toContain(`${KEY}.current_due`);
        expect(rows[2]).toContain(`${KEY}.skip_no_active_schedule`);
    });
});

describe('SV5: konflik, dialog tetap terbuka dan keadaan baru disetujui ulang', () => {
    it('sesudah kirim yang gagal dengan prop berubah: centang kosong, catatan tampil, kiriman berikut membawa nilai baru', () => {
        const onOpenChange = vi.fn();
        const view = render(dialog(schedules('2026-12-10'), onOpenChange));

        fireEvent.click(updateBox() as HTMLInputElement);
        send();

        // Konflik 302 + toast: halaman yang sama (status tetap), prop jadwal baru.
        view.rerender(dialog(schedules('2026-12-31'), onOpenChange));
        calls()[0].options.onSuccess?.({
            props: { purchase_order: { status: 'selesai' } },
        });
        calls()[0].options.onFinish?.();
        view.rerender(dialog(schedules('2026-12-31'), onOpenChange));

        expect(onOpenChange).not.toHaveBeenCalled();
        expect(updateBox()).not.toBeChecked();
        expect(screen.getByRole('status')).toHaveTextContent(`${KEY}.changed`);

        fireEvent.click(updateBox() as HTMLInputElement);
        expect(calls()).toHaveLength(1);
        send();

        expect(calls()[1].payload.expected_schedules).toStrictEqual({
            a1: '2026-12-31',
        });
    });

    it('keadaan baru tanpa aset yang dapat dimajukan (atau null): catatan lain, tanpa kotak, kiriman tanpa peta', () => {
        const nothing: PoClosingSchedules = {
            advance_count: 0,
            items: schedules().items.slice(1),
        };

        for (const next of [nothing, null]) {
            env.calls = [];
            const view = render(dialog(schedules()));

            fireEvent.click(updateBox() as HTMLInputElement);
            send();
            calls()[0].options.onFinish?.();
            view.rerender(dialog(next));

            expect(updateBox()).toBeNull();
            expect(screen.getByRole('status').textContent).toBe(
                `${KEY}.changed_none`,
            );

            send();
            expect(calls()[1].payload).toStrictEqual({
                confirmation_scan: file,
                expected_revision: 6,
            });
            view.unmount();
        }
    });

    it('kirim gagal tanpa perubahan jadwal: centang bertahan dan tanpa catatan', () => {
        const view = render(dialog(schedules()));

        fireEvent.click(updateBox() as HTMLInputElement);
        send();
        calls()[0].options.onFinish?.();
        view.rerender(dialog(schedules()));

        expect(updateBox()).toBeChecked();
        expect(screen.queryByRole('status')).toBeNull();
    });

    it('galat schedules dari server tampil di kotak galat', () => {
        env.errors = { schedules: 'Data jadwal tidak sah uji.' };
        render(dialog(schedules()));

        expect(screen.getByRole('dialog')).toHaveTextContent(
            'Data jadwal tidak sah uji.',
        );
    });
});

describe('SV6: cabang desktop dan ponsel meneruskan prop yang sama', () => {
    const detail: PoDetailOrder = {
        id: 'po1',
        po_number: 'SY/PO/R/0001/2026',
        po_type: 'rutin',
        status: 'selesai',
        revision: 6,
        mitra: { name: 'CV Teknik Jaya' },
        subject: null,
        planned_start_date: null,
        planned_end_date: null,
        problem_description: null,
        note: null,
        has_offer: false,
        has_signed_scan: false,
        has_confirmation_scan: false,
        issued_at: null,
        total_value: '1500000.00',
        created_at: '2026-10-15T03:00:00+00:00',
    };
    const header = () => (
        <PoHeaderActions
            order={detail}
            assetCount={3}
            can={{
                update_draft: false,
                view_asset: true,
                issue: false,
                cancel: false,
                print: false,
                view_documents: true,
                manage_work_sessions: false,
                view_status_proposals: false,
                view_crosscheck: false,
                complete: false,
                issue_confirmation: false,
                upload_confirmation: true,
                print_confirmation: false,
            }}
            updateDraftBlockedReason={null}
            issueBlockedReason={null}
            issueLimits={null}
            openWorkSession={null}
            pendingProposalCount={null}
            completeBlockedReason={null}
            confirmationLimits={{ max_kb: 10240, extensions: ['pdf'] }}
            closingSchedules={schedules()}
        />
    );
    const UPLOAD = 'purchase_order.confirmation.upload.trigger';

    it('desktop: tombol Unggah membuka dialog berisi kotak jadwal', () => {
        render(header());
        fireEvent.click(screen.getByRole('button', { name: UPLOAD }));

        expect(updateBox()).not.toBeNull();
        expect(screen.getAllByRole('listitem')).toHaveLength(3);
    });

    it('ponsel: butir menu Aksi membuka dialog yang sama', async () => {
        env.mobile = true;
        render(header());
        fireEvent.keyDown(
            screen.getByRole('button', {
                name: 'purchase_order.detail.actions.trigger',
            }),
            { key: 'Enter' },
        );
        fireEvent.keyDown(
            await screen.findByRole('menuitem', { name: UPLOAD }),
            { key: 'Enter' },
        );

        await screen.findByRole('dialog');
        expect(updateBox()).not.toBeNull();
        expect(screen.getAllByRole('listitem')).toHaveLength(3);
    });
});
