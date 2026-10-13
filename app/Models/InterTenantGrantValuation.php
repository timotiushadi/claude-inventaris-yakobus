<?php

namespace App\Models;

use App\Enums\InterTenantTransferType;
use App\Exceptions\InterTenantTransferException;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\InvolvesTwoTenants;
use Database\Factories\InterTenantGrantValuationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Potret nilai aset hibah (ADR-0012 Klarifikasi 12 Oktober 2026 butir d, G-97, G-172),
 * checkpoint 5.6a. HANYA-TAMBAH ({@see AppendOnly}, BR-20): ditulis SEKALI oleh tenant
 * ASAL saat BA final diunggah, dibaca tenant tujuan lewat scope dua sisi yang sama dengan
 * Buku ({@see InvolvesTwoTenants}). Tenant tujuan tidak membuka `assets` asal (BR-145),
 * jadi nilai yang dibutuhkan Terima Hibah dibawa lewat potret ini.
 *
 * Bentuk kolom nilai sama dengan `assets`. Umur sisa TIDAK disimpan (dihitung resolver
 * kebijakan nilai, tahap berikutnya); kebijakan yang dipakai tidak dicatat per aset
 * (pertanyaan terbuka G-168 butir 5). Tidak ada `updated_at`.
 *
 * @property string $id
 * @property string $inter_tenant_transfer_id
 * @property string $from_tenant_id
 * @property string $to_tenant_id
 * @property string|null $purchase_price
 * @property string|null $other_costs
 * @property string|null $acquisition_value
 * @property int|null $acquired_day
 * @property int|null $acquired_month
 * @property int|null $acquired_year
 * @property int|null $useful_life_years
 * @property string|null $tax_group
 * @property string|null $book_value_accounting
 * @property string|null $book_value_tax
 * @property Carbon|null $created_at
 * @property-read InterTenantTransfer $transfer
 */
#[Fillable([
    'inter_tenant_transfer_id', 'from_tenant_id', 'to_tenant_id', 'purchase_price', 'other_costs', 'acquisition_value',
    'acquired_day', 'acquired_month', 'acquired_year', 'useful_life_years', 'tax_group', 'book_value_accounting',
    'book_value_tax',
])]
class InterTenantGrantValuation extends Model
{
    /** @use HasFactory<InterTenantGrantValuationFactory> */
    use AppendOnly, HasFactory, HasUuids, InvolvesTwoTenants;

    public const UPDATED_AT = null;

    protected $table = 'inter_tenant_grant_valuations';

    /**
     * Uang dinormalkan ke dua desimal (SQLite mengembalikan angka, MySQL teks); resolver kebijakan
     * nilai membacanya sebagai teks desimal.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'other_costs' => 'decimal:2',
            'acquisition_value' => 'decimal:2',
            'book_value_accounting' => 'decimal:2',
            'book_value_tax' => 'decimal:2',
            'acquired_day' => 'integer',
            'acquired_month' => 'integer',
            'acquired_year' => 'integer',
            'useful_life_years' => 'integer',
        ];
    }

    /**
     * Hanya tenant ASAL yang menulis potret, dan hanya untuk induk jenis Hibah yang
     * tenant asal/tujuannya sama dengan salinan di sini.
     *
     * @throws InterTenantTransferException
     */
    protected function assertCreatableBy(string $activeTenantId): void
    {
        $this->assertCreatedByOriginTenant($activeTenantId);

        $parent = InterTenantTransfer::query()
            ->whereKey($this->inter_tenant_transfer_id)
            ->first(['id', 'type', 'from_tenant_id', 'to_tenant_id']);

        if ($parent === null) {
            throw InterTenantTransferException::parentNotVisible();
        }

        if ($parent->from_tenant_id !== $this->from_tenant_id || $parent->to_tenant_id !== $this->to_tenant_id) {
            throw InterTenantTransferException::childTenantsMismatch();
        }

        if ($parent->type !== InterTenantTransferType::Hibah) {
            throw InterTenantTransferException::valuationNotForGrant();
        }
    }

    /**
     * @return BelongsTo<InterTenantTransfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(InterTenantTransfer::class, 'inter_tenant_transfer_id');
    }
}
