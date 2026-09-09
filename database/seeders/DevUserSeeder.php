<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\UserTenantRoleEvent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Admin pertama untuk pengembangan lokal.
 *
 * Sengaja TIDAK dipanggil DatabaseSeeder. Sistem ini tidak punya pendaftaran
 * publik (FR-21), jadi database yang baru di-seed tidak punya satu pun akun
 * yang bisa masuk — dan itu memang benar untuk produksi. Seeder ini menutup
 * lubang itu untuk mesin pengembang saja, lewat perintah terpisah:
 *
 *     php artisan db:seed --class=DevUserSeeder
 *
 * Memisahkannya seperti ini, alih-alih memagarinya dengan pengecekan
 * environment di dalam DatabaseSeeder, berarti satu APP_ENV yang salah pasang
 * di server tidak cukup untuk membuat akun ini ada.
 */
class DevUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException(
                'DevUserSeeder hanya untuk lingkungan lokal. Buat akun admin produksi lewat jalur resmi, bukan seeder.'
            );
        }

        // Dibaca lewat config, bukan env(): env() di luar direktori config
        // mengembalikan null begitu config di-cache, sehingga nilai dari .env
        // tidak pernah sampai dan seeder diam-diam memakai fallback. Fallbacknya
        // sendiri kini tinggal di config/dev.php.
        $email = (string) config('dev.admin_email');
        $password = (string) config('dev.admin_password');

        $adminRole = Role::query()->where('code', 'admin')->sole();
        $tenants = Tenant::query()->orderBy('code')->get();

        if ($tenants->isEmpty()) {
            throw new RuntimeException('Jalankan `php artisan db:seed` lebih dulu — tenant dan role belum ada.');
        }

        DB::transaction(function () use ($email, $password, $adminRole, $tenants): void {
            $admin = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => 'Admin Pengembangan',
                    'password' => $password,
                    'is_active' => true,
                ],
            );

            foreach ($tenants as $tenant) {
                // granted_by menunjuk ke dirinya sendiri: admin pertama tidak
                // punya pemberi, dan kolomnya tidak boleh kosong.
                $granted = UserTenantRole::updateOrCreate(
                    ['user_id' => $admin->id, 'tenant_id' => $tenant->id],
                    [
                        'role_id' => $adminRole->id,
                        'granted_at' => now(),
                        'granted_by' => $admin->id,
                    ],
                );

                if ($granted->wasRecentlyCreated) {
                    UserTenantRoleEvent::create([
                        'user_id' => $admin->id,
                        'tenant_id' => $tenant->id,
                        'role_id' => $adminRole->id,
                        'event' => 'granted',
                        'actor_id' => $admin->id,
                        'note' => 'Admin pertama, dibuat DevUserSeeder.',
                    ]);
                }
            }
        });

        $this->command?->info("Admin pengembangan siap: {$email}");
    }
}
