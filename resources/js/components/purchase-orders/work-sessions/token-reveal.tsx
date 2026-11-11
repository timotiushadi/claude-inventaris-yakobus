import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';

/**
 * Tampilan tautan dan token sesi kerja SEKALI (checkpoint 6.7c, ADR-0013 butir 4, DA-13-12). Nilai datang dari pemanggil
 * (state lokal dialog) dan tidak disimpan di mana pun oleh komponen ini: tanpa storage, tanpa `history.state`. Isian
 * `readOnly`; "Salin Tautan" memakai Clipboard API, dan bila tidak ada atau ditolak teks tautan dipilih supaya dapat disalin
 * manual, disertai pesan.
 */
export function TokenReveal({ link, token }: { link: string; token: string }) {
    const t = useTranslation();
    const linkRef = useRef<HTMLInputElement>(null);
    const [copied, setCopied] = useState<'idle' | 'copied' | 'fallback'>(
        'idle',
    );

    const select = (input: HTMLInputElement | null) => {
        input?.focus();
        input?.select();
    };

    const copy = async () => {
        try {
            if (!navigator.clipboard?.writeText) {
                throw new Error('clipboard unavailable');
            }

            await navigator.clipboard.writeText(link);
            setCopied('copied');
        } catch {
            select(linkRef.current);
            setCopied('fallback');
        }
    };

    return (
        <div className="grid gap-3">
            <div className="grid gap-1.5">
                <Label htmlFor="work-session-link">
                    {t('work_session.dialog.link_label')}
                </Label>
                <input
                    ref={linkRef}
                    id="work-session-link"
                    readOnly
                    value={link}
                    onFocus={(event) => event.currentTarget.select()}
                    className="bg-surface border-divider text-foreground min-h-11 w-full border px-2.5 py-1.5 font-mono text-xs"
                />
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        onClick={copy}
                        className="min-h-11 flex-1 sm:flex-none"
                    >
                        {t('work_session.dialog.copy')}
                    </Button>
                    <p role="status" className="text-foreground text-xs">
                        {copied === 'copied'
                            ? t('work_session.dialog.copied')
                            : copied === 'fallback'
                              ? t('work_session.dialog.copy_fallback')
                              : ''}
                    </p>
                </div>
            </div>

            <div className="grid gap-1.5">
                <Label htmlFor="work-session-token">
                    {t('work_session.dialog.token_label')}
                </Label>
                <input
                    id="work-session-token"
                    readOnly
                    value={token}
                    onFocus={(event) => event.currentTarget.select()}
                    className="bg-surface border-divider text-foreground min-h-11 w-full border px-2.5 py-1.5 font-mono text-xs"
                />
            </div>
        </div>
    );
}
