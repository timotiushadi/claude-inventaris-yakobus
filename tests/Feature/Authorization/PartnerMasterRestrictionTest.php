<?php

use App\Models\Partner;
use App\Models\Tenant;
use App\Policies\PartnerPolicy;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenantRoles;

/**
 * BR-152 — "Kelola master Mitra (khusus Admin tenant SY)", checkpoint 3.5.
 *
 * `role_permissions` tidak dapat menyatakan batas per tenant, jadi checkpoint
 * 2.2 memberikan `master.partner.manage` kepada role `admin` di seluruh
 * tenant. Penegakannya ada di {@see PartnerPolicy}, yang
 * memeriksa sendiri kepemilikan kapabilitas itu lewat AbilityResolver lalu
 * menambahkan syarat tenant aktif = SY (ADR-0003).
 */
uses(BuildsTenantRoles::class, RefreshDatabase::class);

it('only lets an admin of tenant SY manage the partner master', function () {
    $sy = Tenant::factory()->create(['code' => 'SY']);
    $jp = Tenant::factory()->create(['code' => 'JP']);

    $role = $this->roleWith('admin', ['master.partner.manage', 'master.reference.view']);
    $adminSy = $this->userWithRole($sy, $role);
    $adminJp = $this->userWithRole($jp, $role);

    // Admin tenant SY: boleh menambah, mengubah, dan membuang.
    $this->actingAs($adminSy)->withSession([TenantContext::SESSION_KEY => $sy->id])
        ->post(route('master-data.partners.store'), [
            'name' => 'CV Contoh',
            'role' => 'supplier',
            'bank_account' => 'BCA 111',
            'contact_pic' => 'Budi',
            'address' => 'Jl. Contoh',
        ])->assertRedirect(route('master-data.partners.index'));

    $partner = Partner::query()->where('name', 'CV Contoh')->sole();

    $this->actingAs($adminSy)->withSession([TenantContext::SESSION_KEY => $sy->id])
        ->put(route('master-data.partners.update', $partner), [
            'name' => 'CV Contoh',
            'role' => 'supplier',
            'bank_account' => 'BCA 222',
            'contact_pic' => 'Budi',
            'address' => 'Jl. Contoh',
            'is_active' => '1',
        ])->assertRedirect();

    // Admin tenant JP: memegang kapabilitas yang sama, tapi bukan tenant SY
    // -- Policy menolak walau capability-nya ada (lubang yang diketahui
    // sebelum Policy ditulis, lihat docblock kelas ini).
    $this->actingAs($adminJp)->withSession([TenantContext::SESSION_KEY => $jp->id])
        ->post(route('master-data.partners.store'), [
            'name' => 'CV Ditolak',
            'role' => 'supplier',
            'bank_account' => 'BCA 333',
            'contact_pic' => 'Andi',
            'address' => 'Jl. Ditolak',
        ])->assertForbidden();

    $this->actingAs($adminJp)->withSession([TenantContext::SESSION_KEY => $jp->id])
        ->put(route('master-data.partners.update', $partner), [
            'name' => 'CV Diubah Paksa',
            'role' => 'supplier',
            'bank_account' => 'BCA 444',
            'contact_pic' => 'Andi',
            'address' => 'Jl. Ditolak',
        ])->assertForbidden();

    $this->actingAs($adminJp)->withSession([TenantContext::SESSION_KEY => $jp->id])
        ->delete(route('master-data.partners.destroy'), ['ids' => [$partner->id]])
        ->assertForbidden();

    // Tapi admin JP tetap boleh melihat daftarnya (master.reference.view).
    $this->actingAs($adminJp)->withSession([TenantContext::SESSION_KEY => $jp->id])
        ->get(route('master-data.partners.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canManage', false));

    $this->assertFalse(Partner::query()->where('name', 'CV Ditolak')->exists());
    $this->assertSame('BCA 222', $partner->fresh()->bank_account);
});
