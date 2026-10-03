import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { PhotoTile } from '@/components/assets/photo-tile';
import { ZoomablePhoto } from '@/components/photos/photo-zoom-dialog';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';

vi.mock('@/lib/translations', () => ({
    useTranslation:
        () =>
        (key: string, r: Record<string, string | number> = {}) =>
            key === 'photo_zoom.counter'
                ? `Foto ${r.n} dari ${r.total}`
                : key === 'photo_zoom.title' || key === 'photo_zoom.title_room'
                  ? `${key} ${r.code}`
                  : key === 'photo_zoom.open_n'
                    ? `Perbesar foto ${r.n}`
                    : key,
}));

const photos = [
    { url: '/a.jpg', isPrimary: true },
    { url: '/b.jpg' },
    { url: '/c.jpg' },
];

const trigger = (n = 1) =>
    screen.getByRole('button', { name: `Perbesar foto ${n}` });
const dialog = () => screen.getByRole('dialog', { hidden: true });
// Tombol navigasi dirender dua kali (desktop dan ponsel); ambil pasangan pertama.
const nav = (name: string) =>
    within(dialog()).getAllByRole('button', { name: new RegExp(name) })[0];

describe('ZoomablePhoto', () => {
    it('memakai tombol berlabel per foto dan membuka dialog saat diklik', async () => {
        const user = userEvent.setup();
        render(<ZoomablePhoto photos={photos} title="AS-01" />);

        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        await user.click(trigger());

        expect(dialog()).toBeInTheDocument();
        expect(screen.getByText('photo_zoom.title AS-01')).toBeInTheDocument();
    });

    it('label pemicu polos bila hanya satu foto', () => {
        render(<ZoomablePhoto photos={[{ url: '/a.jpg' }]} />);

        expect(
            screen.getByRole('button', { name: 'photo_zoom.open' }),
        ).toBeInTheDocument();
    });

    it('memakai judul ruangan, dan judul netral tanpa kode', async () => {
        const user = userEvent.setup();
        const { unmount } = render(
            <ZoomablePhoto photos={photos} title="R-01" kind="room" />,
        );
        await user.click(trigger());
        expect(
            screen.getByText('photo_zoom.title_room R-01'),
        ).toBeInTheDocument();
        unmount();

        const second = render(<ZoomablePhoto photos={photos} kind="room" />);
        await user.click(trigger());
        expect(
            screen.getByText('photo_zoom.title_room_plain'),
        ).toBeInTheDocument();
        second.unmount();

        render(<ZoomablePhoto photos={photos} />);
        await user.click(trigger());
        expect(screen.getByText('photo_zoom.title_plain')).toBeInTheDocument();
    });

    it('menampilkan penghitung dan keterangan foto utama', async () => {
        const user = userEvent.setup();
        render(<ZoomablePhoto photos={photos} />);
        await user.click(trigger());

        expect(screen.getByText('Foto 1 dari 3')).toHaveAttribute(
            'aria-live',
            'polite',
        );
        expect(screen.getByText('photo_zoom.primary')).toBeInTheDocument();
    });

    it('tombol Berikutnya sampai ujung jadi aria-disabled, panah kiri tetap bekerja', async () => {
        const user = userEvent.setup();
        render(<ZoomablePhoto photos={photos} />);
        await user.click(trigger());

        expect(nav('photo_zoom.previous')).toHaveAttribute(
            'aria-disabled',
            'true',
        );

        await user.click(nav('photo_zoom.next'));
        expect(screen.getByText('Foto 2 dari 3')).toBeInTheDocument();
        await user.click(nav('photo_zoom.next'));
        expect(screen.getByText('Foto 3 dari 3')).toBeInTheDocument();

        const next = nav('photo_zoom.next');
        expect(next).toHaveAttribute('aria-disabled', 'true');
        expect(next).not.toBeDisabled();

        // Klik pada tombol di ujung tidak berbuat apa-apa.
        await user.click(next);
        expect(screen.getByText('Foto 3 dari 3')).toBeInTheDocument();

        // Fokus pada tombol di ujung, panah tetap tertangkap.
        next.focus();
        await user.keyboard('{ArrowLeft}');
        expect(screen.getByText('Foto 2 dari 3')).toBeInTheDocument();
        await user.keyboard('{ArrowRight}{ArrowRight}');
        expect(screen.getByText('Foto 3 dari 3')).toBeInTheDocument();
        await user.click(nav('photo_zoom.previous'));
        expect(screen.getByText('Foto 2 dari 3')).toBeInTheDocument();
    });

    it('panah kiri di foto pertama tidak berpindah', async () => {
        const user = userEvent.setup();
        render(<ZoomablePhoto photos={photos} />);
        await user.click(trigger());

        await user.keyboard('{ArrowLeft}');
        expect(screen.getByText('Foto 1 dari 3')).toBeInTheDocument();
    });

    it('fokus kembali ke tombol pemicu setelah Esc dan setelah Tutup', async () => {
        const user = userEvent.setup();
        render(<ZoomablePhoto photos={photos} />);
        const button = trigger();

        await user.click(button);
        await user.keyboard('{Escape}');
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        expect(button).toHaveFocus();

        await user.click(button);
        await user.click(
            within(dialog()).getByRole('button', { name: 'photo_zoom.close' }),
        );
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        expect(button).toHaveFocus();
    });

    it('klik area kosong menutup, klik foto tidak', async () => {
        const user = userEvent.setup();
        render(<ZoomablePhoto photos={photos} />);
        await user.click(trigger());

        await user.click(within(dialog()).getByRole('img'));
        expect(dialog()).toBeInTheDocument();

        await user.click(screen.getByText('photo_zoom.hint_desktop'));
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });

    it('menyembunyikan navigasi dan penghitung bila hanya satu foto', async () => {
        const user = userEvent.setup();
        render(<ZoomablePhoto photos={[{ url: '/a.jpg' }]} />);
        await user.click(
            screen.getByRole('button', { name: 'photo_zoom.open' }),
        );

        expect(screen.queryByText(/dari/)).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /photo_zoom.next/ }),
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /photo_zoom.previous/ }),
        ).not.toBeInTheDocument();
    });

    it('di dalam dialog induk, Esc hanya menutup zoom dan fokus kembali ke foto', async () => {
        const user = userEvent.setup();
        render(
            <Dialog open>
                <DialogContent>
                    <DialogTitle>Induk</DialogTitle>
                    <ZoomablePhoto photos={[{ url: '/a.jpg' }]} />
                </DialogContent>
            </Dialog>,
        );
        const button = screen.getByRole('button', { name: 'photo_zoom.open' });

        await user.click(button);
        await user.keyboard('{Escape}');

        expect(screen.getByText('Induk')).toBeInTheDocument();
        expect(
            screen.queryByText('photo_zoom.title_plain'),
        ).not.toBeInTheDocument();
        expect(button).toHaveFocus();
    });

    it('menutup dan tidak muncul lagi bila foto pemicu hilang saat terbuka', async () => {
        const user = userEvent.setup();
        const { rerender } = render(
            <ZoomablePhoto photos={photos} index={2} />,
        );
        await user.click(trigger(3));

        rerender(<ZoomablePhoto photos={[]} index={2} />);
        rerender(<ZoomablePhoto photos={photos} index={2} />);

        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });
});

describe('PhotoTile', () => {
    it('tetap memanggil onPrimary dan onRemove', () => {
        const onPrimary = vi.fn();
        const onRemove = vi.fn();
        render(
            <PhotoTile
                url="/a.jpg"
                primary={false}
                onPrimary={onPrimary}
                onRemove={onRemove}
            />,
        );

        fireEvent.click(
            screen.getByRole('button', {
                name: 'asset_create.fields.make_primary',
            }),
        );
        fireEvent.click(
            screen.getByRole('button', {
                name: 'asset_create.fields.remove_photo',
            }),
        );

        expect(onPrimary).toHaveBeenCalledTimes(1);
        expect(onRemove).toHaveBeenCalledTimes(1);
    });

    it('membuka foto yang benar dari daftar foto', async () => {
        const user = userEvent.setup();
        render(
            <PhotoTile
                url="/b.jpg"
                primary={false}
                onPrimary={() => {}}
                onRemove={() => {}}
                photos={photos}
                index={1}
            />,
        );

        await user.click(trigger(2));

        expect(screen.getByText('Foto 2 dari 3')).toBeInTheDocument();
        expect(within(dialog()).getByRole('img')).toHaveAttribute(
            'src',
            '/b.jpg',
        );
    });
});
