<?php

namespace App\Support\Transfers;

use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Models\Builders\InterTenantTransferBuilder;
use App\Models\InterTenantTransfer;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Assets\FiscalCalendar;
use App\Support\Movements\MovementHistoryQuery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Pembacaan Buku Perpindahan Antar Tenant (SCR-F11, checkpoint 5.5b, ADR-0012 butir 5).
 * Dibaca lewat `InterTenantTransfer::query()` sehingga `TransferLedgerSideScope` ikut:
 * tenant aktif hanya melihat catatan yang menjadikannya asal ATAU tujuan; tenant ketiga
 * tidak melihat apa pun. TIDAK memakai `withoutGlobalScopes`, `DB::table`, atau
 * `TenantContext::runWithout()`. Id tenant tidak pernah diterima dari klien: arah
 * (`out`/`in`) dibandingkan dengan tenant aktif di server.
 *
 * Terbaru di atas (`created_at`, lalu `id`), 25 per halaman. Rentang tanggal adalah hari
 * kalender WIB atas `created_at` (batas diubah ke UTC, pola {@see MovementHistoryQuery}).
 * "Tertahan" tidak disimpan (G-157): filter `status=tertahan` memakai
 * {@see InterTenantTransferBuilder::held()}, rumus tunggal yang sama dengan
 * pita jumlah dan penanda per baris; `isRowHeld()` (satu query per baris) TIDAK dipakai di sini.
 * Jumlah query tetap, berapa pun jumlah baris.
 */
class TransferLedgerListQuery
{
    public const PER_PAGE = 25;

    public const DIRECTION_OUT = 'out';

    public const DIRECTION_IN = 'in';

    /** Nilai filter Status untuk tampilan turunan Tertahan (bukan nilai enum). */
    public const STATUS_HELD = 'tertahan';

    public function __construct(protected TenantContext $context) {}

    /**
     * Aturan validasi query string. Nilai tak valid diabaikan oleh pemanggil.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'type' => ['nullable', Rule::in(array_column(InterTenantTransferType::cases(), 'value'))],
            'direction' => ['nullable', Rule::in([self::DIRECTION_OUT, self::DIRECTION_IN])],
            'status' => ['nullable', Rule::in([...array_column(InterTenantTransferStatus::cases(), 'value'), self::STATUS_HELD])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  hasil validasi {@see self::rules()}
     * @return LengthAwarePaginator<int, InterTenantTransfer>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->with(['steps' => fn ($steps) => $steps->select(['id', 'inter_tenant_transfer_id', 'step', 'occurred_at', 'actor_id'])])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Jumlah catatan yang lolos filter, dari pembangun kueri {@see self::filtered()} YANG SAMA
     * dengan paginate() (termasuk cabang `status=tertahan` lewat `held()`). Dipakai pengalihan
     * "halaman di luar jangkauan" di permintaan awal, karena baris dimuat tertunda (G-191).
     *
     * @param  array<string, mixed>  $filters  hasil validasi {@see self::rules()}
     */
    public function total(array $filters): int
    {
        return $this->filtered($filters)->count();
    }

    /**
     * Ada catatan Buku apa pun yang menyangkut tenant aktif (tanpa filter): pembeda dua
     * keadaan kosong, "belum ada" dan "tersaring habis".
     */
    public function hasAny(): bool
    {
        return InterTenantTransfer::query()->exists();
    }

    /**
     * Jumlah catatan Tertahan yang menyangkut tenant aktif (pita), tanpa filter lain.
     */
    public function heldCount(): int
    {
        return InterTenantTransfer::query()->held()->count();
    }

    /**
     * Id baris halaman ini yang Tertahan: SATU query untuk seluruh halaman.
     *
     * @param  array<int, mixed>  $pageIds
     * @return array<int, mixed>
     */
    public function heldIds(array $pageIds): array
    {
        if ($pageIds === []) {
            return [];
        }

        return InterTenantTransfer::query()->held()
            ->whereIn((new InterTenantTransfer)->qualifyColumn('id'), $pageIds)
            ->pluck('id')
            ->all();
    }

    /**
     * Peta id => kode untuk seluruh tenant (termasuk yang terhapus lunak), sekali per permintaan.
     *
     * @return Collection<string, string>
     */
    public function tenantCodes(): Collection
    {
        return Tenant::query()->withTrashed()->pluck('code', 'id');
    }

    /**
     * Peta id => nama pelaku untuk id yang diminta. Pemanggil hanya mengirim pelaku semua langkah
     * baris yang tenant asalnya adalah tenant aktif (SISI ASAL); baris sisi tujuan tidak pernah
     * menerima nama pelaku siapa pun (`users` tabel bersama, G-159). Catatan Hibah: nama petugas
     * tenant tujuan yang mengisi langkah `terbit_di_tujuan`/`selesai` ikut dimuat dan tampil di sisi
     * asal (diterima pemilik 19 Okt 2026, G-182 butir 5a).
     *
     * @param  array<int, mixed>  $actorIds
     * @return Collection<string, string>
     */
    public function actorNames(array $actorIds): Collection
    {
        if ($actorIds === []) {
            return collect();
        }

        return User::query()->whereIn('id', array_values(array_unique($actorIds)))->pluck('name', 'id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<InterTenantTransfer>
     */
    protected function filtered(array $filters): Builder
    {
        $query = InterTenantTransfer::query();
        $activeId = $this->context->id();

        if (filled($filters['type'] ?? null)) {
            $query->where('type', $filters['type']);
        }

        if (($filters['direction'] ?? null) === self::DIRECTION_OUT) {
            $query->where('from_tenant_id', $activeId);
        } elseif (($filters['direction'] ?? null) === self::DIRECTION_IN) {
            $query->where('to_tenant_id', $activeId);
        }

        $status = $filters['status'] ?? null;

        if ($status === self::STATUS_HELD) {
            $query->held();
        } elseif (filled($status)) {
            $query->where('status', $status);
        }

        if (filled($filters['from'] ?? null)) {
            $query->where('created_at', '>=', FiscalCalendar::parseDate($filters['from'])->startOfDay()->utc());
        }

        if (filled($filters['to'] ?? null)) {
            $query->where('created_at', '<=', FiscalCalendar::parseDate($filters['to'])->endOfDay()->utc());
        }

        return $query;
    }
}
