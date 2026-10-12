<?php

namespace App\Rules;

use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Aturan `borrowers.internal_tenant_id` (BR-155, G-164, ADR-0012), checkpoint 5.5a.
 * Berjalan juga untuk nilai kosong (`$implicit`), karena mencabut penanda pada Peminjam yang
 * masih punya peminjaman terbuka harus ditolak. Aturannya:
 *  - tenant sasaran harus ada dan aktif;
 *  - tidak boleh sama dengan tenant aktif (meminjam ke diri sendiri tidak masuk akal);
 *  - paling banyak SATU Peminjam Internal aktif (belum dibuang) per tenant sasaran, dijaga
 *    aplikasi, bukan UNIQUE database;
 *  - nilai tidak boleh berubah (atau dicabut) selama Peminjam masih punya peminjaman terbuka
 *    (default arsitek, G-165 butir c).
 * Cakupan tenant Peminjam datang dari global scope model.
 */
class InternalBorrowerTenant implements ValidationRule
{
    public bool $implicit = true;

    /**
     * @param  bool  $willBeActive  apakah Peminjam akan aktif sesudah disimpan
     */
    public function __construct(
        private readonly ?Borrower $current,
        private readonly bool $willBeActive,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $target = is_string($value) && $value !== '' ? $value : null;

        if ($this->current !== null && $this->current->internal_tenant_id !== $target
            && AssetLoan::query()->open()->where('borrower_id', $this->current->id)->exists()) {
            $fail('validation.custom.borrower_internal.has_open_loans')->translate();

            return;
        }

        if ($target === null) {
            return;
        }

        // Nilai yang tidak berubah tidak diperiksa ulang (tenant sasaran yang kemudian nonaktif tidak
        // mengunci Peminjam dari edit biasa); hanya aktivasi ulang (nonaktif -> aktif) yang memeriksa keunikan.
        $current = $this->current;
        $unchanged = $current !== null && $current->internal_tenant_id === $target;
        $reactivating = $current !== null && $unchanged && $this->willBeActive && ! $current->is_active;

        if ($unchanged && ! $reactivating) {
            return;
        }

        if (! $unchanged && ! Tenant::query()->whereKey($target)->where('is_active', true)->exists()) {
            $fail('validation.custom.borrower_internal.unknown_tenant')->translate();

            return;
        }

        if (! $unchanged && $target === app(TenantContext::class)->id()) {
            $fail('validation.custom.borrower_internal.own_tenant')->translate();

            return;
        }

        $taken = $this->willBeActive && Borrower::query()
            ->where('internal_tenant_id', $target)
            ->where('is_active', true)
            ->when($this->current !== null, fn ($query) => $query->whereKeyNot($this->current?->id))
            ->exists();

        if ($taken) {
            $fail('validation.custom.borrower_internal.already_taken')->translate();
        }
    }
}
