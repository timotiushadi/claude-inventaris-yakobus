<?php

namespace Tests\Concerns;

use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * Perkakas alur Fase 6 (checkpoint 6.12a): semua langkah lewat PINTU HTTP sungguhan (petugas lewat login +
 * SCR-A02, vendor lewat peramban tiruan {@see UsesPortalBrowser}), tidak pernah lewat penulis, factory status,
 * atau `statusOnlyForMapTests()`. Factory hanya untuk baris aset (data awal), memakai matriks yang benar-benar
 * di-seed ({@see BuildsIntegrationFlow}).
 *
 * Sesudah permintaan Portal `TenantContext` dikosongkan middleware (F3): pembacaan hasil di sini memakai
 * `DB::table()` atau `withoutGlobalScopes()`.
 */
trait BuildsPhase6Flow
{
    use BuildsIntegrationFlow, LoadsDeferredInertiaProps, UsesPortalBrowser;

    protected ?string $signedInId = null;

    protected ?string $signedInTenant = null;

    /** @var array<string, User> */
    private array $phase6Users = [];

    protected function bootPhase6World(): void
    {
        $this->bootIntegrationWorld();
        // Bekukan 2026-11-02 10:00 WIB; waktu dimajukan lewat travelTo.
        $this->at('2026-11-02 03:00:00');
    }

