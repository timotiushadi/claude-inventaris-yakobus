import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { TENANT_CODE_CLASS } from '@/lib/tenant-colors';
import { TenantSwitcherPanel } from './panel';

/**
 * Pemicu SCR-A03 — TEMPORARY sampai App Shell (2.9, `docs/ROADMAP.md` §20)
 * membangun indikator tenant sungguhan (`DropdownMenu` + `Button` per
 * FOUNDATION.md §6). Dipasang di `app-sidebar-header.tsx`; begitu 2.9 jadi,
 * komponen ini DIPINDAH ke indikator tersebut, bukan dibongkar ulang — badge
 * kode tenant dan `TenantSwitcherPanel` yang dipicunya tetap sama.
 *
 * Tidak dirender bila tenant aktif belum ada (`HandleInertiaRequests` hanya
 * mengisi `auth.active_tenant` setelah tenant dipilih, UI Blueprint §0.2).
 */
export function TenantSwitcherTrigger() {
    const { auth } = usePage().props;
    const [open, setOpen] = useState(false);

    if (!auth.active_tenant) {
        return null;
    }

    const { active_tenant: activeTenant, switchable_tenants: tenants = [] } =
        auth;

    return (
        <>
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="gap-2 font-mono"
                onClick={() => setOpen(true)}
                data-test="tenant-switcher-trigger"
            >
                <span
                    className={`text-background flex size-5 shrink-0 items-center justify-center text-[10px] font-bold ${TENANT_CODE_CLASS[activeTenant.code] ?? 'bg-tenant-sy'}`}
                >
                    {activeTenant.code}
                </span>
                {activeTenant.name}
            </Button>

            <TenantSwitcherPanel
                open={open}
                onOpenChange={setOpen}
                activeTenant={activeTenant}
                tenants={tenants}
            />
        </>
    );
}
