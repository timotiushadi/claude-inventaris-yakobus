import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    jsonResponse,
    routerMock,
    sentJson,
    stubDialog,
    stubFetch,
} from '@/tests/portal';
import PortalWorkItem from './pages/portal/work-item';
import { portalUrls } from './portal-urls';

vi.mock('@inertiajs/react', async () =>
    (await import('@/tests/portal')).inertiaMock(),
);

const compress = vi.hoisted(() => ({
    fn: vi.fn(),
}));

vi.mock('@/lib/compress-image', () => ({
    compressImage: (...args: unknown[]) => compress.fn(...args),
}));

const NUMBER = 'SY-ELK-000001-2026';

function props(overrides: Record<string, unknown> = {}) {
    return {
        asset_number: NUMBER,
        name: 'Kipas',
        brand: 'Maspion',
        model: 'X1',
        room: 'R-01 · Aula',
        state: 'in_progress',
        started_at: '2026-11-12T03:00:00+00:00',
        finished_at: null,
        work_note: null,
        is_unrepairable: false,
        urgent_note: null,
        can: {
            start: false,
            upload_before: true,
            upload_after: true,
            finish: true,
            propose: true,
        },
        finish_blocked_reason: null,
        propose_blocked_reason: null,
        photos: { before: [], after: [] },
        limits: { max_per_kind: 10, min_per_kind_to_finish: 1, max_kb: 4096 },
        ...overrides,
    } as Parameters<typeof PortalWorkItem>[0];
}

let dialog: ReturnType<typeof stubDialog>;

beforeEach(() => {
    routerMock.reload.mockClear();
    routerMock.visit.mockClear();
    dialog = stubDialog();
    compress.fn.mockReset();
    compress.fn.mockImplementation(
        async () => new File(['kecil'], 'out.jpg', { type: 'image/jpeg' }),
    );
});

afterEach(() => {
    vi.unstubAllGlobals();
});

function fileInputs(container: HTMLElement): HTMLInputElement[] {
    return [
        ...container.querySelectorAll<HTMLInputElement>('input[type=file]'),
    ];
}

async function pick(input: HTMLInputElement, file: File) {
    await act(async () => {
        fireEvent.change(input, { target: { files: [file] } });
    });
}

const jpeg = () => new File(['asli'], 'IMG_1.heic', { type: 'image/heic' });

async function clickByName(name: string) {
    await act(async () => {
        fireEvent.click(screen.getByRole('button', { name }));
    });
}

describe('SCR-H04 belum dimulai', () => {
    it('C3g: Mulai mengirim POST ke jalur aset (di-encode), lalu memuat ulang tampilan sekali', async () => {
        const fetchMock = stubFetch(jsonResponse(200, { result: 'started' }));
        render(
            <PortalWorkItem
                {...props({
                    asset_number: 'X#1',
                    state: 'not_started',
                    started_at: null,
                    can: {
                        start: true,
                        upload_before: false,
                        upload_after: false,
                        finish: false,
                    },
                })}
            />,
        );

        await clickByName('«work_item.start»');

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(fetchMock.mock.calls[0][0]).toBe('/portal/aset/X%231/mulai');
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
    });

    it('C3h: 409 already_started: teks portal dan muat ulang; concurrency_retry: Coba lagi tanpa muat ulang', async () => {
        const startProps = props({
            state: 'not_started',
            started_at: null,
            can: {
                start: true,
                upload_before: false,
                upload_after: false,
                finish: false,
            },
        });
        stubFetch(
            jsonResponse(409, {
                reason: 'already_started',
                message: 'TEKS SERVER',
            }),
        );
        const first = render(<PortalWorkItem {...startProps} />);

        await clickByName('«work_item.start»');

        expect(
            screen.getByText('«reason.already_started»'),
        ).toBeInTheDocument();
        expect(first.container.textContent).not.toContain('TEKS SERVER');
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
        first.unmount();

        routerMock.reload.mockClear();
        const fetchMock = stubFetch(
            jsonResponse(409, { reason: 'concurrency_retry' }),
            jsonResponse(200, { result: 'started' }),
        );
        render(<PortalWorkItem {...startProps} />);
        await clickByName('«work_item.start»');

        expect(
            screen.getByText('«reason.concurrency_retry»'),
        ).toBeInTheDocument();
        expect(routerMock.reload).not.toHaveBeenCalled();

        await clickByName('«common.retry»');

        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
    });

    it('C7: dua klik Mulai dalam satu act menghasilkan satu permintaan', async () => {
        const fetchMock = stubFetch(jsonResponse(200, { result: 'started' }));
        render(
            <PortalWorkItem
                {...props({
                    state: 'not_started',
                    started_at: null,
                    can: {
                        start: true,
                        upload_before: false,
                        upload_after: false,
                        finish: false,
                    },
                })}
            />,
        );

        await act(async () => {
            const button = screen.getByRole('button', {
                name: '«work_item.start»',
            });
            button.click();
            button.click();
        });

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });
});

