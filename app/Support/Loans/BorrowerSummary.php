<?php

namespace App\Support\Loans;

use App\Models\Borrower;
use LogicException;

/**
 * SATU bentuk ringkasan Peminjam yang dikirim ke layar (checkpoint 5.5b, G-163):
 * `{name, institution, internal_tenant: {code} | null}`. Dipakai Daftar Peminjaman,
 * Riwayat Pemindahan, panel peminjaman di Detail Aset/kartu scan, dan Master Peminjam.
 * `internal_tenant` terisi bagi Peminjam "Internal" (penanda "Internal · {kode}"); kode
 * tenant sasaran tetap terbaca walau tenantnya kelak terhapus lunak
 * ({@see Borrower::internalTenant()}). Telepon dan alamat TIDAK pernah ikut.
 *
 * JEBAKAN: eager load `borrower:id,name,institution` tanpa `internal_tenant_id` membuat
 * relasi `internalTenant` diam-diam null. Pakai {@see self::with()} supaya daftar kolom
 * dan relasinya selalu berpasangan.
 */
final class BorrowerSummary
{
    /** Kolom Peminjam yang wajib dimuat agar ringkasan lengkap. */
    public const COLUMNS = 'id,name,institution,internal_tenant_id';

    /**
     * Daftar eager load untuk relasi Peminjam pada `$relation` (mis. `borrower`, `openLoan.borrower`).
     *
     * @return list<string>
     */
    public static function with(string $relation = 'borrower'): array
    {
        return ["{$relation}:".self::COLUMNS, "{$relation}.internalTenant:id,code"];
    }

    /**
     * @return array{name: string, institution: string, internal_tenant: array{code: string}|null}
     */
    public static function for(Borrower $borrower): array
    {
        if ($borrower->internal_tenant_id !== null && ! $borrower->relationLoaded('internalTenant')) {
            throw new LogicException('Relasi internalTenant Peminjam belum dimuat; pakai BorrowerSummary::with() agar kode tenant tidak diam-diam hilang.');
        }

        $tenant = $borrower->internal_tenant_id === null ? null : $borrower->internalTenant;

        return [
            'name' => $borrower->name,
            'institution' => $borrower->institution,
            'internal_tenant' => $tenant === null ? null : ['code' => $tenant->code],
        ];
    }
}
