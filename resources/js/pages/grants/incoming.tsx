import { Head, Link } from '@inertiajs/react';
import IncomingGrantController from '@/actions/App/Http/Controllers/Movements/IncomingGrantController';
import TransferLedgerController from '@/actions/App/Http/Controllers/Movements/TransferLedgerController';
import { ReceiveGrantButton } from '@/components/grants/receive-grant-button';
import type { IncomingGrant } from '@/components/grants/types';
import { HeldChip } from '@/components/transfer-ledger/ledger-steps';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatCalendarDate } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

type Props = {
    incoming: IncomingGrant[];
};

const COLUMNS = [
    'asset',
    'origin',
    'status',
    'closed_on',
    'transfer_number',
    'action',
] as const;

/** Tindakan satu baris: Terima (POST) bila belum ada draft, Lanjutkan Draft bila sudah dibuka; strip bila tak berwenang. */
function RowAction({ grant }: { grant: IncomingGrant }) {
    const t = useTranslation();

    if (grant.draft_href !== null) {
        return (
            <Button asChild variant="outline" className="min-h-11">
                <Link
                    href={grant.draft_href}
                    aria-label={t('grant_receive.continue_aria', {
                        number: grant.transfer_number,
                    })}
                >
                    {t('grant_receive.continue')}
                </Link>
            </Button>
        );
    }

    if (grant.receive_href !== null) {
        return (
            <ReceiveGrantButton
                transferNumber={grant.transfer_number}
                errorTitle={t('grant_receive.error_title')}
            />
        );
    }

    return <span aria-hidden="true">—</span>;
}

function AssetCell({ grant }: { grant: IncomingGrant }) {
    return (
        <span>
            <span className="block font-mono text-xs">
                {grant.asset_number}
            </span>
            <span className="block text-sm whitespace-normal">
                {grant.item_description}
            </span>
        </span>
    );
}

function StatusCell({ grant }: { grant: IncomingGrant }) {
    const t = useTranslation();

    return (
        <span className="grid justify-items-start gap-1.5 whitespace-normal">
            <span>{t(`transfer_ledger.status.${grant.status}`)}</span>
            {grant.held && <HeldChip label={t('grant_receive.held')} />}
        </span>
    );
}

function ClosedOn({ grant }: { grant: IncomingGrant }) {
    return grant.closed_on === null ? (
        <span aria-hidden="true">—</span>
    ) : (
        <time dateTime={grant.closed_on}>
            {formatCalendarDate(grant.closed_on)}
        </time>
    );
}

/**
 * SCR-F13 Terima Hibah (`grant_receive`), checkpoint 5.6b, SISI TUJUAN (ADR-0012 butir 5, BR-145).
 * Bukan layar pencatatan: daftar hibah yang sudah Ditutup di Asal dan menunggu diterima, dengan tombol
 * Terima per baris yang membuka draft Input Tunggal (SCR-C04) berisi data hibah. Hanya cuplikan dari Buku
 * (nomor perpindahan, nomor aset asal, uraian, kode tenant asal, tanggal); tanpa BA, ruangan asal, pelaku,
 * dan id. Tenant ini bukan penandatangan BA (panel penegas). Desktop berupa tabel, ponsel kartu vertikal
 * (FOUNDATION §7), 44px. Dua keadaan: ada hibah, atau kosong positif dengan langkah berikutnya (ST-P1).
 */
export default function GrantIncoming({ incoming }: Props) {
    const t = useTranslation();

    return (
        <>
            <Head title={t('grant_receive.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="grid gap-1">
                        <h1 className="text-h5 text-foreground font-extrabold">
                            {t('grant_receive.title')}
                        </h1>
                        <p className="text-foreground text-[13px]">
                            {t('grant_receive.subtitle')}
                        </p>
                    </div>
                    <Button asChild variant="outline" className="min-h-11">
                        <Link href={TransferLedgerController.index()}>
                            {t('grant_receive.ledger_link')}
                        </Link>
                    </Button>
                </div>

                <section
                    aria-label={t('grant_receive.notice.title')}
                    className="bg-surface text-foreground grid max-w-3xl gap-1 px-3 py-2.5 text-[13px]"
                >
                    <p className="font-bold">
                        {t('grant_receive.notice.title')}
                    </p>
                    <ul className="list-disc pl-5">
                        <li>{t('grant_receive.notice.signer')}</li>
                        <li>{t('grant_receive.notice.new_number')}</li>
                        <li>{t('grant_receive.notice.origin_untouched')}</li>
                    </ul>
                </section>

                {incoming.length === 0 ? (
                    <div className="grid justify-items-center gap-3 py-8 text-center">
                        <h2 className="text-foreground text-sm font-bold">
                            {t('grant_receive.empty.title')}
                        </h2>
                        <p className="text-foreground max-w-prose text-sm">
                            {t('grant_receive.empty.body')}
                        </p>
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href={TransferLedgerController.index()}>
                                {t('grant_receive.ledger_link')}
                            </Link>
                        </Button>
                    </div>
                ) : (
                    <>
                        <div className="hidden md:block">
                            <Table>
                                <caption className="sr-only">
                                    {t('grant_receive.caption')}
                                </caption>
                                <TableHeader>
                                    <TableRow>
                                        {COLUMNS.map((column) => (
                                            <TableHead key={column} scope="col">
                                                {t(
                                                    `grant_receive.columns.${column}`,
                                                )}
                                            </TableHead>
                                        ))}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {incoming.map((grant) => (
                                        <TableRow
                                            key={grant.transfer_number}
                                            className="min-h-11"
                                        >
                                            <TableCell className="align-top">
                                                <AssetCell grant={grant} />
                                            </TableCell>
                                            <TableCell className="align-top">
                                                {grant.counterparty_code}
                                            </TableCell>
                                            <TableCell className="align-top">
                                                <StatusCell grant={grant} />
                                            </TableCell>
                                            <TableCell className="align-top whitespace-nowrap">
                                                <ClosedOn grant={grant} />
                                            </TableCell>
                                            <TableCell className="align-top font-mono text-xs">
                                                {grant.transfer_number}
                                            </TableCell>
                                            <TableCell className="align-top whitespace-normal">
                                                <RowAction grant={grant} />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        <ul className="grid gap-3 md:hidden">
                            {incoming.map((grant) => (
                                <li
                                    key={grant.transfer_number}
                                    className="border-divider grid min-h-11 gap-1.5 border-b pb-2.5"
                                >
                                    <AssetCell grant={grant} />
                                    <p className="text-foreground text-[13px]">
                                        {t('grant_receive.from', {
                                            code: grant.counterparty_code,
                                        })}
                                    </p>
                                    <StatusCell grant={grant} />
                                    <p className="text-foreground text-[13px]">
                                        {t('grant_receive.columns.closed_on')}
                                        {': '}
                                        <ClosedOn grant={grant} />
                                    </p>
                                    <p className="text-foreground/70 font-mono text-xs">
                                        {grant.transfer_number}
                                    </p>
                                    <RowAction grant={grant} />
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
        </>
    );
}

GrantIncoming.layout = {
    breadcrumbs: [
        {
            titleKey: 'grant_receive.title',
            href: IncomingGrantController.index(),
        },
    ],
};
