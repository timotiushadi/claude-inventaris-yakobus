import { Head, router, useHttp } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import AssetDraftController from '@/actions/App/Http/Controllers/Assets/AssetDraftController';
import AssetInvoiceController from '@/actions/App/Http/Controllers/Assets/AssetInvoiceController';
import InputError from '@/components/input-error';
import { MoneyInput } from '@/components/money-input';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatRupiah } from '@/lib/format';
import { fromCents, toCents } from '@/lib/money';
import { useTranslation } from '@/lib/translations';

type Reading = {
    invoice_number: string | null;
    invoice_date: string | null;
    supplier_name: string | null;
    total_cents: number | null;
    lines: {
        name: string;
        quantity: number;
        amount_cents: number | null;
        brand: string | null;
        model_type: string | null;
        serial_numbers: string[];
    }[];
} | null;

type UploadResponse = {
    invoice_path: string;
    file_url: string;
    is_pdf: boolean;
    reading: Reading;
};

type Line = {
    key: number;
    name: string;
    quantity: string;
    amount: string;
    kind: 'asset' | 'other_cost';
    brand: string;
    model_type: string;
    serial_numbers: string;
};

type Props = {
    maxUploadKb: number;
    readingEnabled: boolean;
    maxUnits: number;
};

const STEPS = ['upload', 'review', 'split'] as const;

/**
 * SCR-C07 Unggah Invoice & Hasil Baca dan SCR-C08 Pemilahan Item Invoice
 * (checkpoint 4.2b, ADR-0011). Tiga tahap dalam satu halaman: unggah →
 * periksa hasil baca → pilah. Tidak ada yang tersimpan sebelum tombol Buat
 * draft ditekan; hasil mentah Gemini hanya hidup di state peramban ini
 * (BR-117). Gagal baca bukan galat: tahap periksa terbuka dengan isian kosong
 * (BR-118).
 */
