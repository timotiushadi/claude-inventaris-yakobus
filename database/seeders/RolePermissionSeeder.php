<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Pemetaan role ke kapabilitas, disalin dari matriks kewenangan
 * docs/prd/10-multi-tenant-user-akses.md: matriks tindakan lebih dulu, lalu
 * tabel Kapabilitas Lihat per Modul di bawah komentar pemisah. Tanda "✓" pada
 * matriks menjadi satu baris role_permissions; tanda "–" berarti tidak ada
 * barisnya sama sekali, sehingga screen dan aksinya tidak dirender dan URL
 * langsung ditolak server-side (ROADMAP §7 2.5).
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
                'asset.grant.final.upload',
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
                'po.cancel',
                'po.payment.record',
                'maintenance.confirmation.issue',
                'maintenance.confirmation.upload',
                'audit.period.open',
                'audit.execute',
                'audit.status.update-in-audit',
                'audit.period.close',
                'audit.recap.upload',
                'disposal.draft.create',
                'disposal.final.upload',
                'depreciation.run',
                'dashboard.view',
                'report.export',
                'user-role.manage',
                // Kapabilitas lihat per modul
                'asset.view',
                'location.view',
                'movement.view',
                'maintenance.view',
                'po.payment.view',
                'vendor.crosscheck.view',
                'audit.view',
                'audit.finding.view',
                'disposal.view',
                'depreciation.view',
                'master.category.view',
                'master.status.view',
                'master.reference.view',
                'master.borrower.view',
                'task.view',
            ],
            'inventaris' => [
                'asset.manage',
                'asset.bulk-draft',
                'asset.child-item.manage',
                'asset.move',
                'asset.loan.record',
                'asset.grant.inter-tenant',
                'asset.grant.final.upload',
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
                'po.cancel',
                'po.payment.record',
                'vendor.work-session.open',
                'vendor.status-proposal.approve',
                'maintenance.confirmation.issue',
                'maintenance.confirmation.upload',
                'audit.period.open',
                'audit.execute',
                'audit.status.update-in-audit',
                'audit.finding.manage',
                'audit.period.close',
                'audit.recap.upload',
                'audit.recap.sign',
                'disposal.draft.create',
                'disposal.sign',
                'disposal.final.upload',
                'dashboard.view',
                'report.export',
                // Kapabilitas lihat per modul
                'asset.view',
                'location.view',
                'movement.view',
                'maintenance.view',
                'po.payment.view',
                'vendor.crosscheck.view',
                'audit.view',
                'audit.finding.view',
                'disposal.view',
                'depreciation.view',
                'master.category.view',
                'master.status.view',
                'master.reference.view',
                'master.borrower.view',
                'task.view',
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
                'po.cancel',
                'po.sign-physical',
                'disposal.sign',
                'dashboard.view',
                'report.export',
                // Kapabilitas lihat per modul
                'asset.view',
                'location.view',
                'movement.view',
                'maintenance.view',
                'po.payment.view',
                'vendor.crosscheck.view',
                'audit.view',
                'disposal.view',
                'depreciation.view',
                'master.category.view',
                'master.status.view',
                'master.reference.view',
                'master.borrower.view',
                'task.view',
            ],
            'bendahara' => [
                'po.payment.record',
                'depreciation.run',
                'dashboard.view',
                'report.export',
                // Kapabilitas lihat per modul
                'asset.view',
                'location.view',
                'movement.view',
                'maintenance.view',
                'po.payment.view',
                'audit.view',
                'disposal.view',
                'depreciation.view',
                'master.category.view',
                'master.reference.view',
            ],
            'sekretariat' => [
                'dashboard.view',
                'report.export',
                // Kapabilitas lihat per modul
                'asset.view',
                'location.view',
                'movement.view',
                'maintenance.view',
                'po.payment.view',
                'audit.view',
                'disposal.view',
                'depreciation.view',
                'master.category.view',
            ],
            'romo' => [
                'asset.grant.sign',
                'po.sign-physical',
                'audit.recap.sign',
                'disposal.sign',
                'dashboard.view',
                'report.export',
                // Kapabilitas lihat per modul
                'asset.view',
                'location.view',
                'movement.view',
                'maintenance.view',
                'audit.view',
                'disposal.view',
                'depreciation.view',
                'master.category.view',
            ],
            'auditor' => [
                'asset.scan-qr',
                'audit.execute',
                'audit.status.update-in-audit',
                'dashboard.view',
                'report.export',
                // Kapabilitas lihat per modul
                'asset.view',
                'location.view',
                'movement.view',
                'audit.view',
                'audit.finding.view',
                'master.category.view',
                'master.status.view',
                'task.view',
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
