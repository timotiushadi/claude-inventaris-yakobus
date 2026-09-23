import { Form, Head } from '@inertiajs/react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';
import { edit } from '@/routes/security';

type PasswordRequirement = {
    key: string;
    replacements?: Record<string, number>;
};

type Props = {
    passwordRules: string;
    passwordRequirements: PasswordRequirement[];
};

/**
 * SCR-A05 — Ubah Kata Sandi. Tanpa RequirePassword/konfirmasi kata sandi
 * tambahan (routes/settings.php, checkpoint 2.8) -- SCR-A10 belum masuk
 * checkpoint manapun.
 *
 * Markup mengikuti frame Figma SCR-A05 (file `imqvNls3MUlzaPLksTmrua`, node
 * `40:17`).
 */
export default function Security(props: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);
    const t = useTranslation();

    return (
        <>
            <Head title={t('password_change.title')} />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('password_change.title')}
                    description={t('password_change.description')}
                />

                <Form
                    {...SecurityController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    resetOnError={[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]}
                    resetOnSuccess
                    onError={(errors) => {
                        if (errors.password) {
                            passwordInput.current?.focus();
                        }

                        if (errors.current_password) {
                            currentPasswordInput.current?.focus();
                        }
                    }}
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="current_password">
                                    {t(
                                        'password_change.current_password_label',
                                    )}
                                </Label>

                                <PasswordInput
                                    id="current_password"
                                    ref={currentPasswordInput}
                                    name="current_password"
                                    className="mt-1 block w-full"
                                    autoComplete="current-password"
                                />

                                <InputError message={errors.current_password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    {t('password_change.password_label')}
                                </Label>

                                <PasswordInput
                                    id="password"
                                    ref={passwordInput}
                                    name="password"
                                    className="mt-1 block w-full"
                                    autoComplete="new-password"
                                    passwordrules={props.passwordRules}
                                />

                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    {t(
                                        'password_change.password_confirmation_label',
                                    )}
                                </Label>

                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    className="mt-1 block w-full"
                                    autoComplete="new-password"
                                    passwordrules={props.passwordRules}
                                />

                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <div className="text-label flex flex-col gap-1">
                                <p>
                                    {t('password_change.requirements_heading')}
                                </p>
                                {props.passwordRequirements.map(
                                    (requirement) => (
                                        <p key={requirement.key}>
                                            &bull;{' '}
                                            {t(
                                                `password_change.${requirement.key}`,
                                                requirement.replacements,
                                            )}
                                        </p>
                                    ),
                                )}
                            </div>

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-password-button"
                                >
                                    {t('password_change.save')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Ubah Kata Sandi',
            href: edit(),
        },
    ],
};
