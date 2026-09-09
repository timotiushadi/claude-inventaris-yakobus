<?php

namespace Tests\Fixtures\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Model bertenant khusus test.
 *
 * Tabel domain pertama (`assets`, `locations`, master) baru boleh lahir di
 * Group C, sedangkan mekanisme isolasi harus sudah teruji sejak Group A+B
 * (ADR-0001: "ditulis test untuk ini sejak awal Group A+B, sebelum modul lain
 * dibangun di atasnya"). Model ini yang menjadi pemakainya sampai saat itu —
 * sengaja di tests/, supaya tidak ada tabel semu ikut ke produksi.
 *
 * Dua tabel bertenant yang sudah ada — `user_tenant_roles` dan
 * `user_tenant_role_events` — tidak dapat dipakai di sini: keduanya justru harus
 * terbaca lintas tenant.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $label
 */
class TenantedRecord extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'tenanted_records';

    protected $fillable = ['label', 'tenant_id'];
}
