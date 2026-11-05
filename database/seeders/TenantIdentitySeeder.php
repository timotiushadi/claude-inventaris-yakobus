<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Identitas Penerbit lembar PO per tenant (alamat, telepon, jalur logo; keputusan pemilik Q-6 = A, checkpoint 6.6c).
 * SATU-SATUNYA penulis kolom identitas `tenants` (tidak ada rute tulis); {@see TenantSeeder} sengaja tidak
 * memuatnya supaya `updateOrCreate`-nya tidak menimpa data ini.
 *
 * Idempoten dan tidak merusak: hanya nilai konfigurasi yang TIDAK null yang menimpa kolom; nilai null berarti "belum
 * diberikan pemilik" dan tidak pernah menghapus nilai yang sudah terisi. Hanya menyentuh tenant yang ada (kode
 * dicocokkan persis); `code`, `name`, dan `color_token` tidak disentuh.
 *
 * Nilai SY diberikan pemilik. Nilai JP dan AG belum diberikan: sengaja `null` (lembar menampilkan nama tenant tanpa
 * logo dan "—", pratinjau menampilkan panel peringatan). Jangan mengarang alamat atau telepon. `logo_path`
 * relatif terhadap `public/` dan harus cocok `images/tenant-logos/{kode-huruf-kecil}.png`; isi hanya bila berkasnya
 * ada di repositori.
 */
class TenantIdentitySeeder extends Seeder
{
    /**
     * Identitas per kode tenant.
     *
     * @return array<string, array{address: string|null, phone: string|null, logo_path: string|null}>
     */
    protected function identities(): array
    {
        return [
            // Diberikan pemilik (disetujui tercetak di setiap PO).
            'SY' => [
                'address' => 'Puri Widya Kencana Blok LL01, Citraland, Surabaya',
                'phone' => '0317412800',
                'logo_path' => 'images/tenant-logos/sy.png',
            ],
            // Nilai JP dan AG diisi pemilik.
            'JP' => ['address' => null, 'phone' => null, 'logo_path' => null],
            'AG' => ['address' => null, 'phone' => null, 'logo_path' => null],
        ];
    }

    public function run(): void
    {
        foreach ($this->identities() as $code => $identity) {
            $values = array_filter($identity, fn (?string $value): bool => $value !== null);

            if ($values === []) {
                continue;
            }

            Tenant::query()->where('code', $code)->first()?->update($values);
        }
    }
}