describe('SCR-H04 sedang dikerjakan: foto', () => {
    it('C3e: gambar kecil memakai url dari server apa adanya, malas; tanpa tombol hapus atau ganti; satu isian berkas per bagian', () => {
        const { container } = render(
            <PortalWorkItem
                {...props({
                    photos: {
                        before: [{ id: 'p1', url: '/x/foto-a' }],
                        after: [],
                    },
                })}
            />,
        );

        const image = container.querySelector('img') as HTMLImageElement;
        expect(image.getAttribute('src')).toBe('/x/foto-a');
        expect(image.getAttribute('loading')).toBe('lazy');
        const anchor = image.closest('a') as HTMLAnchorElement;
        expect(anchor.getAttribute('href')).toBe('/x/foto-a');
        expect(anchor).toHaveAttribute('target', '_blank');
        expect(anchor.getAttribute('rel')).toContain('noopener');

        expect(fileInputs(container)).toHaveLength(2);
        expect(
            screen.queryByRole('button', {
                name: /hapus|ganti|delete|remove/i,
            }),
        ).toBeNull();

        fireEvent.error(image);
        expect(screen.getByText('«photo.unavailable»')).toBeInTheDocument();
        expect(container.querySelector('img')).toBeNull();
    });

    it('C4b: accept persis JPEG/PNG/WebP, tanpa capture dan tanpa multiple', () => {
        const { container } = render(<PortalWorkItem {...props()} />);

        for (const input of fileInputs(container)) {
            expect(input.getAttribute('accept')).toBe(
                'image/jpeg,image/png,image/webp',
            );
            expect(input.hasAttribute('capture')).toBe(false);
            expect(input.multiple).toBe(false);
        }
    });

    it('C4a: foto dikecilkan dengan alwaysReencode lalu dikirim multipart (kind + hasil kompresi), muat ulang sekali', async () => {
        const fetchMock = stubFetch(
            jsonResponse(201, {
                result: 'stored',
                photo: { id: 'p', kind: 'before' },
            }),
        );
        const { container } = render(<PortalWorkItem {...props()} />);
        const original = jpeg();

        await pick(fileInputs(container)[0], original);

        expect(compress.fn).toHaveBeenCalledWith(original, {
            alwaysReencode: true,
        });
        expect(fetchMock.mock.calls[0][0]).toBe(`/portal/aset/${NUMBER}/foto`);
        const form = (fetchMock.mock.calls[0][1] as RequestInit)
            .body as FormData;
        expect(form).toBeInstanceOf(FormData);
        expect(form.get('kind')).toBe('before');
        const sent = form.get('photo') as File;
        expect(sent.name).toBe('out.jpg');
        expect(sent).not.toBe(original);
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
        expect(screen.getByText('«photo.saved»')).toBeInTheDocument();
    });

    it('bagian sesudah mengirim kind=after', async () => {
        const fetchMock = stubFetch(jsonResponse(201, { result: 'stored' }));
        const { container } = render(<PortalWorkItem {...props()} />);

        await pick(fileInputs(container)[1], jpeg());

        const form = (fetchMock.mock.calls[0][1] as RequestInit)
            .body as FormData;
        expect(form.get('kind')).toBe('after');
    });

    it('C4c: "mengecilkan" lalu "mengunggah"; kontrol tambah nonaktif selama proses', async () => {
        let finishCompress: (file: File) => void = () => undefined;
        compress.fn.mockImplementation(
            () =>
                new Promise<File>((done) => {
                    finishCompress = done;
                }),
        );
        let finishUpload: (response: Response) => void = () => undefined;
        stubFetch(
            () =>
                new Promise<Response>((done) => {
                    finishUpload = done;
                }),
        );
        const { container } = render(<PortalWorkItem {...props()} />);

        await pick(fileInputs(container)[0], jpeg());

        expect(screen.getByText('«photo.shrinking»')).toBeInTheDocument();
        expect(screen.queryByText('«photo.uploading»')).toBeNull();
        const labels = [...container.querySelectorAll('label[for]')];
        expect(
            fileInputs(container).filter(
                (input) => input.getAttribute('aria-disabled') === 'true',
            ),
        ).toHaveLength(1);
        expect(
            labels.filter(
                (label) => label.getAttribute('aria-disabled') === 'true',
            ),
        ).toHaveLength(1);

        await act(async () => {
            finishCompress(new File(['k'], 'out.jpg', { type: 'image/jpeg' }));
        });

        expect(screen.getByText('«photo.uploading»')).toBeInTheDocument();
        expect(screen.queryByText('«photo.shrinking»')).toBeNull();

        await act(async () => {
            finishUpload(jsonResponse(201, { result: 'stored' }));
        });

        expect(screen.queryByText('«photo.uploading»')).toBeNull();
    });

    it.each([
        [
            'HEIC (422 invalid)',
            () =>
                jsonResponse(422, {
                    reason: 'invalid',
                    errors: { photo: ['photo_heic'] },
                    message: 'TEKS SERVER',
                }),
            '«field_error.photo_heic»',
            0,
        ],
        [
            'terlalu besar (413)',
            () =>
                jsonResponse(413, {
                    reason: 'photo_too_large',
                    message: 'TEKS SERVER',
                }),
            '«reason.photo_too_large»',
            0,
        ],
        [
            'terlalu besar (422 galat isian)',
            () =>
                jsonResponse(422, {
                    reason: 'invalid',
                    errors: { photo: ['photo_too_large'] },
                    message: 'TEKS SERVER',
                }),
            '«field_error.photo_too_large»',
            0,
        ],
        [
            'batas jumlah (409)',
            () =>
                jsonResponse(409, {
                    reason: 'photo_limit',
                    message: 'TEKS SERVER',
                }),
            'BATAS 10',
            1,
        ],
    ])(
        'C4d: %s ditampilkan dari teks portal, bukan teks server',
        async (_label, response, text, reloads) => {
            stubFetch(response());
            const { container } = render(<PortalWorkItem {...props()} />);

            await pick(fileInputs(container)[0], jpeg());

            expect(screen.getAllByText(text).length).toBeGreaterThan(0);
            expect(container.textContent).not.toContain('TEKS SERVER');
            expect(routerMock.reload).toHaveBeenCalledTimes(reloads);
        },
    );

    it('C7: dua pemilihan berkas dalam satu act menghasilkan satu kompresi dan satu unggahan', async () => {
        const fetchMock = stubFetch(jsonResponse(201, { result: 'stored' }));
        const { container } = render(<PortalWorkItem {...props()} />);
        const input = fileInputs(container)[0];
        const file = jpeg();

        await act(async () => {
            fireEvent.change(input, { target: { files: [file] } });
            fireEvent.change(input, { target: { files: [file] } });
        });

        expect(compress.fn).toHaveBeenCalledTimes(1);
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('C3b: kuota penuh: tombol nonaktif beralasan memuat batas dari server (7, bukan 10)', () => {
        const { container } = render(
            <PortalWorkItem
                {...props({
                    can: {
                        start: false,
                        upload_before: true,
                        upload_after: false,
                        finish: true,
                    },
                    limits: {
                        max_per_kind: 7,
                        min_per_kind_to_finish: 1,
                        max_kb: 4096,
                    },
                })}
            />,
        );

        const blocked = screen.getByRole('button', { name: '«photo.add»' });
        expect(blocked).toHaveAttribute('aria-disabled', 'true');
        expect(blocked).toHaveAccessibleDescription('BATAS 7');
        expect(fileInputs(container)).toHaveLength(1);
    });
});

describe('SCR-H04 sedang dikerjakan: Selesai', () => {
    it('C3a: foto kurang: Selesai aria-disabled, alasan memuat jumlah minimum dari server (2, bukan 1); klik tidak membuka dialog', async () => {
        const fetchMock = stubFetch(jsonResponse(200, { result: 'finished' }));
        render(
            <PortalWorkItem
                {...props({
                    photos: {
                        before: [{ id: 'p1', url: '/x/a' }],
                        after: [],
                    },
                    can: {
                        start: false,
                        upload_before: true,
                        upload_after: true,
                        finish: false,
                    },
                    finish_blocked_reason: 'photos_incomplete',
                    limits: {
                        max_per_kind: 10,
                        min_per_kind_to_finish: 2,
                        max_kb: 4096,
                    },
                })}
            />,
        );

        const button = screen.getByRole('button', {
            name: '«work_item.finish»',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        expect(button).not.toBeDisabled();
        expect(button).toHaveAccessibleDescription('FOTOMIN 2');

        await clickByName('«work_item.finish»');

        expect(dialog.showModal).not.toHaveBeenCalled();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    async function fillAndFinish() {
        fireEvent.change(screen.getByLabelText('«work_item.work_note_label»'), {
            target: { value: 'Sudah diganti' },
        });
    }

    it('C3c: dicentang: catatan URGENT muncul dan wajib; badan JSON memuat bool asli dan catatannya', async () => {
        const fetchMock = stubFetch(jsonResponse(200, { result: 'finished' }));
        render(<PortalWorkItem {...props()} />);

        expect(
            screen.queryByLabelText('«work_item.urgent_note_label»'),
        ).toBeNull();
        fireEvent.click(
            screen.getByLabelText('«work_item.unrepairable_label»'),
        );
        const urgent = screen.getByLabelText('«work_item.urgent_note_label»');
        expect(urgent).toHaveAttribute('aria-required', 'true');
        fireEvent.change(urgent, { target: { value: 'Segera ganti unit' } });
        await fillAndFinish();

        await clickByName('«work_item.finish»');
        await clickByName('«work_item.finish_confirm»');

        const body = sentJson(fetchMock) as Record<string, unknown>;
        expect(fetchMock.mock.calls[0][0]).toBe(
            `/portal/aset/${NUMBER}/selesai`,
        );
        expect(body).toEqual({
            work_note: 'Sudah diganti',
            is_unrepairable: true,
            urgent_note: 'Segera ganti unit',
        });
        expect(body.is_unrepairable).toBe(true);
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
    });

    it('C3d: tidak dicentang padahal catatan URGENT pernah diisi: urgent_note null', async () => {
        const fetchMock = stubFetch(jsonResponse(200, { result: 'finished' }));
        render(<PortalWorkItem {...props()} />);

        const checkbox = screen.getByLabelText(
            '«work_item.unrepairable_label»',
        );
        fireEvent.click(checkbox);
        fireEvent.change(
            screen.getByLabelText('«work_item.urgent_note_label»'),
            {
                target: { value: 'catatan basi' },
            },
        );
        fireEvent.click(checkbox);
        await fillAndFinish();

        await clickByName('«work_item.finish»');
        await clickByName('«work_item.finish_confirm»');

        expect(sentJson(fetchMock)).toEqual({
            work_note: 'Sudah diganti',
            is_unrepairable: false,
            urgent_note: null,
        });
    });

    it('C3i: Selesai membuka dialog konfirmasi (fokus awal Batal); Batal tidak mengirim; Konfirmasi mengirim sekali', async () => {
        const fetchMock = stubFetch(jsonResponse(200, { result: 'finished' }));
        render(<PortalWorkItem {...props()} />);

        await clickByName('«work_item.finish»');

        expect(dialog.showModal).toHaveBeenCalledTimes(1);
        expect(fetchMock).not.toHaveBeenCalled();
        const open = screen.getByRole('dialog');
        expect(
            within(open).getByRole('button', { name: '«common.cancel»' }),
        ).toHaveFocus();
        expect(
            within(open).getByText('«work_item.finish_confirm_body»'),
        ).toBeInTheDocument();

        await act(async () => {
            fireEvent.click(
                within(open).getByRole('button', { name: '«common.cancel»' }),
            );
        });

        expect(fetchMock).not.toHaveBeenCalled();
        expect(screen.queryByRole('dialog')).toBeNull();

        await clickByName('«work_item.finish»');
        await clickByName('«work_item.finish_confirm»');

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('Esc menutup dialog tanpa mengirim', async () => {
        const fetchMock = stubFetch(jsonResponse(200, { result: 'finished' }));
        render(<PortalWorkItem {...props()} />);

        await clickByName('«work_item.finish»');
        await act(async () => {
            fireEvent(
                screen.getByRole('dialog'),
                new Event('cancel', { cancelable: true }),
            );
        });

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('C7: dua klik Ya-selesai dalam satu act menghasilkan satu permintaan', async () => {
        const fetchMock = stubFetch(jsonResponse(200, { result: 'finished' }));
        render(<PortalWorkItem {...props()} />);

        await clickByName('«work_item.finish»');
        await act(async () => {
            const confirm = screen.getByRole('button', {
                name: '«work_item.finish_confirm»',
            });
            confirm.click();
            confirm.click();
        });

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('MINOR-1: 409 photos_incomplete menampilkan jumlah minimum dari server (2), bukan 1', async () => {
        stubFetch(
            jsonResponse(409, {
                reason: 'photos_incomplete',
                message: 'TEKS SERVER',
            }),
        );
        render(
            <PortalWorkItem
                {...props({
                    limits: {
                        max_per_kind: 10,
                        min_per_kind_to_finish: 2,
                        max_kb: 4096,
                    },
                })}
            />,
        );

        await clickByName('«work_item.finish»');
        await clickByName('«work_item.finish_confirm»');

        expect(screen.getByText('FOTOMIN 2')).toBeInTheDocument();
    });

    it('selama hitung mundur 429 Selesai ikut nonaktif beralasan; judul foto h2 di bawah h1', async () => {
        stubFetch(
            jsonResponse(
                429,
                { reason: 'rate_limited' },
                { 'Retry-After': '5' },
            ),
        );
        const { container } = render(<PortalWorkItem {...props()} />);

        await clickByName('«work_item.finish»');
        await clickByName('«work_item.finish_confirm»');

        const finish = screen.getByRole('button', {
            name: '«work_item.finish»',
        });
        expect(finish).toHaveAttribute('aria-disabled', 'true');
        expect(finish).toHaveAccessibleDescription('TUNGGU 5');
        expect(container.querySelectorAll('h3')).toHaveLength(0);
        expect(
            container.querySelectorAll('section > h2').length,
        ).toBeGreaterThanOrEqual(2);
    });

    it('422 urgent_note required: galat di dekat isian, teks portal', async () => {
        stubFetch(
            jsonResponse(422, {
                reason: 'invalid',
                errors: { urgent_note: ['required'] },
                message: 'TEKS SERVER',
            }),
        );
        const { container } = render(<PortalWorkItem {...props()} />);
        fireEvent.click(
            screen.getByLabelText('«work_item.unrepairable_label»'),
        );

        await clickByName('«work_item.finish»');
        await clickByName('«work_item.finish_confirm»');

        const urgent = screen.getByLabelText('«work_item.urgent_note_label»');
        expect(urgent).toHaveAttribute('aria-invalid', 'true');
        expect(urgent).toHaveAccessibleDescription('«field_error.required»');
        expect(container.textContent).not.toContain('TEKS SERVER');
    });
});

describe('SCR-H04 selesai', () => {
    it('C3f: catatan vendor dirender sebagai teks (bukan HTML); baris beku tanpa tombol TULIS (Mulai, Selesai, Tambah foto)', () => {
        const hostile = '<img src=x onerror=alert(1)>';
        const { container } = render(
            <PortalWorkItem
                {...props({
                    state: 'finished',
                    finished_at: '2026-11-12T05:00:00+00:00',
                    work_note: hostile,
                    is_unrepairable: true,
                    urgent_note: '<b>segera</b>',
                    can: {
                        start: false,
                        upload_before: false,
                        upload_after: false,
                        finish: false,
                        propose: false,
                    },
                    propose_blocked_reason: 'not_worked_in_session',
                })}
            />,
        );

        expect(container.querySelector('img')).toBeNull();
        expect(container.querySelector('b')).toBeNull();
        expect(screen.getByText(hostile)).toBeInTheDocument();
        expect(screen.getByText('<b>segera</b>')).toBeInTheDocument();
        // Satu-satunya tombol adalah Usulkan yang nonaktif beralasan (Q-D1 = A); tanpa tombol tulis.
        const buttons = screen.queryAllByRole('button');
        expect(buttons.map((b) => b.textContent)).toEqual([
            '«work_item.propose»',
        ]);
        expect(buttons[0]).toHaveAttribute('aria-disabled', 'true');
        expect(
            screen.queryByRole('button', { name: '«work_item.start»' }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: '«work_item.finish»' }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: '«photo.add»' }),
        ).toBeNull();
        expect(fileInputs(container)).toHaveLength(0);
        expect(
            screen.getByText('«work_item.finished_frozen»'),
        ).toBeInTheDocument();
        expect(screen.getByText(hostile)).toHaveClass('whitespace-pre-wrap');
        expect(screen.getByText(/^SELESAI .*2026/)).toBeInTheDocument();
    });
});

describe('SCR-H04 tautan Usulkan perubahan status (6.9c, Q-D1 = A)', () => {
    it('PW1: sedang dikerjakan dan boleh: tautan ke H05 dengan nomor di-encode, 44 px', () => {
        render(
            <PortalWorkItem
                {...props({
                    asset_number: 'X#1',
                    can: {
                        start: false,
                        upload_before: true,
                        upload_after: true,
                        finish: true,
                        propose: true,
                    },
                })}
            />,
        );

        const link = screen.getByRole('link', { name: '«work_item.propose»' });
        expect(link).toHaveAttribute('href', '/portal/aset/X%231/usulan');
        expect(link.className).toContain('min-h-11');
    });

    it('PW2: belum dimulai dan terhalang: tombol aria-disabled beralasan, tanpa tautan usulan', () => {
        render(
            <PortalWorkItem
                {...props({
                    state: 'not_started',
                    started_at: null,
                    can: {
                        start: false,
                        upload_before: false,
                        upload_after: false,
                        finish: false,
                        propose: false,
                    },
                    propose_blocked_reason: 'not_started',
                })}
            />,
        );

        const button = screen.getByRole('button', {
            name: '«work_item.propose»',
        });
        expect(button).toHaveAttribute('aria-disabled', 'true');
        const reason = screen.getByText('«reason.not_started»');
        expect(button.getAttribute('aria-describedby')).toBe(reason.id);
        expect(
            screen.queryByRole('link', { name: '«work_item.propose»' }),
        ).toBeNull();
    });

    it('PW5: ada usulan menunggu (proposal_pending): tautan Lihat usulan ke H05 + alasan, tanpa tombol Usulkan nonaktif', () => {
        render(
            <PortalWorkItem
                {...props({
                    asset_number: 'X#1',
                    can: {
                        start: false,
                        upload_before: true,
                        upload_after: true,
                        finish: true,
                        propose: false,
                    },
                    propose_blocked_reason: 'proposal_pending',
                })}
            />,
        );

        const link = screen.getByRole('link', {
            name: '«work_item.view_proposal»',
        });
        expect(link).toHaveAttribute('href', '/portal/aset/X%231/usulan');
        expect(link.className).toContain('min-h-11');
        expect(
            screen.getByText('«reason.proposal_pending»'),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: '«work_item.propose»' }),
        ).toBeNull();
        expect(
            screen.queryByRole('link', { name: '«work_item.propose»' }),
        ).toBeNull();
    });

    it('PW6: alasan terhalang lain (not_started, proposal_limit): tombol nonaktif, tanpa tautan Lihat usulan', () => {
        for (const reason of ['not_started', 'proposal_limit']) {
            const view = render(
                <PortalWorkItem
                    {...props({
                        can: {
                            start: false,
                            upload_before: true,
                            upload_after: true,
                            finish: true,
                            propose: false,
                        },
                        propose_blocked_reason: reason,
                    })}
                />,
            );

            expect(
                screen.queryByRole('link', {
                    name: '«work_item.view_proposal»',
                }),
            ).toBeNull();
            expect(
                screen.getByRole('button', { name: '«work_item.propose»' }),
            ).toHaveAttribute('aria-disabled', 'true');
            view.unmount();
        }
    });

    it('PW3: selesai dan boleh: tautan ada; selesai dan terhalang (sesi lain): tombol nonaktif beralasan', () => {
        const finished = {
            state: 'finished',
            finished_at: '2026-11-12T05:00:00+00:00',
        };
        const first = render(
            <PortalWorkItem
                {...props({
                    ...finished,
                    can: {
                        start: false,
                        upload_before: false,
                        upload_after: false,
                        finish: false,
                        propose: true,
                    },
                })}
            />,
        );

        expect(
            screen.getByRole('link', { name: '«work_item.propose»' }),
        ).toHaveAttribute('href', `/portal/aset/${NUMBER}/usulan`);
        first.unmount();

        render(
            <PortalWorkItem
                {...props({
                    ...finished,
                    can: {
                        start: false,
                        upload_before: false,
                        upload_after: false,
                        finish: false,
                        propose: false,
                    },
                    propose_blocked_reason: 'not_worked_in_session',
                })}
            />,
        );

        expect(
            screen.getByRole('button', { name: '«work_item.propose»' }),
        ).toHaveAttribute('aria-disabled', 'true');
        expect(
            screen.getByText('«reason.not_worked_in_session»'),
        ).toBeInTheDocument();
    });
});

describe('portalUrls.proposal', () => {
    it('PW4: nomor aset di-encode seluruhnya (garis miring dan tanda pagar)', () => {
        expect(portalUrls.proposal('A/B#1')).toBe(
            '/portal/aset/A%2FB%231/usulan',
        );
    });
});
