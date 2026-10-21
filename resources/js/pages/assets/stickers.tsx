import { Head, router, useHttp } from '@inertiajs/react';
import QRCode from 'qrcode';
import { useEffect, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { createPortal } from 'react-dom';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import AssetDraftController from '@/actions/App/Http/Controllers/Assets/AssetDraftController';
import AssetStickerController from '@/actions/App/Http/Controllers/Assets/AssetStickerController';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

type StickerAsset = {
    id: string;
    asset_number: string;
    item_name: string;
    acquired: string | null;
    division: string;
    main_location: string | null;
    room: string;
    print_count: number;
    last_printed_at: string | null;
    last_printed_by: string | null;
};

type Props = {
    assets: StickerAsset[];
    sizes: number[];
    defaultSize: number;
    maxAssets: number;
};

/** Kertas A4 dikurangi margin 1 cm di tiap sisi (cm). */
const USABLE_WIDTH_CM = 19;
const USABLE_HEIGHT_CM = 27.7;

/**
 * CSS khusus cetak: seluruh aplikasi (`#app`) disembunyikan dan hanya lembar
 * stiker di `document.body` yang tampil, supaya sidebar dan kepala halaman
 * tidak ikut tercetak. Margin halaman 1 cm ditetapkan di sini.
 */
const PRINT_CSS = `
@media print {
    html, body { background: #fff !important; }
    #app { display: none !important; }
    .sticker-print-root[data-active] { display: block !important; }
    @page { size: A4; margin: 1cm; }
}
`;

/**
 * SCR-C10 Cetak Stiker QR (checkpoint 4.2c, FR-06). Ukuran stiker 3-5 cm
 * (G-14). QR berisi nomor aset polos dan dibuat di peramban (NFR-04). Menekan
 * Cetak lebih dulu mencatat riwayat cetak (G-15), lalu membuka jendela cetak
 * peramban; cetak ulang tidak diblokir.
 */
export default function AssetStickers({
    assets,
    sizes,
    defaultSize,
    maxAssets,
}: Props) {
    const t = useTranslation();
    const [size, setSize] = useState(defaultSize);
    const [columns, setColumns] = useState<number | null>(null);
    const [qrs, setQrs] = useState<Record<string, string>>({});
    const [qrFailed, setQrFailed] = useState(false);
    const [logFailed, setLogFailed] = useState(false);
    const [printing, setPrinting] = useState(false);
    const [printRoot, setPrintRoot] = useState<HTMLElement | null>(null);
    const previewRef = useRef<HTMLDivElement>(null);

    const http = useHttp<
        { asset_ids: string[]; size_cm: number },
        { recorded: number }
    >('post', AssetStickerController.record().url, {
        asset_ids: [],
        size_cm: defaultSize,
    });

    const maxColumns = Math.max(1, Math.floor(USABLE_WIDTH_CM / size));
    const rows = Math.max(1, Math.floor(USABLE_HEIGHT_CM / size));
    const cols = Math.min(columns ?? maxColumns, maxColumns);
    const perSheet = cols * rows;
    const sheets = Math.max(1, Math.ceil(assets.length / perSheet));

    // Wadah cetak di luar `#app`. Kerangka aplikasi memasang isi halaman dua
    // kali (tampilan lebar dan sempit, satu disembunyikan CSS), jadi ada dua
    // wadah; hanya wadah milik salinan yang tampil di layar yang diaktifkan
    // tepat sebelum mencetak (`beforeprint`, termasuk Ctrl+P).
    useEffect(() => {
        const element = document.createElement('div');
        element.className = 'sticker-print-root';
        element.style.display = 'none';
        document.body.appendChild(element);
        setPrintRoot(element);

        const activate = () => {
            if (previewRef.current?.offsetParent == null) {
                return;
            }

            document
                .querySelectorAll('.sticker-print-root')
                .forEach((other) => other.removeAttribute('data-active'));
            element.setAttribute('data-active', '');
        };

        window.addEventListener('beforeprint', activate);

        return () => {
            window.removeEventListener('beforeprint', activate);
            element.remove();
        };
    }, []);

    const generate = () => {
        setQrFailed(false);
        Promise.all(
            assets.map(async (asset) => [
                asset.id,
                await QRCode.toDataURL(asset.asset_number, {
                    width: 512,
                    margin: 0,
                    errorCorrectionLevel: 'M',
                }),
            ]),
        )
            .then((entries) =>
                setQrs(Object.fromEntries(entries as [string, string][])),
            )
            .catch(() => setQrFailed(true));
    };

    useEffect(generate, [assets]);

    const print = async () => {
        setPrinting(true);
        setLogFailed(false);
        http.setData({ asset_ids: assets.map((a) => a.id), size_cm: size });

        try {
            await http.post(AssetStickerController.record().url);
        } catch {
            setLogFailed(true);
        }

        window.print();
        setPrinting(false);
        router.reload({ only: ['assets'] });
    };

    const sheet = (
        <div
            className="box-border grid content-start"
            style={{
                gridTemplateColumns: `repeat(${cols}, ${size}cm)`,
                width: `${cols * size}cm`,
            }}
        >
            {assets.map((asset) => (
                <Sticker
                    key={asset.id}
                    asset={asset}
                    size={size}
                    qr={qrs[asset.id] ?? null}
                />
            ))}
        </div>
    );

    return (
        <>
            <Head title={t('asset_stickers.title')} />
            <style>{PRINT_CSS}</style>

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <h1 className="text-h5 text-foreground font-extrabold">
                    {t('asset_stickers.title')}
                </h1>
                <p className="text-foreground/80 max-w-3xl text-sm">
                    {t('asset_stickers.lead')}
                </p>
                <div className="bg-surface text-foreground flex max-w-3xl flex-col gap-1 px-3 py-2.5 text-[13px]">
                    <p>{t('asset_stickers.notice_once')}</p>
                    <p>{t('asset_stickers.notice_duty')}</p>
                </div>

                {assets.length === 0 ? (
                    <div className="flex max-w-3xl flex-col items-start gap-3">
                        <p role="status" className="text-foreground text-sm">
                            {t('asset_stickers.empty')}
                        </p>
                        <Button variant="outline" asChild>
                            <a href={AssetDraftController.index().url}>
                                {t('asset_finalize.result.drafts')}
                            </a>
                        </Button>
                    </div>
                ) : (
                    <>
                        <fieldset className="flex max-w-3xl flex-col gap-3">
                            <legend className="text-sm font-bold">
                                {t('asset_stickers.settings')}
                            </legend>

                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-sm">
                                    {t('asset_stickers.size')}
                                </span>
                                <div
                                    role="radiogroup"
                                    aria-label={t('asset_stickers.size')}
                                    className="flex flex-wrap gap-2"
                                >
                                    {sizes.map((option) => (
                                        <Button
                                            key={option}
                                            type="button"
                                            size="sm"
                                            role="radio"
                                            aria-checked={size === option}
                                            variant={
                                                size === option
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            onClick={() => {
                                                setSize(option);
                                                setColumns(null);
                                            }}
                                        >
                                            {t('asset_stickers.size_option', {
                                                size: option,
                                            })}
                                        </Button>
                                    ))}
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-sm">
                                    {t('asset_stickers.columns')}
                                </span>
                                <div
                                    role="radiogroup"
                                    aria-label={t('asset_stickers.columns')}
                                    className="flex flex-wrap gap-2"
                                >
                                    {Array.from(
                                        { length: maxColumns },
                                        (_, index) => index + 1,
                                    ).map((option) => (
                                        <Button
                                            key={option}
                                            type="button"
                                            size="sm"
                                            role="radio"
                                            aria-checked={cols === option}
                                            variant={
                                                cols === option
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            onClick={() => setColumns(option)}
                                        >
                                            {option}
                                        </Button>
                                    ))}
                                </div>
                            </div>

                            <p className="text-foreground/70 text-xs">
                                {t('asset_stickers.per_sheet', {
                                    count: perSheet,
                                    sheets,
                                    assets: assets.length,
                                })}
                            </p>
                        </fieldset>

                        <section className="flex max-w-3xl flex-col gap-2">
                            <h2 className="text-sm font-bold">
                                {t('asset_stickers.selected')} ({assets.length}/
                                {maxAssets})
                            </h2>
                            <ul className="text-sm">
                                {assets.map((asset) => (
                                    <li
                                        key={asset.id}
                                        className="border-border flex flex-wrap justify-between gap-x-4 border-b py-1.5"
                                    >
                                        <span>
                                            <span className="font-mono font-bold">
                                                {asset.asset_number}
                                            </span>{' '}
                                            {asset.item_name}
                                        </span>
                                        <span className="text-foreground/70 text-xs">
                                            {asset.last_printed_at
                                                ? t(
                                                      'asset_stickers.last_printed',
                                                      {
                                                          at: new Date(
                                                              asset.last_printed_at,
                                                          ).toLocaleString(
                                                              'id-ID',
                                                          ),
                                                          by:
                                                              asset.last_printed_by ??
                                                              '—',
                                                          count: asset.print_count,
                                                      },
                                                  )
                                                : t(
                                                      'asset_stickers.never_printed',
                                                  )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>

                        {qrFailed && (
                            <div
                                role="alert"
                                className="text-destructive flex items-center gap-3 text-sm"
                            >
                                <span>{t('asset_stickers.qr_failed')}</span>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={generate}
                                >
                                    {t('asset_stickers.retry')}
                                </Button>
                            </div>
                        )}
                        {logFailed && (
                            <p
                                role="alert"
                                className="text-destructive max-w-3xl text-[13px]"
                            >
                                {t('asset_stickers.log_failed')}
                            </p>
                        )}

                        <div className="flex gap-2">
                            <Button
                                type="button"
                                disabled={printing || qrFailed}
                                onClick={print}
                            >
                                {t('asset_stickers.print')}
                            </Button>
                        </div>

                        <section className="flex flex-col gap-2">
                            <h2 className="text-sm font-bold">
                                {t('asset_stickers.preview')}
                            </h2>
                            <div className="overflow-x-auto">
                                <div
                                    ref={previewRef}
                                    className="border-border box-border border bg-white p-[1cm]"
                                    style={{ width: '21cm' }}
                                >
                                    {sheet}
                                </div>
                            </div>
                        </section>
                    </>
                )}
            </div>

            {printRoot && assets.length > 0 && createPortal(sheet, printRoot)}
        </>
    );
}

/**
 * Satu stiker persegi (`size` cm). Semua ukuran memakai cm dan pt supaya
 * hasil cetak mengikuti ukuran nyata, bukan piksel layar. Tata letak: pita
 * hitam berisi nomor aset; dua sudut atas (tanggal perolehan kiri, divisi
 * kanan); QR di tengah dengan siku pembidik; dua sudut bawah (lokasi kiri,
 * ruangan kanan); nama aset di dasar.
 */
function Sticker({
    asset,
    size,
    qr,
}: {
    asset: StickerAsset;
    size: number;
    qr: string | null;
}) {
    const t = useTranslation();
    const valuePt = size * 1.6;
    const labelPt = Math.max(3.5, size * 1.05);
    const qrCm = size * 0.34;

    const corner = (
        label: string,
        value: string | null,
        align: 'left' | 'right',
        lines = 1,
    ) => (
        <div
            className="flex min-w-0 flex-col justify-center overflow-hidden"
            style={{ textAlign: align, lineHeight: 1.1 }}
        >
            <span
                className="uppercase"
                style={{
                    fontSize: `${labelPt}pt`,
                    letterSpacing: '0.04em',
                    color: '#555',
                }}
            >
                {label}
            </span>
            <span
                className="font-bold"
                style={{
                    fontSize: `${valuePt}pt`,
                    display: '-webkit-box',
                    WebkitLineClamp: lines,
                    WebkitBoxOrient: 'vertical',
                    overflow: 'hidden',
                }}
            >
                {value && value !== '' ? value : '—'}
            </span>
        </div>
    );

    const bracket = (position: string) => (
        <span
            aria-hidden="true"
            className="absolute"
            style={{
                width: `${size * 0.07}cm`,
                height: `${size * 0.07}cm`,
                borderColor: '#000',
                borderStyle: 'solid',
                borderWidth: 0,
                ...bracketStyle(position, size * 0.012),
            }}
        />
    );

    return (
        <div
            className="relative box-border overflow-hidden bg-white text-black"
            style={{
                width: `${size}cm`,
                height: `${size}cm`,
                border: '0.2mm solid #000',
                borderRadius: `${size * 0.06}cm`,
                breakInside: 'avoid',
                display: 'grid',
                gridTemplateRows: `${size * 0.11}cm ${size * 0.14}cm ${size * 0.38}cm ${size * 0.18}cm 1fr`,
                padding: `0 ${size * 0.05}cm ${size * 0.04}cm`,
                rowGap: `${size * 0.015}cm`,
            }}
        >
            <div
                className="flex items-center justify-center font-mono font-bold text-white"
                style={{
                    background: '#000',
                    margin: `0 -${size * 0.05}cm`,
                    fontSize: `${size * 1.5}pt`,
                    letterSpacing: '0.03em',
                }}
            >
                {asset.asset_number}
            </div>

            <div
                className="grid items-end"
                style={{ gridTemplateColumns: '1fr 1fr', columnGap: '0.05cm' }}
            >
                {corner(
                    t('asset_stickers.label.acquired'),
                    asset.acquired,
                    'left',
                )}
                {corner(
                    t('asset_stickers.label.division'),
                    asset.division,
                    'right',
                )}
            </div>

            <div className="flex items-center justify-center">
                <div
                    className="relative"
                    style={{ width: `${qrCm}cm`, height: `${qrCm}cm` }}
                >
                    {qr && (
                        <img
                            src={qr}
                            alt=""
                            style={{ width: '100%', height: '100%' }}
                        />
                    )}
                    {bracket('tl')}
                    {bracket('tr')}
                    {bracket('bl')}
                    {bracket('br')}
                </div>
            </div>

            <div
                className="grid items-start"
                style={{ gridTemplateColumns: '1fr 1fr', columnGap: '0.05cm' }}
            >
                {corner(
                    t('asset_stickers.label.location'),
                    asset.main_location,
                    'left',
                    2,
                )}
                {corner(t('asset_stickers.label.room'), asset.room, 'right', 2)}
            </div>

            <div
                className="flex items-center justify-center text-center font-extrabold"
                style={{
                    fontSize: `${size * 1.9}pt`,
                    lineHeight: 1.1,
                    borderTop: '0.15mm dashed #000',
                    paddingTop: `${size * 0.01}cm`,
                }}
            >
                <span
                    style={{
                        display: '-webkit-box',
                        WebkitLineClamp: 2,
                        WebkitBoxOrient: 'vertical',
                        overflow: 'hidden',
                    }}
                >
                    {asset.item_name}
                </span>
            </div>
        </div>
    );
}

/** Siku pembidik di keempat sudut QR: garis atas/bawah dan kiri/kanan. */
function bracketStyle(position: string, thickness: number): CSSProperties {
    const edge = `${-thickness * 3}cm`;
    const line = `${thickness}cm`;

    switch (position) {
        case 'tl':
            return {
                top: edge,
                left: edge,
                borderTopWidth: line,
                borderLeftWidth: line,
            };
        case 'tr':
            return {
                top: edge,
                right: edge,
                borderTopWidth: line,
                borderRightWidth: line,
            };
        case 'bl':
            return {
                bottom: edge,
                left: edge,
                borderBottomWidth: line,
                borderLeftWidth: line,
            };
        default:
            return {
                bottom: edge,
                right: edge,
                borderBottomWidth: line,
                borderRightWidth: line,
            };
    }
}

/**
 * Butir terakhir = URL halaman ini sendiri, termasuk `?ids[]=` pilihan saat
 * ini (dibaca dari props `assets`, urutan sama dengan permintaan), supaya
 * mengkliknya tidak membuka halaman tanpa pilihan (issue #192).
 */
AssetStickers.layout = (props: { assets: { id: string }[] }) => ({
    breadcrumbs: [
        {
            titleKey: 'asset_breadcrumb.asset',
            href: AssetController.index(),
        },
        {
            titleKey: 'asset_breadcrumb.stickers',
            href:
                props.assets.length === 0
                    ? AssetStickerController.index()
                    : `${AssetStickerController.index().url}?${props.assets
                          .map((a) => `ids[]=${encodeURIComponent(a.id)}`)
                          .join('&')}`,
        },
    ],
});
