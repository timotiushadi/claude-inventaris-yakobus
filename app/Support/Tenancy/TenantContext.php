<?php

namespace App\Support\Tenancy;

use App\Exceptions\TenantContextMissingException;
use App\Models\Tenant;
use Closure;

/**
 * Pemegang tenant aktif untuk satu request.
 *
 * Satu sesi memegang tepat satu tenant aktif dan seluruh data mengikutinya
 * (BR-167, PRD-10 FR-21). Yang disimpan di session hanya `active_tenant_id` —
 * role dan ability sengaja tidak, karena ADR-0003 menuntut keduanya dihitung
 * ulang setiap request supaya pencabutan role berlaku seketika.
 *
 * Kelas ini hanya memegang dan mengingat pilihan. Yang menentukan apakah
 * pengguna berhak atas sebuah tenant adalah TenantAccess, dan yang memvalidasi
 * ulang tiap request adalah middleware ResolveTenantContext.
 */
class TenantContext
{
    public const SESSION_KEY = 'active_tenant_id';

    protected ?string $tenantId = null;

    protected ?Tenant $tenant = null;

    protected bool $bypassed = false;

    /**
     * Apakah ada tenant aktif. Dipakai di titik yang boleh berjalan tanpa tenant
     * (layar pemilihan tenant, halaman profil) supaya id() tidak perlu dilempar.
     */
    public function has(): bool
    {
        return $this->tenantId !== null;
    }

    /**
     * Id tenant aktif, atau lempar bila belum ada.
     */
    public function id(): string
    {
        if ($this->tenantId === null) {
            throw TenantContextMissingException::forContext();
        }

        return $this->tenantId;
    }

    /**
     * Id tenant aktif tanpa melempar.
     */
    public function idOrNull(): ?string
    {
        return $this->tenantId;
    }

    /**
     * Model tenant aktif. Dimuat sekali lalu disimpan selama request berjalan.
     */
    public function tenant(): Tenant
    {
        if ($this->tenant !== null) {
            return $this->tenant;
        }

        return $this->tenant = Tenant::query()->findOrFail($this->id());
    }

    /**
     * Tetapkan tenant aktif. `$remember` menulisnya ke session supaya pilihan
     * bertahan antar request; matikan untuk pemakaian sekali pakai (perintah
     * artisan, job) yang tidak boleh mengubah pilihan pengguna.
     */
    public function set(Tenant|string $tenant, bool $remember = true): void
    {
        $this->tenantId = $tenant instanceof Tenant ? $tenant->id : $tenant;
        $this->tenant = $tenant instanceof Tenant ? $tenant : null;

        if ($remember && $this->hasSession()) {
            session()->put(self::SESSION_KEY, $this->tenantId);
        }
    }

    /**
     * Lupakan tenant aktif. Dipakai middleware ketika tenant di session sudah
     * tidak boleh diakses lagi — role dicabut, tenant dinonaktifkan, akun mati.
     */
    public function forget(bool $remember = true): void
    {
        $this->tenantId = null;
        $this->tenant = null;

        if ($remember && $this->hasSession()) {
            session()->forget(self::SESSION_KEY);
        }
    }

    /**
     * Jalankan sesuatu tanpa scope tenant, secara sadar dan dalam batas sempit.
     *
     * Diperlukan untuk pekerjaan yang memang lintas tenant: layar pemilihan
     * tenant dan migrasi data lama. Buku Perpindahan Antar Tenant (BR-175/DD-50) BUKAN
     * alasan memakainya: ia dibaca lewat `TransferLedgerSideScope` (dua sisi, tetap
     * melempar tanpa tenant aktif; ADR-0012 butir 5).
     * Bukan pintu belakang untuk menghindari scope — pemakaian di luar hal-hal
     * itu adalah tanda scope dipasang di tempat yang salah.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function runWithout(Closure $callback): mixed
    {
        $previous = $this->bypassed;
        $this->bypassed = true;

        try {
            return $callback();
        } finally {
            $this->bypassed = $previous;
        }
    }

    /**
     * Apakah scope tenant sedang dilewati secara sadar.
     */
    public function isBypassed(): bool
    {
        return $this->bypassed;
    }

    /**
     * Session tidak selalu ada — perintah artisan dan queue job berjalan tanpa
     * request. Memanggil session() di sana melempar, jadi diperiksa lebih dulu.
     */
    protected function hasSession(): bool
    {
        return app()->bound('request') && request()->hasSession();
    }
}
