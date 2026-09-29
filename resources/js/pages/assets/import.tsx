import { Head, router, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import AssetImportController from '@/actions/App/Http/Controllers/Assets/AssetImportController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';

type SheetSummary = {
    sheet_name: string;
    subcategory_label: string | null;
    subcategory_found: boolean;
    headers: string[];
    mapping: Record<number, string | null>;
    fields: { key: string; label: string }[];
    row_count: number;
};

type UploadResponse = {
    session: string;
    filename: string;
    sheets: SheetSummary[];
    total_rows: number;
    exceeds_max: boolean;
};

type ValidatedRow = {
    row: number;
    status: 'pass' | 'fail';
    reasons: string[];
    raw: (string | number | null)[];
};

type ValidatedSheet = {
    sheet_name: string;
    subcategory_label: string | null;
    headers: string[];
    rows: ValidatedRow[];
};

type ValidateResponse = {
    summary: { total: number; passed: number; failed: number };
    sheets: ValidatedSheet[];
};

type Props = {
    maxRows: number;
};

const STAGES = ['upload', 'mapping', 'results'] as const;

/**
 * SCR-C06 Impor Excel (checkpoint 4.3b, BR-124--126, G-16, G-18). Empat
 * langkah UF-04 dalam satu halaman -- unduh templat & unggah, pemetaan
 * kolom, hasil validasi, konfirmasi -- tanpa satu pun tersimpan sebelum
 * tombol Konfirmasi ditekan. Baris lolos langsung jadi aset final (tidak
 * lewat draft); baris gagal ditampilkan + alasan dan bisa diunduh untuk
 * diperbaiki, tidak dipaksa masuk (BR-125).
 */
export default function AssetImport({ maxRows }: Props) {
    const t = useTranslation();
    const [stage, setStage] = useState<(typeof STAGES)[number]>('upload');
    const [file, setFile] = useState<File | null>(null);
    const [uploadError, setUploadError] = useState<string | null>(null);
    const [uploaded, setUploaded] = useState<UploadResponse | null>(null);
    const [mapping, setMapping] = useState<
        Record<string, Record<number, string | null>>
    >({});
    const [validated, setValidated] = useState<ValidateResponse | null>(null);
    const [confirming, setConfirming] = useState(false);

    const uploadHttp = useHttp<{ file: File | null }, UploadResponse>(
        'post',
        AssetImportController.upload().url,
        { file: null },
    );

    const validateHttp = useHttp<
        { mapping: Record<string, Record<number, string | null>> },
        ValidateResponse
    >('post', '', { mapping: {} });

    const upload = async () => {
        if (!file) {
            return;
        }

        setUploadError(null);
        uploadHttp.setData('file', file);

        try {
            const response = await uploadHttp.post(
                AssetImportController.upload().url,
            );
            setUploaded(response);
            const initialMapping: Record<
                string,
                Record<number, string | null>
            > = {};
            response.sheets.forEach((sheet) => {
                initialMapping[sheet.sheet_name] = sheet.mapping;
            });
            setMapping(initialMapping);
            setStage('mapping');
        } catch (error) {
            const message =
                (error as { message?: string })?.message ??
                t('asset_import.upload.failed');
            setUploadError(message);
        }
    };

    const changeMapping = (
        sheetName: string,
        columnIndex: number,
        value: string,
    ) => {
        setMapping((current) => ({
            ...current,
            [sheetName]: {
                ...current[sheetName],
                [columnIndex]: value === '' ? null : value,
            },
        }));
    };

    const runValidation = async () => {
        if (!uploaded) {
            return;
        }

        validateHttp.setData('mapping', mapping);
        const response = await validateHttp.post(
            AssetImportController.validateImport(uploaded.session).url,
        );
        setValidated(response);
        setStage('results');
    };

    const confirm = () => {
        if (!uploaded) {
            return;
        }

        setConfirming(true);
        router.post(
            AssetImportController.confirm(uploaded.session).url,
            {},
            { onFinish: () => setConfirming(false) },
        );
    };

    const cancel = () => {
        if (uploaded) {
            router.delete(AssetImportController.destroy(uploaded.session).url, {
                preserveState: false,
            });
        }

        setUploaded(null);
        setValidated(null);
        setFile(null);
        setStage('upload');
    };

    const stepIndex = STAGES.indexOf(stage);

    return (
        <>
            <Head title={t('asset_import.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('asset_import.title')}
                    </h1>
                    <p className="text-foreground/70 text-sm">
                        {t('asset_import.step', {
                            current: stepIndex + 1,
                            total: STAGES.length + 1,
                        })}{' '}
                        · {t(`asset_import.stages.${stage}`)}
                    </p>
                </div>

                {stage === 'upload' && (
                    <div className="flex max-w-2xl flex-col gap-4">
                        <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                            {t('asset_import.upload.notice', { max: maxRows })}
                        </p>

                        <div>
                            <a
                                href={AssetImportController.template().url}
                                className="text-accent-700 underline"
                            >
                                {t('asset_import.upload.download_template')}
                            </a>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="import-file">
                                {t('asset_import.upload.label')}
                            </Label>
                            <Input
                                id="import-file"
                                type="file"
                                accept=".xlsx"
                                onChange={(event) =>
                                    setFile(event.target.files?.[0] ?? null)
                                }
                            />
                            {uploadError && (
                                <p className="text-destructive text-xs">
                                    {uploadError}
                                </p>
                            )}
                        </div>

                        <div>
                            <Button
                                type="button"
                                disabled={!file || uploadHttp.processing}
                                onClick={upload}
                            >
                                {uploadHttp.processing
                                    ? t('asset_import.upload.uploading')
                                    : t('asset_import.upload.submit')}
                            </Button>
                        </div>
                    </div>
                )}

                {stage === 'mapping' && uploaded && (
                    <div className="flex flex-col gap-6">
                        {uploaded.exceeds_max && (
                            <p className="border-destructive bg-destructive/10 text-destructive border-y-2 px-3 py-2.5 text-[13px]">
                                {t('asset_import.mapping.exceeds_max', {
                                    total: uploaded.total_rows,
                                    max: maxRows,
                                })}
                            </p>
                        )}

                        {uploaded.sheets.map((sheet) => (
                            <div
                                key={sheet.sheet_name}
                                className="border-line flex flex-col gap-2 border-y-2 py-3"
                            >
                                <p className="font-extrabold">
                                    {sheet.subcategory_found
                                        ? sheet.subcategory_label
                                        : t(
                                              'asset_import.mapping.unknown_category',
                                              { sheet: sheet.sheet_name },
                                          )}
                                    {' · '}
                                    {t('asset_import.mapping.row_count', {
                                        count: sheet.row_count,
                                    })}
                                </p>

                                {sheet.subcategory_found && (
                                    <table className="text-sm">
                                        <thead>
                                            <tr>
                                                <th className="p-1 text-left">
                                                    {t(
                                                        'asset_import.mapping.column_header',
                                                    )}
                                                </th>
                                                <th className="p-1 text-left">
                                                    {t(
                                                        'asset_import.mapping.mapped_to',
                                                    )}
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {sheet.headers.map(
                                                (header, index) => (
                                                    <tr key={index}>
                                                        <td className="p-1">
                                                            {header}
                                                        </td>
                                                        <td className="p-1">
                                                            <select
                                                                className="border-line border bg-transparent p-1"
                                                                value={
                                                                    mapping[
                                                                        sheet
                                                                            .sheet_name
                                                                    ]?.[
                                                                        index
                                                                    ] ?? ''
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    changeMapping(
                                                                        sheet.sheet_name,
                                                                        index,
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                            >
                                                                <option value="">
                                                                    {t(
                                                                        'asset_import.mapping.ignore',
                                                                    )}
                                                                </option>
                                                                {sheet.fields.map(
                                                                    (field) => (
                                                                        <option
                                                                            key={
                                                                                field.key
                                                                            }
                                                                            value={
                                                                                field.key
                                                                            }
                                                                        >
                                                                            {
                                                                                field.label
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </select>
                                                        </td>
                                                    </tr>
                                                ),
                                            )}
                                        </tbody>
                                    </table>
                                )}
                            </div>
                        ))}

                        <div className="flex gap-2">
                            <Button
                                type="button"
                                disabled={
                                    uploaded.exceeds_max ||
                                    validateHttp.processing
                                }
                                onClick={runValidation}
                            >
                                {t('asset_import.mapping.submit')}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={cancel}
                            >
                                {t('asset_import.cancel')}
                            </Button>
                        </div>
                    </div>
                )}

                {stage === 'results' && validated && uploaded && (
                    <div className="flex flex-col gap-6">
                        <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                            {t('asset_import.results.summary', {
                                passed: validated.summary.passed,
                                failed: validated.summary.failed,
                            })}
                        </p>

                        {validated.summary.failed > 0 && (
                            <a
                                href={
                                    AssetImportController.failures(
                                        uploaded.session,
                                    ).url
                                }
                                className="text-accent-700 underline"
                            >
                                {t('asset_import.results.download_failures')}
                            </a>
                        )}

                        {validated.sheets.map((sheet) => {
                            const failed = sheet.rows.filter(
                                (row) => row.status === 'fail',
                            );

                            if (failed.length === 0) {
                                return null;
                            }

                            return (
                                <div
                                    key={sheet.sheet_name}
                                    className="border-line flex flex-col gap-2 border-y-2 py-3"
                                >
                                    <p className="font-extrabold">
                                        {sheet.subcategory_label ??
                                            sheet.sheet_name}
                                    </p>
                                    <table className="text-sm">
                                        <thead>
                                            <tr>
                                                <th className="p-1 text-left">
                                                    {t(
                                                        'asset_import.results.row',
                                                    )}
                                                </th>
                                                <th className="p-1 text-left">
                                                    {t(
                                                        'asset_import.results.reasons',
                                                    )}
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {failed.map((row) => (
                                                <tr key={row.row}>
                                                    <td className="p-1 align-top">
                                                        {row.row}
                                                    </td>
                                                    <td className="p-1">
                                                        {row.reasons.join('; ')}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            );
                        })}

                        <div className="flex gap-2">
                            <Button
                                type="button"
                                disabled={
                                    validated.summary.passed === 0 || confirming
                                }
                                onClick={confirm}
                            >
                                {t('asset_import.results.confirm', {
                                    count: validated.summary.passed,
                                })}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={cancel}
                            >
                                {t('asset_import.cancel')}
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
