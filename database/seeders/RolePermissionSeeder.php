<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Pemetaan role ke kapabilitas, disalin dari matriks kewenangan
 * docs/prd/10-multi-tenant-user-akses.md. Tanda "✓" pada matriks menjadi satu
 * baris role_permissions; tanda "–" berarti tidak ada barisnya sama sekali,
 * sehingga screen dan aksinya tidak dirender dan URL langsung ditolak
 * server-side (ROADMAP §7 2.5).
 *
 * Catatan yang belum tertampung di sini: baris "Kelola master Mitra" pada
 * matriks berbunyi "khusus Admin tenant SY". Batasan per tenant itu tidak
 * dapat dinyatakan di role_permissions, yang berlaku untuk seluruh tenant.
 * Penegakannya harus lewat Policy saat modul Mitra dikerjakan (Group G).
 */
class RolePermissionSeeder extends Seeder
{
    /**
     * Kapabilitas per role.
     *
     * @return array<string, array<int, string>>
     */
    public static function matrix(): array
    {
        return [
            'admin' => [
                'asset.manage',
                'asset.bulk-draft',
                'asset.import-excel',
                'asset.reclassify-financial',
                'asset.child-item.manage',
                'asset.move',
                'asset.loan.record',
                'asset.grant.inter-tenant',
                'asset.replace',
                'asset.scan-qr',
                'asset.status.update-outside-audit',
                'master.item-type.create',
                'master.partner.manage',
                'master.donor.manage',
                'master.room-characteristic.manage',
                'master.other.manage',
                'maintenance.record-without-vendor',
                'po.create',
                'po.upload-signed',
                'audit.period.open',
                'audit.execute',
                'audit.status.update-in-audit',
                'audit.period.close',
                'disposal.draft.create',
                'disposal.final.upload',
                'dashboard.view',
                'report.export',
                'user-role.manage',
            ],
            'inventaris' => [
                'asset.manage',
                'asset.bulk-draft',
                'asset.child-item.manage',
                'asset.move',
                'asset.loan.record',
                'asset.grant.inter-tenant',
                'asset.grant.sign',
                'asset.replace',
                'asset.scan-qr',
                'asset.status.update-outside-audit',
                'master.item-type.create',
                'master.room-characteristic.manage',
                'maintenance.record-without-vendor',
                'maintenance.followup.manage',
                'po.create',
                'po.upload-signed',
                'vendor.work-session.open',
                'vendor.status-proposal.approve',
                'audit.period.open',
                'audit.execute',
                'audit.status.update-in-audit',
                'audit.finding.manage',
                'audit.period.close',
                'audit.recap.sign',
                'disposal.draft.create',
                'disposal.sign',
                'disposal.final.upload',
                'dashboard.view',
                'report.export',
            ],
            'sarpras' => [
                'asset.manage',
                'asset.bulk-draft',
                'asset.child-item.manage',
                'asset.move',
                'asset.loan.record',
                'asset.grant.sign',
                'asset.replace',
                'asset.scan-qr',
                'asset.status.update-outside-audit',
                'master.room-characteristic.manage',
                'maintenance.record-without-vendor',
                'po.create',
                'po.sign-physical',
                'disposal.sign',
                'dashboard.view',
                'report.export',
            ],
            'bendahara' => [
                'dashboard.view',
                'report.export',
            ],
            'sekretariat' => [
                'dashboard.view',
                'report.export',
            ],
            'romo' => [
                'asset.grant.sign',
                'po.sign-physical',
                'audit.recap.sign',
                'disposal.sign',
                'dashboard.view',
                'report.export',
            ],
            'auditor' => [
                'asset.scan-qr',
                'audit.execute',
                'audit.status.update-in-audit',
                'dashboard.view',
                'report.export',
            ],
        ];
    }

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissionIds = Permission::query()->pluck('id', 'code');

        foreach (self::matrix() as $roleCode => $permissionCodes) {
            $role = Role::query()->where('code', $roleCode)->sole();

            $role->permissions()->sync(
                $permissionIds->only($permissionCodes)->values()->all()
            );
        }
    }
}
