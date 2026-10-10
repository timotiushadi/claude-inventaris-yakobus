import { Form } from '@inertiajs/react';
import { useState } from 'react';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import { TENANT_CODE_CLASS } from '@/lib/tenant-colors';
import { useTranslation } from '@/lib/translations';
import { store } from '@/routes/tenant/selection';
import type { ActiveTenant, TenantOption } from '@/types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    activeTenant: ActiveTenant;
    tenants: TenantOption[];
};

/**
 * Isi SCR-A03 (frame Figma node `36:48`, file `imqvNls3MUlzaPLksTmrua`) —
 * pola ST-P9 Panel/Konfirmasi. Peringatan N-02 selalu tampil, bukan cuma
 * setelah tenant dipilih (sesuai frame: satu panel, bukan dua langkah).
 *
 * FOUNDATION.md §6: pindah tenant selalu lewat `AlertDialog`, bukan `Dialog`.
 * `AlertDialogAction` sengaja TIDAK dipakai untuk tombol Pindah — primitif itu
 * menutup panel begitu diklik, padahal ST-P9 mewajibkan panel tetap terbuka
 * selama proses berjalan (Loading) maupun saat gagal (Error). Tombol Pindah
 * di sini adalah submit `Form` biasa yang bergaya sama; panel hanya tertutup
 * lewat `onSuccess` (redirect ke dashboard tenant baru).
 */
export function TenantSwitcherPanel({
    open,
    onOpenChange,
    activeTenant,
    tenants,
}: Props) {
    const t = useTranslation();
    const [selected, setSelected] = useState<string | null>(null);

    const others = tenants.filter((tenant) => !tenant.is_active);

    function handleOpenChange(next: boolean) {
        onOpenChange(next);

        if (!next) {
            setSelected(null);
        }
    }

    return (
        <AlertDialog open={open} onOpenChange={handleOpenChange}>
            <AlertDialogContent data-test="tenant-switcher-panel">
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('tenant_switcher.title')}
                    </AlertDialogTitle>
                </AlertDialogHeader>

                <div className="border-divider bg-surface flex items-center justify-between border px-3 py-2">
                    <div className="flex items-center gap-2.5">
                        <span
                            className={`text-background flex h-6 w-[30px] shrink-0 items-center justify-center font-mono text-xs font-bold ${TENANT_CODE_CLASS[activeTenant.code] ?? 'bg-tenant-sy'}`}
                        >
                            {activeTenant.code}
                        </span>
                        <span className="text-foreground text-sm">
                            {activeTenant.name}
                        </span>
                    </div>
                    <span className="text-accent-800 text-xs font-semibold">
                        {t('tenant_switcher.active_label')}
                    </span>
                </div>

                {others.length === 0 ? (
                    <div
                        className="text-foreground/65 text-xs"
                        data-test="tenant-switcher-empty"
                    >
                        <p className="text-foreground text-sm font-semibold">
                            {t('tenant_switcher.empty_title')}
                        </p>
                        <p className="mt-1">
                            {t('tenant_switcher.empty_message')}
                        </p>
                    </div>
                ) : (
                    others.map((tenant) => (
                        <button
                            key={tenant.id}
                            type="button"
                            onClick={() => setSelected(tenant.id)}
                            aria-pressed={selected === tenant.id}
                            data-test={`tenant-switcher-option-${tenant.code}`}
                            className={`flex w-full items-center gap-2.5 border px-3 py-2 text-left transition-colors ${
                                selected === tenant.id
                                    ? 'border-accent-600 bg-accent/10 border-2'
                                    : 'border-divider hover:bg-ink/[0.07]'
                            }`}
                        >
                            <span
                                className={`text-background flex h-6 w-[30px] shrink-0 items-center justify-center font-mono text-xs font-bold ${TENANT_CODE_CLASS[tenant.code] ?? 'bg-tenant-sy'}`}
                            >
                                {tenant.code}
                            </span>
                            <span className="text-foreground text-sm">
                                {tenant.name}
                            </span>
                        </button>
                    ))
                )}

                <p className="text-foreground/65 text-[11px]">
                    {t('tenant_switcher.warning')}
                </p>

                <AlertDialogFooter>
                    <AlertDialogCancel data-test="tenant-switcher-cancel">
                        {t('tenant_switcher.cancel')}
                    </AlertDialogCancel>
                    <Form
                        {...store.form()}
                        onSuccess={() => {
                            // Keranjang Pemindahan Massal dibuang saat ganti tenant (G-129).
                            clearAllMoveCarts();
                            handleOpenChange(false);
                        }}
                    >
                        {({ processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="tenant_id"
                                    value={selected ?? ''}
                                />
                                <Button
                                    type="submit"
                                    disabled={!selected || processing}
                                    data-test="tenant-switcher-confirm"
                                >
                                    {processing && <Spinner />}
                                    {t('tenant_switcher.confirm')}
                                </Button>
                            </>
                        )}
                    </Form>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
