import { Head, Link, useForm } from '@inertiajs/react';
import { useId, useRef } from 'react';
import type { FormEvent } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import AssetGrantController from '@/actions/App/Http/Controllers/Assets/AssetGrantController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { formatRupiahExact } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    asset: {
        id: string;
        asset_number: string;
        name: string;
        name_note: string | null;
        room: string;
        status: string;
        acquisition_value: string | null;
        book_value_accounting: string | null;
        book_value_tax: string | null;
    };
    /** Alasan terhalang dari server (satu sumber aturan); hanya petunjuk, penolakan sebenarnya tetap dari server. */
    grant_blocked_reason: string | null;
    target_tenants: { id: string; code: string; name: string }[];
    defaults: { to_tenant_id: string | null };
};

const FIELD_KEYS = ['to_tenant_id'];

/**
 * SCR-F08 Hibah Antar Tenant (`grant_create`), checkpoint 5.6a. Halaman, bukan wizard
 * (penyimpangan sadar sepola G-109): dibuka dari Detail Aset, memilih satu tenant tujuan, lalu
 * menerbitkan BA Hibah draft. Aset asal TIDAK berubah oleh pengajuan; Dihibahkan baru terpasang
 * saat BA final diunggah di SCR-F12. Panel penegas memakai `bg-surface` (bukan amber: ia
 * penjelasan, bukan peringatan). Terhalang aturan bisnis = tombol nonaktif BERALASAN
 * (`aria-disabled`, tetap dapat difokus); server tetap menegakkan semua aturan saat simpan.
 * Setelah sukses server mengalihkan ke SCR-F12.
 */
export default function GrantCreate({
    asset,
    grant_blocked_reason: blockedReason,
    target_tenants: targets,
    defaults,
}: Props) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    const form = useForm({ to_tenant_id: defaults.to_tenant_id ?? '' });
    const { data, setData, errors } = form;
    const blocked = blockedReason !== null;
    const chosen = targets.some((target) => target.id === data.to_tenant_id);
    const busy = form.processing;
    const id = (name: string) => `${uid}-${name}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        // Kirim ganda dan terhalang diabaikan; alasan terhalang sudah tampil.
        if (busy || submitting.current || blocked || !chosen) {
            return;
        }

        submitting.current = true;

        form.post(AssetGrantController.store(asset.id).url, {
            preserveScroll: true,
            onFinish: () => {
                submitting.current = false;
            },
        });
    };

    const summary: [string, string][] = [
        [t('grant_create.summary.number'), asset.asset_number],
        [
            t('grant_create.summary.name'),
            asset.name_note ? `${asset.name} (${asset.name_note})` : asset.name,
        ],
        [t('grant_create.summary.room'), asset.room],
        [t('grant_create.summary.status'), asset.status],
        [
            t('grant_create.summary.acquisition_value'),
            formatRupiahExact(asset.acquisition_value),
        ],
        [
            t('grant_create.summary.book_value'),
            formatRupiahExact(asset.book_value_accounting),
        ],
    ];

    return (
        <>
            <Head title={t('grant_create.title')} />

            <div className="flex h-full max-w-[760px] flex-1 flex-col gap-5 p-4">
                <div className="grid gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('grant_create.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('grant_create.subtitle')}
                    </p>
                </div>

                <section
                    aria-labelledby={id('summary-title')}
                    className="grid gap-2"
                >
                    <h2
                        id={id('summary-title')}
                        className="text-foreground text-sm font-extrabold"
                    >
                        {t('grant_create.summary.title')}
                    </h2>
                    <dl className="grid gap-2 sm:grid-cols-2">
                        {summary.map(([label, value]) => (
                            <div key={label} className="grid gap-0.5">
                                <dt className="text-foreground/70 text-xs">
                                    {label}
                                </dt>
                                <dd className="text-foreground text-sm">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <section
                    aria-labelledby={id('notice-title')}
                    className="bg-surface grid gap-1.5 px-3 py-2.5"
                >
                    <h2
                        id={id('notice-title')}
                        className="text-foreground text-[13px] font-bold"
                    >
                        {t('grant_create.notice.title')}
                    </h2>
                    <ul className="text-foreground list-disc pl-5 text-[13px]">
                        {(
                            [
                                'archive',
                                'new_number',
                                'signers',
                                'not_copied',
                                'still_free',
                            ] as const
                        ).map((key) => (
                            <li key={key}>{t(`grant_create.notice.${key}`)}</li>
                        ))}
                    </ul>
                </section>

                {blocked && (
                    <div
                        id={id('blocked')}
                        className="bg-surface text-foreground grid gap-1 px-3 py-2.5 text-[13px]"
                    >
                        <p className="font-bold">
                            {t('grant_create.blocked_title')}
                        </p>
                        <p>{blockedReason}</p>
                    </div>
                )}

                <form
                    onSubmit={submit}
                    className="flex flex-col gap-5"
                    noValidate
                >
                    <FormErrorBox
                        title={t('grant_create.error_title')}
                        messages={formLevelErrors(errors, FIELD_KEYS)}
                    />

                    <Field>
                        <Label htmlFor={id('to_tenant_id')}>
                            {t('grant_create.target.label')}
                        </Label>
                        {targets.length > 0 ? (
                            <select
                                id={id('to_tenant_id')}
                                value={data.to_tenant_id}
                                onChange={(event) =>
                                    setData('to_tenant_id', event.target.value)
                                }
                                required
                                aria-invalid={
                                    errors.to_tenant_id ? true : undefined
                                }
                                aria-describedby={
                                    errors.to_tenant_id
                                        ? id('to_tenant_id-error')
                                        : undefined
                                }
                                className={cn(
                                    fieldClass,
                                    errors.to_tenant_id && invalidClass,
                                )}
                            >
                                <option value="">
                                    {t('grant_create.target.placeholder')}
                                </option>
                                {targets.map((target) => (
                                    <option key={target.id} value={target.id}>
                                        {`${target.code} · ${target.name}`}
                                    </option>
                                ))}
                            </select>
                        ) : (
                            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                                {t('grant_create.target.none')}
                            </p>
                        )}
                        <InputError
                            id={id('to_tenant_id-error')}
                            className="text-xs"
                            message={errors.to_tenant_id}
                        />
                    </Field>

                    <div className="flex flex-wrap justify-end gap-2">
                        <Button
                            asChild
                            variant="outline"
                            className="min-h-11 flex-1 sm:flex-none"
                        >
                            <Link href={AssetController.show(asset.id)}>
                                {t('grant_create.back')}
                            </Link>
                        </Button>
                        <Button
                            type="submit"
                            disabled={busy || !chosen}
                            aria-disabled={blocked || undefined}
                            aria-describedby={
                                blocked ? id('blocked') : undefined
                            }
                            className="aria-disabled:hover:bg-primary min-h-11 flex-1 disabled:opacity-45 aria-disabled:opacity-45 sm:flex-none"
                        >
                            {busy
                                ? t('grant_create.submitting')
                                : t('grant_create.submit')}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}

GrantCreate.layout = (props: { asset: { id: string } }) => ({
    breadcrumbs: [
        { titleKey: 'asset_breadcrumb.asset', href: AssetController.index() },
        {
            titleKey: 'asset_breadcrumb.detail',
            href: AssetController.show(props.asset.id),
        },
        {
            titleKey: 'grant_create.title',
            href: AssetGrantController.create(props.asset.id),
        },
    ],
});