export default function AssetInvoice({
    maxUploadKb,
    readingEnabled,
    maxUnits,
}: Props) {
    const t = useTranslation();
    const [stage, setStage] = useState<(typeof STEPS)[number]>('upload');
    const [file, setFile] = useState<File | null>(null);
    const [uploaded, setUploaded] = useState<UploadResponse | null>(null);
    const [uploadError, setUploadError] = useState<string | null>(null);
    const [unreadable, setUnreadable] = useState(false);
    const [retrying, setRetrying] = useState(false);
    const [retryFailed, setRetryFailed] = useState(false);

    const [invoiceNumber, setInvoiceNumber] = useState('');
    const [purchaseDate, setPurchaseDate] = useState('');
    const [supplier, setSupplier] = useState('');
    const [total, setTotal] = useState('');
    const [lines, setLines] = useState<Line[]>([]);
    const [nextKey, setNextKey] = useState(1);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const http = useHttp<{ invoice: File | null }, UploadResponse>(
        'post',
        AssetInvoiceController.upload().url,
        { invoice: null },
    );

    const rereadHttp = useHttp<{ invoice_path: string }, { reading: Reading }>(
        'post',
        AssetInvoiceController.read().url,
        { invoice_path: '' },
    );

    const blankLine = (key: number): Line => ({
        key,
        name: '',
        quantity: '1',
        amount: '',
        kind: 'asset',
        brand: '',
        model_type: '',
        serial_numbers: '',
    });

    const applyReading = (response: UploadResponse) => {
        const reading = response.reading;
        setUploaded(response);

        if (reading === null) {
            setUnreadable(true);
            setLines([blankLine(1)]);
            setNextKey(2);
        } else {
            setInvoiceNumber(reading.invoice_number ?? '');
            setPurchaseDate(reading.invoice_date ?? '');
            setSupplier(reading.supplier_name ?? '');
            setTotal(
                reading.total_cents === null
                    ? ''
                    : fromCents(reading.total_cents),
            );
            const read = reading.lines.map((line, index) => ({
                key: index + 1,
                name: line.name,
                quantity: String(line.quantity),
                amount:
                    line.amount_cents === null
                        ? ''
                        : fromCents(line.amount_cents),
                kind: 'asset' as const,
                brand: line.brand ?? '',
                model_type: line.model_type ?? '',
                serial_numbers: line.serial_numbers.join(', '),
            }));
            setLines(read.length > 0 ? read : [blankLine(1)]);
            setNextKey(Math.max(read.length, 1) + 1);
            setUnreadable(reading.lines.length === 0);
        }

        setStage('review');
    };

    const retryReading = async () => {
        if (!uploaded) {
            return;
        }

        setRetrying(true);
        setRetryFailed(false);

        try {
            rereadHttp.setData('invoice_path', uploaded.invoice_path);
            const { reading } = await rereadHttp.post(
                AssetInvoiceController.read().url,
            );

            if (reading === null || reading.lines.length === 0) {
                setRetryFailed(true);
            } else {
                applyReading({ ...uploaded, reading });
            }
        } catch {
            setRetryFailed(true);
        } finally {
            setRetrying(false);
        }
    };

    const upload = async () => {
        if (!file) {
            return;
        }

        setUploadError(null);
        http.setData('invoice', file);

        try {
            applyReading(await http.post(AssetInvoiceController.upload().url));
        } catch {
            setUploadError(
                http.errors.invoice ?? t('asset_invoice.upload.failed'),
            );
        }
    };

    const setLine = (key: number, patch: Partial<Line>) =>
        setLines((current) =>
            current.map((line) =>
                line.key === key ? { ...line, ...patch } : line,
            ),
        );

    const sumOf = (kind: Line['kind']) =>
        lines
            .filter((line) => line.kind === kind)
            .reduce((carry, line) => carry + (toCents(line.amount) ?? 0), 0);
    const assetCents = sumOf('asset');
    const otherCents = sumOf('other_cost');
    const totalCents = toCents(total);
    const units = lines
        .filter((line) => line.kind === 'asset')
        .reduce((carry, line) => carry + (Number(line.quantity) || 0), 0);
    const linesComplete = lines.every(
        (line) =>
            line.name.trim() !== '' &&
            toCents(line.amount) !== null &&
            Number.isInteger(Number(line.quantity)) &&
            Number(line.quantity) >= 1,
    );
    const gapCents =
        totalCents === null ? null : totalCents - (assetCents + otherCents);
    const matches = gapCents === 0;
    const canSubmit =
        matches && units >= 1 && units <= maxUnits && linesComplete && !saving;

    const submit = () => {
        if (!uploaded) {
            return;
        }

        setSaving(true);
        router.post(
            AssetInvoiceController.drafts().url,
            {
                invoice_path: uploaded.invoice_path,
                invoice_number: invoiceNumber,
                purchase_date: purchaseDate,
                total,
                lines: lines.map((line) => ({
                    name: line.name,
                    quantity: line.quantity,
                    amount: line.amount,
                    kind: line.kind,
                    brand: line.kind === 'asset' ? line.brand : '',
                    model_type: line.kind === 'asset' ? line.model_type : '',
                    serial_numbers:
                        line.kind === 'asset' ? line.serial_numbers : '',
                })),
            },
            {
                onError: (serverErrors) => setErrors(serverErrors),
                onFinish: () => setSaving(false),
            },
        );
    };

    const stepIndex = STEPS.indexOf(stage);

    return (
        <>
            <Head title={t('asset_invoice.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('asset_invoice.title')}
                    </h1>
                    <p className="text-foreground/70 text-sm">
                        {t('asset_invoice.step', {
                            current: stepIndex + 1,
                            total: STEPS.length,
                        })}{' '}
                        · {t(`asset_invoice.steps.${stage}`)}
                    </p>
                </div>

                {stage === 'upload' && (
                    <div className="flex max-w-2xl flex-col gap-4">
                        <div
                            role="note"
                            className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex gap-2 border-y-2 px-3 py-2.5 text-[13px]"
                        >
                            <TriangleAlert
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <div className="flex flex-col gap-1">
                                <p className="font-extrabold">
                                    {t('asset_invoice.privacy.title')}
                                </p>
                                <p>{t('asset_invoice.privacy.text')}</p>
                            </div>
                        </div>

                        {!readingEnabled && (
                            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                                {t('asset_invoice.upload.disabled_notice')}
                            </p>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="invoice-file">
                                {t('asset_invoice.upload.label')}
                            </Label>
                            <Input
                                id="invoice-file"
                                type="file"
                                accept="image/jpeg,image/png,application/pdf"
                                onChange={(event) =>
                                    setFile(event.target.files?.[0] ?? null)
                                }
                            />
                            <p className="text-foreground/70 text-xs">
                                {t('asset_invoice.upload.hint', {
                                    max: Math.round(maxUploadKb / 1024),
                                })}
                            </p>
                            <InputError message={uploadError ?? undefined} />
                        </div>

                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                disabled={!file || http.processing}
                                onClick={upload}
                            >
                                {http.processing
                                    ? t('asset_invoice.upload.reading')
                                    : t('asset_invoice.upload.submit')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    router.visit(
                                        AssetDraftController.create().url,
                                    )
                                }
                            >
                                {t('asset_invoice.upload.manual')}
                            </Button>
                        </div>
                    </div>
                )}

                {stage !== 'upload' && uploaded && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <div className="flex flex-col gap-2">
                            <p className="text-foreground text-sm font-bold">
                                {t('asset_invoice.review.invoice_preview')}
                            </p>
                            {uploaded.is_pdf ? (
                                <iframe
                                    src={uploaded.file_url}
                                    title={t(
                                        'asset_invoice.review.invoice_preview',
                                    )}
                                    className="border-divider h-[70vh] w-full border"
                                />
                            ) : (
                                <img
                                    src={uploaded.file_url}
                                    alt={t(
                                        'asset_invoice.review.invoice_preview',
                                    )}
                                    className="border-divider max-h-[70vh] w-full border object-contain"
                                />
                            )}
                        </div>

                        <div className="flex max-w-2xl flex-col gap-4">
                            {stage === 'review' && (
                                <>
                                    {unreadable ? (
                                        <div
                                            role="status"
                                            className="bg-surface text-foreground flex flex-col items-start gap-2 px-3 py-2.5 text-[13px]"
                                        >
                                            <p>
                                                {t(
                                                    'asset_invoice.review.not_read',
                                                )}
                                            </p>
                                            {readingEnabled && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={retrying}
                                                    onClick={retryReading}
                                                >
                                                    {retrying
                                                        ? t(
                                                              'asset_invoice.review.retrying',
                                                          )
                                                        : t(
                                                              'asset_invoice.review.retry',
                                                          )}
                                                </Button>
                                            )}
                                            {retryFailed && (
                                                <p className="text-destructive">
                                                    {t(
                                                        'asset_invoice.review.retry_failed',
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                    ) : (
                                        <p
                                            role="note"
                                            className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 border-y-2 px-3 py-2.5 text-[13px]"
                                        >
                                            {t(
                                                'asset_invoice.review.confirm_notice',
                                            )}
                                        </p>
                                    )}

                                    <Field
                                        id="inv-number"
                                        label={t(
                                            'asset_invoice.review.invoice_number',
                                        )}
                                        value={invoiceNumber}
                                        onChange={setInvoiceNumber}
                                        error={errors.invoice_number}
                                    />
                                    <Field
                                        id="inv-date"
                                        type="date"
                                        label={t(
                                            'asset_invoice.review.purchase_date',
                                        )}
                                        value={purchaseDate}
                                        onChange={setPurchaseDate}
                                        error={errors.purchase_date}
                                    />
                                    {supplier !== '' && (
                                        <p className="text-foreground/70 text-xs">
                                            {t('asset_invoice.review.supplier')}
                                            :{' '}
                                            <span className="font-bold">
                                                {supplier}
                                            </span>{' '}
                                            —{' '}
                                            {t(
                                                'asset_invoice.review.supplier_hint',
                                            )}
                                        </p>
                                    )}
                                    <Field
                                        id="inv-total"
                                        label={t('asset_invoice.review.total')}
                                        value={total}
                                        money
                                        onChange={setTotal}
                                        error={errors.total}
                                    />

                                    <fieldset className="flex flex-col gap-3">
                                        <legend className="text-sm font-bold">
                                            {t('asset_invoice.review.lines')}
                                        </legend>
                                        {lines.map((line, index) => (
                                            <div
                                                key={line.key}
                                                className="border-divider grid gap-2 border p-2 sm:grid-cols-[1fr_5rem_9rem_auto]"
                                            >
                                                <Input
                                                    aria-label={`${t('asset_invoice.review.line_name')} ${index + 1}`}
                                                    placeholder={t(
                                                        'asset_invoice.review.line_name',
                                                    )}
                                                    value={line.name}
                                                    maxLength={150}
                                                    onChange={(event) =>
                                                        setLine(line.key, {
                                                            name: event.target
                                                                .value,
                                                        })
                                                    }
                                                />
                                                <Input
                                                    aria-label={`${t('asset_invoice.review.line_quantity')} ${index + 1}`}
                                                    placeholder={t(
                                                        'asset_invoice.review.line_quantity',
                                                    )}
                                                    inputMode="numeric"
                                                    value={line.quantity}
                                                    onChange={(event) =>
                                                        setLine(line.key, {
                                                            quantity:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                />
                                                <MoneyInput
                                                    aria-label={`${t('asset_invoice.review.line_amount')} ${index + 1}`}
                                                    placeholder={t(
                                                        'asset_invoice.review.line_amount',
                                                    )}
                                                    value={line.amount}
                                                    onValueChange={(amount) =>
                                                        setLine(line.key, {
                                                            amount,
                                                        })
                                                    }
                                                />
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        lines.length === 1
                                                    }
                                                    onClick={() =>
                                                        setLines((current) =>
                                                            current.filter(
                                                                (row) =>
                                                                    row.key !==
                                                                    line.key,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    {t(
                                                        'asset_invoice.review.remove_line',
                                                    )}
                                                </Button>
                                            </div>
                                        ))}
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="self-start"
                                            onClick={() => {
                                                setLines((current) => [
                                                    ...current,
                                                    blankLine(nextKey),
                                                ]);
                                                setNextKey(nextKey + 1);
                                            }}
                                        >
                                            {t('asset_invoice.review.add_line')}
                                        </Button>
                                    </fieldset>

                                    <div className="flex gap-2">
                                        <Button
                                            type="button"
                                            disabled={
                                                !linesComplete ||
                                                totalCents === null
                                            }
                                            onClick={() => setStage('split')}
                                        >
                                            {t('asset_invoice.review.next')}
                                        </Button>
                                    </div>
                                </>
                            )}

                            {stage === 'split' && (
                                <>
                                    <div className="flex flex-col gap-3">
                                        {lines.map((line) => (
                                            <div
                                                key={line.key}
                                                className="border-divider flex flex-col gap-2 border p-2 text-sm"
                                            >
                                                <p className="text-foreground font-bold">
                                                    {line.name}{' '}
                                                    <span className="text-foreground/70 font-normal">
                                                        × {line.quantity} ·{' '}
                                                        {formatRupiah(
                                                            (toCents(
                                                                line.amount,
                                                            ) ?? 0) / 100,
                                                        )}
                                                    </span>
                                                </p>
                                                <div
                                                    role="radiogroup"
                                                    aria-label={`${t('asset_invoice.split.kind')}: ${line.name}`}
                                                    className="flex flex-wrap gap-2"
                                                >
                                                    {(
                                                        [
                                                            'asset',
                                                            'other_cost',
                                                        ] as const
                                                    ).map((kind) => (
                                                        <Button
                                                            key={kind}
                                                            type="button"
                                                            size="sm"
                                                            role="radio"
                                                            aria-checked={
                                                                line.kind ===
                                                                kind
                                                            }
                                                            variant={
                                                                line.kind ===
                                                                kind
                                                                    ? 'default'
                                                                    : 'outline'
                                                            }
                                                            onClick={() =>
                                                                setLine(
                                                                    line.key,
                                                                    { kind },
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                `asset_invoice.split.${kind}`,
                                                            )}
                                                        </Button>
                                                    ))}
                                                </div>
                                                {line.kind === 'asset' && (
                                                    <fieldset className="grid gap-2 sm:grid-cols-3">
                                                        <legend className="text-foreground/70 mb-1 text-xs">
                                                            {t(
                                                                'asset_invoice.split.details_title',
                                                            )}
                                                        </legend>
                                                        <Input
                                                            aria-label={`${t('asset_invoice.split.brand')}: ${line.name}`}
                                                            placeholder={t(
                                                                'asset_invoice.split.brand',
                                                            )}
                                                            maxLength={100}
                                                            value={line.brand}
                                                            onChange={(event) =>
                                                                setLine(
                                                                    line.key,
                                                                    {
                                                                        brand: event
                                                                            .target
                                                                            .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                        <Input
                                                            aria-label={`${t('asset_invoice.split.model_type')}: ${line.name}`}
                                                            placeholder={t(
                                                                'asset_invoice.split.model_type',
                                                            )}
                                                            maxLength={100}
                                                            value={
                                                                line.model_type
                                                            }
                                                            onChange={(event) =>
                                                                setLine(
                                                                    line.key,
                                                                    {
                                                                        model_type:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                        <Input
                                                            aria-label={`${t('asset_invoice.split.serial_numbers')}: ${line.name}`}
                                                            placeholder={t(
                                                                'asset_invoice.split.serial_numbers',
                                                            )}
                                                            value={
                                                                line.serial_numbers
                                                            }
                                                            onChange={(event) =>
                                                                setLine(
                                                                    line.key,
                                                                    {
                                                                        serial_numbers:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                        />
                                                        <p className="text-foreground/70 text-xs sm:col-span-3">
                                                            {t(
                                                                'asset_invoice.split.serial_numbers_hint',
                                                            )}
                                                        </p>
                                                    </fieldset>
                                                )}
                                            </div>
                                        ))}
                                    </div>

                                    <dl className="bg-surface text-foreground grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 px-3 py-2.5 text-[13px]">
                                        <dt className="col-span-2 font-extrabold">
                                            {t(
                                                'asset_invoice.split.summary_title',
                                            )}
                                        </dt>
                                        <dd>
                                            {t(
                                                'asset_invoice.split.total_asset',
                                            )}
                                        </dd>
                                        <dd className="text-right font-bold">
                                            {formatRupiah(assetCents / 100)}
                                        </dd>
                                        <dd>
                                            {t(
                                                'asset_invoice.split.total_other',
                                            )}
                                        </dd>
                                        <dd className="text-right font-bold">
                                            {formatRupiah(otherCents / 100)}
                                        </dd>
                                        <dd>
                                            {t('asset_invoice.split.total_sum')}
                                        </dd>
                                        <dd className="text-right font-bold">
                                            {formatRupiah(
                                                (assetCents + otherCents) / 100,
                                            )}
                                        </dd>
                                        <dd>
                                            {t(
                                                'asset_invoice.split.total_invoice',
                                            )}
                                        </dd>
                                        <dd className="text-right font-bold">
                                            {totalCents === null
                                                ? '—'
                                                : formatRupiah(
                                                      totalCents / 100,
                                                  )}
                                        </dd>
                                    </dl>

                                    {!matches && totalCents === null && (
                                        <p
                                            role="alert"
                                            className="text-destructive text-[13px]"
                                        >
                                            {t('asset_invoice.split.mismatch')}
                                        </p>
                                    )}
                                    {gapCents !== null && gapCents > 0 && (
                                        <div
                                            role="alert"
                                            className="flex flex-col items-start gap-2"
                                        >
                                            <p className="text-destructive text-[13px]">
                                                {t(
                                                    'asset_invoice.split.short',
                                                    {
                                                        amount: formatRupiah(
                                                            gapCents / 100,
                                                        ),
                                                    },
                                                )}
                                            </p>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                    setLines((current) => [
                                                        ...current,
                                                        {
                                                            key: nextKey,
                                                            name: t(
                                                                'asset_invoice.split.gap_line_name',
                                                            ),
                                                            quantity: '1',
                                                            amount: fromCents(
                                                                gapCents,
                                                            ),
                                                            kind: 'other_cost',
                                                            brand: '',
                                                            model_type: '',
                                                            serial_numbers: '',
                                                        },
                                                    ]);
                                                    setNextKey(nextKey + 1);
                                                }}
                                            >
                                                {t(
                                                    'asset_invoice.split.add_gap_line',
                                                )}
                                            </Button>
                                        </div>
                                    )}
                                    {gapCents !== null && gapCents < 0 && (
                                        <p
                                            role="alert"
                                            className="text-destructive text-[13px]"
                                        >
                                            {t('asset_invoice.split.over', {
                                                amount: formatRupiah(
                                                    -gapCents / 100,
                                                ),
                                            })}
                                        </p>
                                    )}
                                    {units === 0 && (
                                        <p
                                            role="alert"
                                            className="text-destructive text-[13px]"
                                        >
                                            {t('asset_invoice.split.no_asset')}
                                        </p>
                                    )}
                                    {units > maxUnits && (
                                        <p
                                            role="alert"
                                            className="text-destructive text-[13px]"
                                        >
                                            {t('asset_invoice.split.too_many', {
                                                max: maxUnits,
                                            })}
                                        </p>
                                    )}
                                    {units >= 1 && units <= maxUnits && (
                                        <p className="text-foreground text-[13px]">
                                            {t(
                                                'asset_invoice.split.units_notice',
                                                { count: units },
                                            )}
                                        </p>
                                    )}
                                    <InputError
                                        message={
                                            errors.lines ??
                                            errors.total ??
                                            errors.invoice_path
                                        }
                                    />

                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setStage('review')}
                                        >
                                            {t('asset_invoice.split.back')}
                                        </Button>
                                        <Button
                                            type="button"
                                            disabled={!canSubmit}
                                            onClick={submit}
                                        >
                                            {t('asset_invoice.split.submit')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

AssetInvoice.layout = {
    breadcrumbs: [
        {
            titleKey: 'asset_breadcrumb.asset',
            href: AssetController.index(),
        },
        {
            titleKey: 'asset_breadcrumb.invoice',
            href: AssetInvoiceController.create(),
        },
    ],
};

function Field({
    id,
    label,
    value,
    onChange,
    error,
    type = 'text',
    inputMode,
    money = false,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    type?: string;
    inputMode?: 'text' | 'numeric' | 'decimal';
    money?: boolean;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {money ? (
                <MoneyInput id={id} value={value} onValueChange={onChange} />
            ) : type === 'date' ? (
                <DateField id={id} value={value} onChange={onChange} />
            ) : (
                <Input
                    id={id}
                    type={type}
                    inputMode={inputMode}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                />
            )}
            <InputError message={error} />
        </div>
    );
}
