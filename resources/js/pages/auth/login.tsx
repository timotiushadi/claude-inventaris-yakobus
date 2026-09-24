import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/lib/translations';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

/** Kelas input mengikuti kotak input Figma: `bg-surface`, tanpa bayangan/h-9 tetap. */
const FIELD_INPUT_CLASS =
    'border-divider bg-surface h-auto rounded-none px-3 py-2 text-[13px] shadow-none placeholder:text-foreground/50';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

/**
 * SCR-A01 — markup mengikuti frame Figma apa adanya (file
 * `imqvNls3MUlzaPLksTmrua`, node `35:17`). Lockup merek ada di dalam kartu
 * itu sendiri; lihat `resources/js/layouts/login-layout.tsx` untuk bingkai
 * kotak-di-tengahnya.
 */
export default function Login({ status, canResetPassword }: Props) {
    const t = useTranslation();

    return (
        <>
            <Head title={t('login.title')} />

            <div className="flex items-center gap-2">
                <div className="bg-primary size-8 shrink-0" />
                <p className="text-h5 text-foreground font-extrabold">
                    {appName}
                </p>
            </div>

            {/* Satu panel untuk dua pesan yang sama-sama netral: tautan reset
                kata sandi sudah dikirim, dan sesi diputus karena akunnya
                dinonaktifkan. Polanya "Panel penegas" FOUNDATION.md §5 —
                fondasi tidak memuat warna sukses, jadi tidak ada hijau di sini. */}
            {status && (
                <div className="bg-surface flex gap-2 px-3 py-2.5 text-[13px]">
                    {status}
                </div>
            )}

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex w-full flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="flex flex-col gap-1">
                            <Label
                                htmlFor="email"
                                className="text-label font-semibold"
                            >
                                {t('login.email_label')}
                            </Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoFocus
                                tabIndex={1}
                                autoComplete="email"
                                placeholder={t('login.email_placeholder')}
                                className={FIELD_INPUT_CLASS}
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div className="flex flex-col gap-1">
                            <Label
                                htmlFor="password"
                                className="text-label font-semibold"
                            >
                                {t('login.password_label')}
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                tabIndex={2}
                                autoComplete="current-password"
                                placeholder={t('login.password_placeholder')}
                                className={FIELD_INPUT_CLASS}
                            />
                            <InputError message={errors.password} />
                        </div>

                        <div className="flex items-center gap-1.5">
                            <Checkbox
                                id="remember"
                                name="remember"
                                tabIndex={3}
                                className="border-divider rounded-none border-[1.5px]"
                            />
                            <Label
                                htmlFor="remember"
                                className="text-label font-normal"
                            >
                                {t('login.remember')}
                            </Label>
                        </div>

                        <Button
                            type="submit"
                            className="text-h4 h-auto w-full py-2 font-extrabold shadow-none"
                            tabIndex={4}
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            {t('login.submit')}
                        </Button>

                        {canResetPassword && (
                            <Link
                                href={request()}
                                tabIndex={5}
                                className="text-accent-700 block w-full text-center text-xs hover:underline"
                            >
                                {t('login.forgot_password')}
                            </Link>
                        )}
                    </>
                )}
            </Form>
        </>
    );
}

// Judul dan deskripsi diberikan sebagai kunci, bukan teks jadi: dipakai untuk
// tag <Head> di atas (ADR-0010). Halaman ini punya layout khusus
// (`login-layout.tsx`), bukan `AuthLayout`, jadi properti `.layout` statis
// tidak dipakai lagi di sini.
