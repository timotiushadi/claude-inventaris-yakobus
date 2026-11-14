import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from '@/lib/translations';
import { ActionFeedback } from '../../action-feedback';
import { portalPost } from '../../portal-http';
import { PortalQrCamera } from '../../portal-qr-camera';
import { ActionButton, LinkButton, TextLink } from '../../portal-ui';
import { portalUrls } from '../../portal-urls';
import { usePortalAction } from '../../use-portal-action';

type ScanAnswer = {
    result?: string;
    asset_number?: string;
    state?: string;
};

type Outcome =
    | { kind: 'not_in_po' }
    | { kind: 'not_asset_code' }
    | { kind: 'existing'; assetNumber: string; state: string };

/**
 * SCR-H03 (checkpoint 6.8c, ADR-0013 butir 3): pindai atau ketik nomor aset. Kode dikirim MENTAH (klien tidak
 * memangkas, mengubah huruf, atau mengurainya; server yang menggolongkan) dan navigasi memakai `asset_number`
 * dari JAWABAN, bukan ketikan. Satu permintaan pindai berjalan pada satu waktu dan pembacaan kamera berhenti
 * selama menunggu (DA-6.8c-2). Aset yang sudah berjalan atau selesai tetap di halaman ini dengan tombol Buka
 * (Q3 = B). Tanpa kamera yang bisa dipakai, isian manual tetap ada.
 */
export default function PortalScan({ po_number }: { po_number: string }) {
    const t = useTranslation();
    const action = usePortalAction<ScanAnswer>();
    const [code, setCode] = useState('');
    const [outcome, setOutcome] = useState<Outcome | null>(null);
    const emptyId = useId();
    const cooldownId = useId();
    const [answeredCode, setAnsweredCode] = useState<string | null>(null);

    const resolve = (raw: string): void => {
        void action.run(
            (signal) =>
                portalPost<ScanAnswer>(portalUrls.scan, { code: raw }, signal),
            {
                reload: false,
                onSuccess: (data) => {
                    setAnsweredCode(raw);

                    if (
                        data.result === 'in_po' &&
                        typeof data.asset_number === 'string'
                    ) {
                        if (data.state === 'not_started') {
                            router.visit(portalUrls.item(data.asset_number));

                            return;
                        }

                        setOutcome({
                            kind: 'existing',
                            assetNumber: data.asset_number,
                            state: data.state ?? 'in_progress',
                        });

                        return;
                    }

                    setOutcome({
                        kind:
                            data.result === 'not_asset_code'
                                ? 'not_asset_code'
                                : 'not_in_po',
                    });
                },
            },
        );
    };

    const submitManual = (event: FormEvent): void => {
        event.preventDefault();

        if (code !== '' && !action.pending) {
            setOutcome(null);
            resolve(code);
        }
    };

    const emptyCode = code === '';

    return (
        <>
            <header className="flex flex-col gap-1">
                <h1 className="text-h4">{t('scan.heading')}</h1>
                <p className="text-label font-mono break-all text-neutral-700">
                    {po_number}
                </p>
            </header>

            <PortalQrCamera
                paused={action.pending}
                rejectedCode={answeredCode}
                onDetected={(detected) => {
                    setOutcome(null);
                    resolve(detected);
                }}
            />

            <form
                onSubmit={submitManual}
                className="flex flex-col gap-2"
                noValidate
            >
                <label htmlFor="portal-scan-code" className="text-label">
                    {t('scan.manual_label')}
                </label>
                <input
                    id="portal-scan-code"
                    name="code"
                    type="text"
                    value={code}
                    autoComplete="off"
                    autoCapitalize="characters"
                    autoCorrect="off"
                    spellCheck={false}
                    enterKeyHint="go"
                    onChange={(event) => setCode(event.target.value)}
                    onFocus={(event) =>
                        event.currentTarget.scrollIntoView?.({
                            block: 'center',
                        })
                    }
                    className="border-divider bg-background text-body min-h-11 w-full min-w-0 border px-3 font-mono"
                />
                <ActionButton
                    type="submit"
                    inactive={
                        emptyCode || action.pending || action.cooldown > 0
                    }
                    reasonId={
                        emptyCode
                            ? emptyId
                            : action.cooldown > 0
                              ? cooldownId
                              : undefined
                    }
                >
                    {t('scan.manual_submit')}
                </ActionButton>
                {emptyCode && (
                    <p id={emptyId} className="text-label text-neutral-700">
                        {t('scan.manual_empty')}
                    </p>
                )}
            </form>

            <div aria-live="polite" className="flex flex-col gap-2">
                {action.pending && (
                    <p className="text-label text-neutral-700">
                        {t('scan.checking')}
                    </p>
                )}
                {outcome?.kind === 'not_in_po' && (
                    <p className="bg-surface px-3 py-2.5 text-[13px]">
                        {t('scan.not_in_po')}
                    </p>
                )}
                {outcome?.kind === 'not_asset_code' && (
                    <p className="bg-surface px-3 py-2.5 text-[13px]">
                        {t('scan.not_asset_code')}
                    </p>
                )}
                {outcome?.kind === 'existing' && (
                    <div className="bg-surface flex flex-col gap-2 px-3 py-2.5 text-[13px]">
                        <p>
                            {outcome.state === 'finished'
                                ? t('scan.already_finished')
                                : t('scan.already_in_progress')}
                        </p>
                        <LinkButton
                            href={portalUrls.item(outcome.assetNumber)}
                            variant="secondary"
                        >
                            {t('scan.open')}
                        </LinkButton>
                    </div>
                )}
            </div>

            <ActionFeedback action={action} cooldownId={cooldownId} />

            <TextLink href={portalUrls.workList}>
                {t('common.back_to_list')}
            </TextLink>
        </>
    );
}
