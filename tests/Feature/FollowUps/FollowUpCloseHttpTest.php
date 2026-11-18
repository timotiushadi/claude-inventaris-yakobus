<?php

namespace Tests\Feature\FollowUps;

use App\Exceptions\FollowUpException;
use App\Exceptions\TenantContextMissingException;
use App\Models\FollowUpItem;
use App\Models\User;
use App\Support\FollowUps\FollowUpCloser;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\Concerns\BuildsFollowUps;
use Tests\Concerns\CapturesLogRecords;
use Tests\TestCase;

/**
 * Checkpoint 6.10a, F16 sampai F24 -- rute `POST maintenance/follow-ups/{followUpItem}/close` (nama `follow-ups.close`), Policy
 * sungguhan, penutup sungguhan, baris dibuat lewat pemutus. Hasil dibaca dari database. Sejak 6.10b rute daftar (`follow-ups.index`)
 * ada, jadi pengalihan tanpa Referer jatuh ke daftar itu (F22 dan FB9, bukan lagi `dashboard`).
 */
class FollowUpCloseHttpTest extends TestCase
{
    use BuildsFollowUps, CapturesLogRecords, RefreshDatabase;

    private const ROLES = ['admin', 'inventaris', 'sarpras', 'bendahara', 'sekretariat', 'romo', 'auditor'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->fakeVendorPhotoDisk();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function officer(): User
    {
        return $this->poUser('inventaris');
    }

    private function as(User $user, ?string $tenantId = null): static
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenantId ?? $this->tenant->id]);
    }

    private function url(FollowUpItem $item): string
    {
        return route('follow-ups.close', $item);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'follow_ups' => DB::table('follow_up_items')->get()->map(fn (object $row): array => (array) $row)->all(),
            'proposals' => DB::table('vendor_status_proposals')->get()->map(fn (object $row): array => (array) $row)->all(),
            'assets' => DB::table('assets')->get()->map(fn (object $row): array => (array) $row)->all(),
        ];
    }

    private function restoreTenant(): void
    {
        app(TenantContext::class)->set($this->tenant, remember: false);
    }

    public function test_f16_only_the_inventory_role_may_close_and_every_other_role_gets_403_without_a_write(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $before = $this->snapshot();

        foreach (self::ROLES as $role) {
            if ($role === 'inventaris') {
                continue;
            }

            $user = $this->poUser($role);
            $this->as($user)->post($this->url($item), ['note' => 'Catatan'])->assertForbidden();
            $this->as($user)->postJson($this->url($item), ['note' => 'Catatan'])->assertForbidden();
        }

        $this->assertSame($before, $this->snapshot(), 'Penolakan 403 tidak boleh mengubah apa pun.');
        $this->assertSame('terbuka', $this->followUpRow($item)->status);

        // Kontrol positif: Inventaris berhasil.
        $inventaris = $this->officer();
        $this->as($inventaris)->post($this->url($item), ['note' => 'Selesai'])->assertStatus(303);
        $row = $this->followUpRow($item);
        $this->assertSame('ditutup', $row->status);
        $this->assertSame($inventaris->id, $row->closed_by);
        $this->assertSame('Selesai', $row->closed_note);
    }

    /**
     * Penyimpangan dari katalog (F17 menulis "pengalihan pemilihan tenant"): binding implisit model bertenant berjalan SEBELUM
     * alias `tenant` (`ResolveTenantContext` mendahului `SubstituteBindings`, `RequireTenantContext` sesudahnya), jadi tanpa tenant
     * terpilih TenantScope gagal-tertutup dengan `TenantContextMissingException`, sama dengan rute ber-binding model bertenant lain.
     * Yang dibuktikan: tidak ada tulisan dan tidak ada jawaban sukses (isolasi tetap utuh).
     */
    public function test_f17_without_a_tenant_context_the_request_fails_closed_and_writes_nothing(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $officer = $this->officer();
        $before = $this->snapshot();
        app(TenantContext::class)->forget(remember: false);

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($officer)->post($this->url($item), ['note' => 'Catatan']);
            $this->fail('Tanpa tenant aktif permintaan seharusnya gagal-tertutup.');
        } catch (TenantContextMissingException) {
            // diharapkan
        }

        $this->restoreTenant();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_f18_a_follow_up_of_another_tenant_is_404_not_403(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $outsider = $this->poUser('inventaris', $this->other);
        $before = $this->snapshot();

        $this->as($outsider, $this->other->id)->post($this->url($item), ['note' => 'Catatan'])->assertNotFound();
        $this->as($outsider, $this->other->id)->postJson($this->url($item), ['note' => 'Catatan'])->assertNotFound();

        $this->restoreTenant();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame('terbuka', $this->followUpRow($item)->status);
    }

    public function test_f19_an_id_that_is_not_a_uuid_is_404(): void
    {
        $this->approvedFollowUp();

        $this->as($this->officer())->post('/maintenance/follow-ups/bukan-uuid/close', ['note' => 'Catatan'])->assertNotFound();
        $this->as($this->officer())->post('/maintenance/follow-ups/00000000-0000-7000-8000-000000000000/close', ['note' => 'Catatan'])->assertNotFound();
    }

    public function test_f20_an_empty_note_is_refused_with_a_note_error_in_both_modes(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $before = $this->snapshot();
        $text = __('ui.follow_up.errors.note_required');
        $this->assertSame('Catatan penutupan wajib diisi.', $text);

        $this->as($this->officer())->from('/maintenance/follow-ups')->post($this->url($item), ['note' => '   '])
            ->assertStatus(302)->assertSessionHasErrors(['note' => $text]);
        $this->as($this->officer())->postJson($this->url($item), ['note' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['note'])->assertJsonPath('reason', 'note_required');
        $this->as($this->officer())->postJson($this->url($item), [])
            ->assertStatus(422)->assertJsonPath('reason', 'note_required');
        $this->as($this->officer())->postJson($this->url($item), ['note' => str_repeat('a', 1001)])
            ->assertStatus(422)->assertJsonPath('reason', 'note_too_long');

        $this->assertSame($before, $this->snapshot());
    }

    public function test_f21_an_already_closed_row_is_an_info_toast_or_a_409_and_the_first_closing_survives(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $first = $this->officer();
        $this->as($first)->post($this->url($item), ['note' => 'Pertama'])->assertStatus(303);
        $before = $this->snapshot();
        $message = __('ui.follow_up.flash.already_closed');

        $this->as($this->officer())->from('/maintenance/follow-ups')->post($this->url($item), ['note' => 'Kedua'])
            ->assertStatus(302)->assertRedirect('/maintenance/follow-ups')
            ->assertSessionHas('inertia.flash_data.toast.type', 'info')
            ->assertSessionHas('inertia.flash_data.toast.message', $message);
        $this->as($this->officer())->postJson($this->url($item), ['note' => 'Kedua'])
            ->assertStatus(409)->assertExactJson(['message' => $message, 'reason' => 'already_closed']);

        $this->assertSame($before, $this->snapshot());
        $this->assertSame($first->id, $this->followUpRow($item)->closed_by);
        $this->assertSame('Pertama', $this->followUpRow($item)->closed_note);
    }

    public function test_f22_success_redirects_back_to_the_exact_referer_or_falls_back_to_the_follow_up_list(): void
    {
        ['item' => $withReferer] = $this->approvedFollowUp();
        ['item' => $withoutReferer] = $this->approvedFollowUp();
        ['item' => $asJson] = $this->approvedFollowUp();
        $referer = '/maintenance/follow-ups?status=semua&page=2';

        // Tanpa Referer lebih dulu: `from()` menyimpan URL sebelumnya di session dan menempel pada permintaan berikutnya.
        $this->as($this->officer())->post($this->url($withoutReferer), ['note' => 'Selesai'])
            ->assertStatus(303)->assertRedirect(route('follow-ups.index'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'success');

        $this->as($this->officer())->from($referer)->post($this->url($withReferer), ['note' => 'Selesai'])
            ->assertStatus(303)->assertRedirect($referer)
            ->assertSessionHas('inertia.flash_data.toast.type', 'success')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.follow_up.flash.closed'));

        $this->as($this->officer())->postJson($this->url($asJson), ['note' => 'Selesai'])
            ->assertOk()->assertExactJson(['result' => 'closed']);

        foreach ([$withReferer, $withoutReferer, $asJson] as $item) {
            $this->assertSame('ditutup', $this->followUpRow($item)->status);
        }
    }

    /**
     * FB9 (6.10b): varian gagal konkurensi TANPA Referer: alamat cadangan juga daftar Tindak Lanjut (bukan `dashboard`).
     */
    public function test_fb9_a_concurrency_failure_without_a_referer_falls_back_to_the_follow_up_list(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $this->app->instance(FollowUpCloser::class, new class extends FollowUpCloser
        {
            public function close(FollowUpItem $item, User $by, string $note): FollowUpItem
            {
                throw new QueryException('mysql', 'update `follow_up_items` set `closed_note` = ? where `id` = ?', [$note, $item->getKey()], new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));
            }
        });

        $this->as($this->officer())->post($this->url($item), ['note' => 'Catatan'])
            ->assertStatus(303)->assertRedirect(route('follow-ups.index'))
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');

        $this->assertSame('terbuka', $this->followUpRow($item)->status);
    }

    public function test_f23_a_note_that_is_not_a_string_is_a_validation_answer_not_a_500(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $before = $this->snapshot();

        $this->as($this->officer())->from('/maintenance/follow-ups')->post($this->url($item), ['note' => ['a', 'b']])
            ->assertStatus(302)->assertSessionHasErrors(['note']);
        $this->as($this->officer())->postJson($this->url($item), ['note' => ['a']])
            ->assertStatus(422)->assertJsonPath('reason', 'note_required');
        $this->as($this->officer())->postJson($this->url($item), ['note' => 12345])
            ->assertStatus(422)->assertJsonPath('reason', 'note_required');

        $this->assertSame($before, $this->snapshot());
    }

    /**
     * Korban batas tunggu kunci SUNGGUHAN (QueryException 1205 dengan SQL UPDATE dan binding catatan). Konteks yang DITERUSKAN controller
     * hanya id (kunci konteks diuji persis), TETAPI `ConcurrencyFailure::attempt` ikut mencatat `getMessage()` yang memuat SQL beserta
     * binding, jadi catatan petugas MEMANG ada di `message` log. Itu utang yang dipatok (rencana 6.10 §10 butir 3, sama dengan 6.9b-2 (d)):
     * bila utang dilunasi (pesan dibersihkan), asersi terakhir test ini berbalik merah dan harus diperbarui bersama pelunasannya.
     */
    public function test_f24_the_retry_answer_context_keys_hold_only_ids_while_the_logged_message_still_carries_the_note(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $logs = $this->captureLogRecords();
        $this->app->instance(FollowUpCloser::class, new class extends FollowUpCloser
        {
            public function close(FollowUpItem $item, User $by, string $note): FollowUpItem
            {
                throw new QueryException('mysql', 'update `follow_up_items` set `closed_note` = ? where `id` = ?', [$note, $item->getKey()], new PDOException('SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction'));
            }
        });
        $before = $this->snapshot();
        $officer = $this->officer();

        $this->as($officer)->from('/maintenance/follow-ups')->post($this->url($item), ['note' => 'RAHASIA-CATATAN-PETUGAS'])
            ->assertStatus(303)->assertRedirect('/maintenance/follow-ups')
            ->assertSessionHas('inertia.flash_data.toast.type', 'error')
            ->assertSessionHas('inertia.flash_data.toast.message', __('ui.follow_up.flash.concurrency_retry'));
        $this->as($officer)->postJson($this->url($item), ['note' => 'RAHASIA-CATATAN-PETUGAS'])
            ->assertStatus(409)->assertExactJson(['message' => __('ui.follow_up.flash.concurrency_retry'), 'reason' => 'concurrency_retry']);

        $this->assertSame($before, $this->snapshot());
        $warnings = array_values(array_filter($logs->getRecords(), fn ($r): bool => $r->level->name === 'Warning'));
        $this->assertCount(2, $warnings);

        foreach ($warnings as $warning) {
            $this->assertEqualsCanonicalizing(['action', 'follow_up_id', 'user_id', 'exception', 'message'], array_keys($warning->context));
            $this->assertSame($item->id, $warning->context['follow_up_id']);
            $this->assertSame($officer->id, $warning->context['user_id']);
            $this->assertStringContainsString('Lock wait timeout exceeded', $warning->context['message']);
            $this->assertStringContainsString('RAHASIA-CATATAN-PETUGAS', $warning->context['message'], 'Utang yang dipatok: pesan galat memuat binding catatan.');
            $this->assertStringNotContainsString('RAHASIA-CATATAN-PETUGAS', json_encode(array_diff_key($warning->context, ['message' => 1])) ?: '', 'Konteks selain pesan hanya id.');
        }
    }

    public function test_f21b_handled_rejections_are_one_info_line_with_only_the_reason_and_a_null_reason_is_an_error(): void
    {
        ['item' => $item] = $this->approvedFollowUp();
        $logs = $this->captureLogRecords();
        $officer = $this->officer();

        $this->as($officer)->postJson($this->url($item), ['note' => 'RAHASIA-CATATAN-PETUGAS'])->assertOk();
        $this->as($officer)->postJson($this->url($item), ['note' => 'RAHASIA-CATATAN-PETUGAS'])->assertStatus(409);
        $this->as($officer)->postJson($this->url($item), ['note' => ''])->assertStatus(422);

        $infos = array_values(array_filter($logs->getRecords(), fn ($r): bool => $r->level->name === 'Info' && array_key_exists('reason', $r->context)));
        $this->assertSame(['already_closed', 'note_required'], array_map(fn ($r): string => $r->context['reason'], $infos));

        foreach ($infos as $info) {
            $this->assertSame(['reason'], array_keys($info->context));
            $this->assertStringNotContainsString('RAHASIA-CATATAN-PETUGAS', $info->message.json_encode($info->context));
        }

        $this->assertSame([], array_filter($logs->getRecords(), fn ($r): bool => $r->level->name === 'Error'));
        $this->assertTrue(FollowUpException::alreadyClosed('x')->report());
        $this->assertFalse((new FollowUpException('penjaga'))->report(), 'Tanpa alasan: tetap dilaporkan sebagai galat.');
        $this->assertNull((new FollowUpException('penjaga'))->render(request()), 'Tanpa alasan: tidak dirender khusus.');
    }
}
