import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { TenantIndicator } from '@/components/tenant-indicator';
import { TenantSwitcherPanel } from './panel';

/**
 * Indikator Tenant Aktif (K-03) yang memicu SCR-A03 -- wajib di setiap layar
 * aplikasi (UI Blueprint §0.2, §4.1 desktop, §4.2 mobile). Dipakai bersama
 * oleh top bar desktop dan header mobile sejak App Shell (checkpoint 2.9).
 *
 * Tidak dirender bila tenant aktif belum ada (`HandleInertiaRequests` hanya
 * mengisi `auth.active_tenant` setelah tenant dipilih, UI Blueprint §0.2).
 * Bila pengguna hanya memegang satu tenant, indikator tetap tampil tapi
 * tanpa `onClick` -- tidak dapat diklik, chevron tidak dirender (spesifikasi
 * komponen "Indikator Tenant Aktif" di Figma, node `14:35`).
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
            <TenantIndicator
                code={activeTenant.code}
                name={activeTenant.name}
                onClick={tenants.length > 1 ? () => setOpen(true) : undefined}
            />

            <TenantSwitcherPanel
                open={open}
                onOpenChange={setOpen}
                activeTenant={activeTenant}
                tenants={tenants}
            />
        </>
    );
}
