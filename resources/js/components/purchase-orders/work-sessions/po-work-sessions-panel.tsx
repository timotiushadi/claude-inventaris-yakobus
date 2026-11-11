import { router } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import type { MouseEvent } from 'react';
import type { WorkSessionRow } from '@/components/purchase-orders/types';
import { WorkSessionCloseDialog } from '@/components/purchase-orders/work-sessions/work-session-close-dialog';
import { WorkSessionOpenDialog } from '@/components/purchase-orders/work-sessions/work-session-open-dialog';
import { WorkSessionReissueDialog } from '@/components/purchase-orders/work-sessions/work-session-reissue-dialog';
import { Button } from '@/components/ui/button';
import { formatCalendarDate, formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

type Props = {
    order: { id: string; po_number: string };
    sessions: WorkSessionRow[];
    /** Alasan Buka Sesi nonaktif (status PO atau sesi berjalan) dari server; null bila boleh. */
    openBlockedReason: string | null;
};

type Target = { orderId: string; sessionId: string; spk: string };
type DialogKind = 'open' | 'close' | 'reissue';

/** Prop yang dimuat ulang sesudah tulisan sesi (daftar, sesi berjalan untuk SCR-G15, dan petunjuk Buka). */
const REFRESH_PROPS = [
    'work_sessions',
    'open_work_session',
    'open_blocked_reason',
];

/**
 * Tab Sesi Kerja di Detail PO (SCR-G09, checkpoint 6.7c, G-320..G-324). Daftar dirender SATU set DOM; dialog hidup di
 * tingkat panel (saudara daftar), id sesi dibekukan saat dialog dibuka. Keadaan sesi, tanggal batas, dan sisa hari HANYA
 * dibaca dari server (`state`, `deadline_date`, `days_remaining`): klien tidak menghitung umur atau batas waktu sesi. Aksi
 * yang tak boleh nonaktif beralasan (`aria-disabled` + alasan terlihat). Nomor SPK dirender sebagai teks.
 */
export function PoWorkSessionsPanel({
    order,
    sessions,
    openBlockedReason,
}: Props) {
    const t = useTranslation();
    const headingId = useId();
    const openReasonId = useId();
    const headingRef = useRef<HTMLHeadingElement>(null);
    const triggerRef = useRef<HTMLElement | null>(null);
    const [dialog, setDialog] = useState<DialogKind | null>(null);
    const [target, setTarget] = useState<Target | null>(null);

    // `reload` mempertahankan state dan gulir secara bawaan.
    const refresh = () => router.reload({ only: REFRESH_PROPS });

    const openDialog = (
        kind: DialogKind,
        event: MouseEvent<HTMLElement>,
        next?: Target,
    ) => {
        triggerRef.current = event.currentTarget;

        if (next !== undefined) {
            setTarget(next);
        }

        setDialog(kind);
    };

    const closeDialog = (closedSession = false) => {
        // Sesi yang baru ditutup menghapus tombolnya dari daftar: fokus pindah ke judul tab.
        if (closedSession) {
            triggerRef.current = headingRef.current;
        }

        setDialog(null);
    };

    const expiring = sessions.filter((session) => session.state === 'expiring');

    return (
        <section aria-labelledby={headingId} className="grid gap-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <h2
                    id={headingId}
                    ref={headingRef}
                    tabIndex={-1}
                    className="text-foreground text-sm font-extrabold"
                >
                    {t('work_session.panel.title')}
                </h2>

                <div className="grid max-w-80 justify-items-start gap-1">
                    <Button
                        type="button"
                        variant={
                            openBlockedReason === null ? 'default' : 'outline'
                        }
                        aria-disabled={openBlockedReason !== null || undefined}
                        aria-describedby={
                            openBlockedReason !== null
                                ? openReasonId
                                : undefined
                        }
                        onClick={(event) => {
                            if (openBlockedReason !== null) {
                                event.preventDefault();

                                return;
                            }

                            openDialog('open', event);
                        }}
                        className="min-h-11 aria-disabled:opacity-45"
                    >
                        {t('work_session.panel.open')}
                    </Button>
                    {openBlockedReason !== null && (
                        <p
                            id={openReasonId}
                            className="text-foreground text-xs"
                        >
                            {openBlockedReason}
                        </p>
                    )}
                </div>
            </div>

            <p
                role="note"
                className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
            >
                {t('work_session.panel.intro')}
            </p>

            {expiring.length > 0 && (
                <div
                    role="note"
                    className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex gap-2 border-y-2 px-3 py-2.5 text-[13px]"
                >
                    <TriangleAlert
                        aria-hidden="true"
                        className="mt-0.5 size-4 shrink-0"
                    />
                    <div className="grid gap-1">
                        <p className="font-extrabold">
                            {t('work_session.panel.warning_title')}
                        </p>
                        {expiring.map((session) => (
                            <p key={session.id}>
                                {t('work_session.panel.warning', {
                                    spk: session.spk_number,
                                    date: formatCalendarDate(
                                        session.deadline_date,
                                    ),
                                    days: session.days_remaining ?? 0,
                                })}
                            </p>
                        ))}
                    </div>
                </div>
            )}

            {sessions.length === 0 ? (
                <p className="text-foreground text-sm">
                    {t('work_session.panel.empty')}
                </p>
            ) : (
                <ul
                    aria-label={t('work_session.panel.list_label')}
                    className="grid gap-3"
                >
                    {sessions.map((session) => (
                        <SessionItem
                            key={session.id}
                            session={session}
                            onClose={(event) =>
                                openDialog('close', event, {
                                    orderId: order.id,
                                    sessionId: session.id,
                                    spk: session.spk_number,
                                })
                            }
                            onReissue={(event) =>
                                openDialog('reissue', event, {
                                    orderId: order.id,
                                    sessionId: session.id,
                                    spk: session.spk_number,
                                })
                            }
                        />
                    ))}
                </ul>
            )}

            <WorkSessionOpenDialog
                open={dialog === 'open'}
                onOpenChange={(next) => {
                    if (!next) {
                        closeDialog();
                    }
                }}
                order={{ id: order.id, po_number: order.po_number }}
                onChanged={refresh}
                restoreFocusTo={triggerRef}
            />

            {target !== null && (
                <>
                    <WorkSessionCloseDialog
                        open={dialog === 'close'}
                        onClose={closeDialog}
                        target={target}
                        onChanged={refresh}
                        restoreFocusTo={triggerRef}
                    />
                    <WorkSessionReissueDialog
                        open={dialog === 'reissue'}
                        onClose={() => closeDialog()}
                        target={target}
                        onChanged={refresh}
                        restoreFocusTo={triggerRef}
                    />
                </>
            )}
        </section>
    );
}

function SessionItem({
    session,
    onClose,
    onReissue,
}: {
    session: WorkSessionRow;
    onClose: (event: MouseEvent<HTMLElement>) => void;
    onReissue: (event: MouseEvent<HTMLElement>) => void;
}) {
    const t = useTranslation();
    const reasonId = useId();
    const live = session.state === 'open' || session.state === 'expiring';
    const stale = session.state === 'expired';
    const stateLabel =
        session.state === 'closed' && session.closed_reason !== null
            ? t(`work_session.panel.closed_reasons.${session.closed_reason}`)
            : t(`work_session.panel.states.${session.state}`);

    const rows: [string, string][] = [
        [
            t('work_session.panel.session_date'),
            session.session_date === null
                ? t('work_session.panel.empty_value')
                : formatCalendarDate(session.session_date),
        ],
        [
            t('work_session.panel.opened_at'),
            formatDateTimeWib(session.opened_at),
        ],
        [
            t('work_session.panel.first_work_at'),
            session.first_work_at === null
                ? t('work_session.panel.empty_value')
                : formatDateTimeWib(session.first_work_at),
        ],
    ];

    if (session.state !== 'closed') {
        rows.push([
            t('work_session.panel.deadline'),
            live
                ? t('work_session.panel.deadline_value', {
                      date: formatCalendarDate(session.deadline_date),
                      days: session.days_remaining ?? 0,
                  })
                : formatCalendarDate(session.deadline_date),
        ]);
    }

    if (session.closed_at !== null) {
        rows.push([
            t('work_session.panel.closed_at'),
            formatDateTimeWib(session.closed_at),
        ]);
    }

    return (
        <li className="border-divider grid gap-2 border-b pb-3">
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <p className="text-foreground text-[13px]">
                    <span className="text-foreground/70">
                        {t('work_session.panel.spk')}:{' '}
                    </span>
                    <span className="font-mono font-bold break-all">
                        {session.spk_number}
                    </span>
                </p>
                <p className="text-foreground text-[13px] font-bold">
                    {stateLabel}
                </p>
            </div>

            <dl className="text-foreground grid gap-0.5 text-[13px]">
                {rows.map(([label, value]) => (
                    <div key={label} className="flex flex-wrap gap-x-1.5">
                        <dt className="text-foreground/70">{label}:</dt>
                        <dd>{value}</dd>
                    </div>
                ))}
            </dl>

            {(live || stale) && (
                <div
                    role="group"
                    aria-label={t('work_session.panel.actions_label', {
                        spk: session.spk_number,
                    })}
                    className="grid gap-1"
                >
                    <div className="flex flex-wrap gap-2">
                        <SessionAction
                            label={t('work_session.panel.close')}
                            blocked={stale}
                            reasonId={reasonId}
                            onClick={onClose}
                        />
                        <SessionAction
                            label={t('work_session.panel.reissue')}
                            blocked={stale}
                            reasonId={reasonId}
                            onClick={onReissue}
                        />
                    </div>
                    {stale && (
                        <p id={reasonId} className="text-foreground text-xs">
                            {t('work_session.panel.expired_reason')}
                        </p>
                    )}
                </div>
            )}
        </li>
    );
}

function SessionAction({
    label,
    blocked,
    reasonId,
    onClick,
}: {
    label: string;
    blocked: boolean;
    reasonId: string;
    onClick: (event: MouseEvent<HTMLElement>) => void;
}) {
    return (
        <Button
            type="button"
            variant="outline"
            aria-disabled={blocked || undefined}
            aria-describedby={blocked ? reasonId : undefined}
            onClick={(event) => {
                if (blocked) {
                    event.preventDefault();

                    return;
                }

                onClick(event);
            }}
            className="min-h-11 aria-disabled:opacity-45"
        >
            {label}
        </Button>
    );
}