    protected function at(string $utc): void
    {
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));
    }

    /** Pengguna ber-role seed (dibuat sekali per role+tenant). */
    protected function staff(string $role, ?Tenant $tenant = null): User
    {
        $tenant ??= $this->sy;

        return $this->phase6Users[$role.'|'.$tenant->id] ??= $this->userWithSeededRole($role, [$tenant]);
    }

    /** Masuk sebagai pengguna itu di tenant itu (keluar dulu bila perlu). */
    protected function become(User $user, ?Tenant $tenant = null): void
    {
        $tenant ??= $this->sy;

        if ($this->signedInId === $user->id) {
            if ($this->signedInTenant !== $tenant->id) {
                $this->selectTenant($tenant);
                $this->signedInTenant = $tenant->id;
            }

            return;
        }

        if ($this->signedInId !== null) {
            $this->signOut();
        }

        $this->signIn($user, $tenant);
        $this->signedInId = $user->id;
        $this->signedInTenant = $tenant->id;
    }

    protected function inTenant(Tenant $tenant, callable $build): mixed
    {
        app(TenantContext::class)->set($tenant, remember: false);

        try {
            return $build();
        } finally {
            app(TenantContext::class)->forget(remember: false);
        }
    }

    /**
     * Aset siap pakai (Baik) di Ruangan bawaan tenant.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function readyAsset(?Tenant $tenant = null, array $overrides = []): Asset
    {
        $tenant ??= $this->sy;

        return $this->inTenant($tenant, fn (): Asset => Asset::factory()->create([
            'tenant_id' => $tenant->id,
            'location_id' => $this->roomOf($tenant)->id,
            'master_status_id' => $this->statusOf('BAIK')->id,
            ...$overrides,
        ]));
    }

    protected function vendorPartner(): Partner
    {
        return Partner::query()->where('role', Partner::ROLE_VENDOR)->where('is_active', true)->orderBy('name')->firstOrFail();
    }

    protected function pdf(string $name = 'berkas.pdf'): UploadedFile
    {
        // Isi nyata (bukan ukuran palsu) supaya unduhan dapat dibuktikan tidak kosong.
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4
% uji {$name}
%%EOF
");
    }

    protected function jpeg(): UploadedFile
    {
        $image = imagecreatetruecolor(40, 20);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagejpeg($image);

        return UploadedFile::fake()->createWithContent('foto.jpg', (string) ob_get_clean());
    }

    protected function row(string $table, string $id): object
    {
        return DB::table($table)->where('id', $id)->first() ?? throw new \RuntimeException("Baris {$table} {$id} tidak ada.");
    }

    protected function order(string $id): PurchaseOrder
    {
        return PurchaseOrder::query()->withoutGlobalScopes()->findOrFail($id);
    }

    protected function orderStatusOf(string $id): string
    {
        return (string) $this->row('purchase_orders', $id)->status;
    }

    protected function revisionOf(string $id): int
    {
        return (int) $this->row('purchase_orders', $id)->revision;
    }

    protected function assertRedirectOk(TestResponse $response): TestResponse
    {
        $response->assertSessionHasNoErrors();
        $this->assertContains($response->getStatusCode(), [302, 303], (string) $response->getContent());
        $this->assertNotSame('error', session('inertia.flash_data.toast.type'));
        $this->assertNotSame('info', session('inertia.flash_data.toast.type'), 'Toast info = konflik yang dijawab seolah sukses.');

        return $response;
    }

    /**
     * Buat Draft PO lewat HTTP (pengguna sudah masuk).
     *
     * @param  list<Asset>  $assets
     */
    protected function createPo(array $assets, string $type = 'rutin'): string
    {
        $body = [
            'po_type' => $type,
            'mitra_id' => $this->vendorPartner()->id,
            'subject' => 'Perawatan '.$type,
            'items' => array_map(fn (Asset $asset): array => ['asset_id' => $asset->id, 'unit_price' => '1500000.00', 'quantity' => 1], $assets),
        ];

        if ($type === 'insidental') {
            $body['problem_description'] = 'Kerusakan mendadak';
            $body['offer'] = $this->pdf('penawaran.pdf');
        }

        $before = DB::table('purchase_orders')->pluck('id')->all();
        $response = $this->assertRedirectOk($this->post(route('purchase-orders.store'), $body));
        $new = array_values(array_diff(DB::table('purchase_orders')->pluck('id')->all(), $before));
        $this->assertCount(1, $new);
        $response->assertRedirect(route('purchase-orders.show', $new[0]));

        return $new[0];
    }

    protected function issuePo(string $orderId): void
    {
        $this->assertRedirectOk($this->post(route('purchase-orders.issue.store', $orderId), [
            'signed_scan' => $this->pdf('ttd.pdf'),
            'expected_revision' => $this->revisionOf($orderId),
        ]));
        $this->assertSame('terbit', $this->orderStatusOf($orderId));
    }

    /**
     * Buka Sesi Kerja (JSON, pengguna Inventaris sudah masuk).
     *
     * @return array{id: string, token: string}
     */
    protected function openVendorSession(string $orderId, string $spk = 'SPK/612'): array
    {
        $before = DB::table('work_sessions')->pluck('id')->all();
        $response = $this->postJson(route('purchase-orders.work-sessions.store', $orderId), ['spk_number' => $spk])->assertStatus(201);
        $new = array_values(array_diff(DB::table('work_sessions')->pluck('id')->all(), $before));
        $this->assertCount(1, $new);

        return ['id' => $new[0], 'token' => (string) $response->json('token')];
    }

    protected function vendorSignIn(string $token): void
    {
        $this->resetBrowser();
        $this->browsePost('/portal/masuk', ['token' => $token])->assertStatus(303)->assertRedirect(url('/portal'));
        $this->browseGet('/portal')->assertOk();
    }

    protected function vendorStart(string $number): void
    {
        $this->browseJson('POST', "/portal/aset/{$number}/mulai")->assertOk()->assertJson(['result' => 'started']);
    }

    protected function vendorPhoto(string $number, string $kind): void
    {
        $this->browseUpload("/portal/aset/{$number}/foto", ['kind' => $kind], ['photo' => $this->jpeg()])->assertStatus(201);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function vendorFinish(string $number, array $body = ['is_unrepairable' => false]): void
    {
        $this->browseJson('POST', "/portal/aset/{$number}/selesai", $body)->assertOk()->assertJson(['result' => 'finished']);
    }

    /** Mulai + foto sebelum + foto sesudah + Selesai. */
    protected function vendorComplete(string $number): void
    {
        $this->vendorStart($number);
        $this->vendorPhoto($number, 'before');
        $this->vendorPhoto($number, 'after');
        $this->vendorFinish($number);
    }

    protected function vendorPropose(string $number, string $statusCode = 'RUSAK_BERAT'): void
    {
        $this->browseJson('POST', "/portal/aset/{$number}/usulan", ['status_id' => $this->statusOf($statusCode)->id, 'note' => 'Catatan vendor'])
            ->assertStatus(201)->assertJson(['result' => 'proposed']);
    }

    protected function vendorSubmit(): TestResponse
    {
        return $this->browseJson('POST', '/portal/kirim');
    }

    protected function proposalIdFor(string $assetId): string
    {
        return (string) DB::table('vendor_status_proposals')->where('asset_id', $assetId)->value('id');
    }

    protected function followUpIdFor(string $assetId): string
    {
        return (string) DB::table('follow_up_items')->where('asset_id', $assetId)->value('id');
    }

    protected function issueConfirmationOf(string $orderId): void
    {
        $this->assertRedirectOk($this->post(route('purchase-orders.confirmation.store', $orderId), [
            'me_name' => 'Petugas M&E',
            'expected_revision' => $this->revisionOf($orderId),
        ]));
    }

    /**
     * Unggah scan Konfirmasi (Tutup PO). `$expected` null = tanpa centang jadwal.
     *
     * @param  array<string, string>|null  $expected
     */
    protected function uploadConfirmation(string $orderId, ?array $expected = null): TestResponse
    {
        $body = ['confirmation_scan' => $this->pdf('konfirmasi.pdf'), 'expected_revision' => $this->revisionOf($orderId)];

        if ($expected !== null) {
            $body['update_schedules'] = '1';
            $body['expected_schedules'] = $expected;
        }

        return $this->post(route('purchase-orders.confirmation.scan.store', $orderId), $body);
    }

    /**
     * Pasang Jadwal Pemeliharaan lewat HTTP (interval 1 bulan, basis tanggal pekerjaan).
     */
    protected function scheduleVia(Asset $asset, string $next, string $last): void
    {
        $this->assertRedirectOk($this->put(route('assets.maintenance-schedule.update', $asset->id), [
            'interval_type' => 'month',
            'interval_value' => 1,
            'interval_basis' => 'paid',
            'next_due_at' => $next,
            'last_maintained_at' => $last,
        ]));
    }

    /**
     * @return array{last: string|null, next: string|null}
     */
    protected function scheduleOf(Asset $asset): array
    {
        $schedule = DB::table('asset_maintenance_schedules')->where('asset_id', $asset->id)->first();

        return [
            'last' => $schedule?->last_maintained_at === null ? null : substr((string) $schedule->last_maintained_at, 0, 10),
            'next' => $schedule?->next_due_at === null ? null : substr((string) $schedule->next_due_at, 0, 10),
        ];
    }

    protected function recordPaymentVia(string $orderId, string $amount, int $expectedCount, ?UploadedFile $invoice = null): TestResponse
    {
        $body = ['amount' => $amount, 'paid_on' => now('Asia/Jakarta')->toDateString(), 'expected_entry_count' => $expectedCount];

        if ($invoice !== null) {
            $body['invoice'] = $invoice;
        }

        return $this->post(route('purchase-orders.payments.store', $orderId), $body, ['Accept' => 'application/json']);
    }

    protected function paymentIdOf(string $orderId): string
    {
        return (string) DB::table('purchase_order_payments')->where('purchase_order_id', $orderId)->whereNull('voids_payment_id')->value('id');
    }

    /** Foto vendor sebuah PO (id baris foto pertama). */
    protected function photoIdOf(string $orderId): string
    {
        return (string) DB::table('vendor_work_photos')
            ->join('vendor_work_items', 'vendor_work_items.id', '=', 'vendor_work_photos.vendor_work_item_id')
            ->where('vendor_work_items.purchase_order_id', $orderId)
            ->orderBy('vendor_work_photos.id')
            ->value('vendor_work_photos.id');
    }

    protected function workTypeId(Tenant $tenant): string
    {
        return (string) DB::table('master_work_types')->where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('name')->value('id');
    }

    /** Catat pemeliharaan internal dengan foto sebelum dan sesudah (pengguna sudah masuk). */
    protected function recordMaintenanceVia(Asset $asset, string $date, ?string $expectedNext = null, bool $photos = false, ?Tenant $tenant = null): TestResponse
    {
        $body = [
            'maintenance_date' => $date,
            'master_work_type_id' => $this->workTypeId($tenant ?? $this->sy),
            'cost' => '250000',
            'condition_note' => 'Selesai dibersihkan',
        ];

        if ($expectedNext !== null) {
            $body['update_schedule'] = '1';
            $body['expected_next_due_at'] = $expectedNext;
        }

        if ($photos) {
            $body['photo_before'] = $this->jpeg();
            $body['photo_after'] = $this->jpeg();
        }

        return $this->post(route('assets.maintenances.store', $asset->id), $body);
    }

    /** @return list<string> semua berkas pada disk privat (fake) */
    protected function localFiles(): array
    {
        $files = Storage::disk('local')->allFiles();
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * Jalur berkas yang tercatat di kolom basis data (dokumen PO, invoice, foto vendor, foto pemeliharaan).
     *
     * @return list<string>
     */
    protected function recordedPaths(): array
    {
        $paths = [];

        foreach ([
            'purchase_orders' => ['offer_path', 'signed_scan_path', 'confirmation_scan_path'],
            'purchase_order_payments' => ['invoice_path'],
            'vendor_work_photos' => ['path'],
            'asset_maintenances' => ['photo_before_path', 'photo_after_path'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $paths = [...$paths, ...DB::table($table)->whereNotNull($column)->pluck($column)->all()];
            }
        }

        sort($paths, SORT_STRING);

        return array_values($paths);
    }
}
