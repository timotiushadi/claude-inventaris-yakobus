<?php

namespace Tests\Feature\Assets;

use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Models\User;
use App\Support\Assets\AssetMover;
use App\Support\Assets\AssetTransferOptions;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * T19 (checkpoint 5.7, G-183): `AssetTransferOptions::destinationBlockedReason()` adalah aturan kedua di kelas pilihan
 * (sepola G-112) dan HARUS sama dengan dua pihak lain: pilihan `rooms(null)` dan penulis `AssetMover::move()`.
 * Invarian: alasan null <=> id ada di `rooms(null)` <=> `move()` berhasil; bila gagal, `reason` pengecualian
 * sama dengan alasan yang dilaporkan.
 */
class AssetTransferOptionsDestinationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterStatusSeeder::class);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        app(TenantContext::class)->set($this->tenant);
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function destinationStates(): array
    {
        return [
            'ruangan aktif biasa' => ['active', null],
            'ruangan nonaktif' => ['inactive', AssetTransferException::REASON_DESTINATION_UNAVAILABLE],
            'ruangan placeholder Tidak Diketahui' => ['placeholder', AssetTransferException::REASON_DESTINATION_PLACEHOLDER],
            'ruangan aktif di bawah Lokasi Utama nonaktif' => ['inactive_main', null],
            'ruangan yang sudah dibuang' => ['trashed', AssetTransferException::REASON_DESTINATION_UNAVAILABLE],
            'ruangan milik tenant lain' => ['foreign', AssetTransferException::REASON_DESTINATION_UNAVAILABLE],
        ];
    }

    #[DataProvider('destinationStates')]
    public function test_blocked_reason_agrees_with_the_room_choices_and_the_mover(string $state, ?string $expected): void
    {
        $asset = Asset::factory()->create([
            'tenant_id' => $this->tenant->id,
            'master_status_id' => MasterStatus::query()->where('code', 'BAIK')->firstOrFail()->id,
        ]);
        // Kode Lokasi Utama acak milik pabrik aset tidak boleh bertabrakan dengan kode Lokasi Utama uji ini.
        $destination = $this->destinationIn($state, (string) $asset->location?->parent?->code);
        $options = app(AssetTransferOptions::class);

        $reason = $options->destinationBlockedReason($destination);
        $listed = in_array($destination->id, array_column($options->rooms(null), 'id'), true);

        $this->assertSame($expected, $reason);
        $this->assertSame($reason === null, $listed, 'Alasan null harus sama dengan "ada di rooms(null)".');

        try {
            app(AssetMover::class)->move(
                $asset,
                $destination->id,
                TransferReason::factory()->create(['tenant_id' => $this->tenant->id])->id,
                $asset->location_id,
                User::factory()->create(),
            );
            $moved = true;
        } catch (AssetTransferException $e) {
            $moved = false;
            $this->assertSame($reason, $e->reason, 'Alasan penulis harus sama dengan alasan petunjuk.');
        }

        $this->assertSame($reason === null, $moved, 'Alasan null harus sama dengan "move() berhasil".');
    }

    private function destinationIn(string $state, string $takenMainCode): Location
    {
        [$mainCode, $otherMainCode] = array_values(array_diff(['30', '50', '70'], [$takenMainCode]));
        $main = Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => $mainCode]);

        return match ($state) {
            'inactive' => Location::factory()->room($main)->create(['is_active' => false]),
            'placeholder' => Location::factory()->room(
                Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => Location::CODE_UNKNOWN]),
            )->create(),
            'inactive_main' => Location::factory()->room(
                Location::factory()->create(['tenant_id' => $this->tenant->id, 'code' => $otherMainCode, 'is_active' => false]),
            )->create(),
            'trashed' => tap(Location::factory()->room($main)->create(), fn (Location $room) => $room->delete()),
            'foreign' => Location::factory()->room(Location::factory()->create(['code' => '30']))->create(),
            default => Location::factory()->room($main)->create(),
        };
    }
}
