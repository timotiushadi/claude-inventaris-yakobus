export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

/**
 * Baris tenant dari `TenantAccess::grantedTenantsWithRole()` — dipakai SCR-A02
 * (checkpoint 2.6) dan SCR-A03 Tenant Switcher (checkpoint 2.7).
 */
export type TenantOption = {
    id: string;
    code: string;
    name: string;
    type: string;
    role_name: string | null;
    is_active?: boolean;
};

/** Tenant aktif sesi ini, dikirim `HandleInertiaRequests` (checkpoint 2.7). */
export type ActiveTenant = {
    id: string;
    code: string;
    name: string;
    type: string;
};

export type Auth = {
    user: User;
    active_tenant?: ActiveTenant | null;
    switchable_tenants?: TenantOption[];
};
