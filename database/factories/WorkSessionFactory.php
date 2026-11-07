<?php

namespace Database\Factories;

use App\Enums\WorkSessionCloseReason;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\WorkSessions\WorkSessionManager;
use App\Support\WorkSessions\WorkSessionTiming;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Data uji Sesi Kerja Vendor, TIDAK lewat penulis ({@see WorkSessionManager}): tidak menulis
 * event dan tidak memeriksa status PO. Dibuat TERBUKA (slot = id PO) di tenant milik PO-nya. Sidik token acak (hasil
 * `hash('sha256', ...)` dari string acak; teks tokennya tidak dikenal). State {@see self::closed()} dan
 * {@see self::expired()} untuk bentuk baris yang sah menurut penjaga model. Test perilaku penulis memakai
 * WorkSessionManager, bukan pabrik ini.
 *
 * @extends Factory<WorkSession>
 */
class WorkSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'tenant_id' => fn (array $attributes): string => PurchaseOrder::query()
                ->withoutGlobalScopes()->whereKey($attributes['purchase_order_id'])->valueOrFail('tenant_id'),
            'spk_number' => fn (): string => 'SPK/'.fake()->unique()->numerify('####'),
            'session_date' => null,
            'token_hash' => fn (): string => hash('sha256', Str::random(48)),
            'token_issued_at' => fn (): CarbonImmutable => CarbonImmutable::now('UTC'),
            'token_issued_by' => User::factory(),
            'opened_by' => fn (array $attributes): string => $attributes['token_issued_by'],
            'open_purchase_order_id' => fn (array $attributes): string => $attributes['purchase_order_id'],
        ];
    }

    /**
     * Sesi yang sudah ditutup: `closed_*` terisi dan slot dikosongkan (lewat `unlocking()` sesudah dibuat).
     */
    public function closed(WorkSessionCloseReason $reason = WorkSessionCloseReason::Petugas, ?CarbonImmutable $at = null): static
    {
        return $this->afterCreating(function (WorkSession $session) use ($reason, $at): void {
            WorkSession::unlocking(['closed_at', 'closed_reason', 'closed_by', 'open_purchase_order_id'], function () use ($session, $reason, $at): void {
                $session->forceFill([
                    'closed_at' => $at ?? CarbonImmutable::now('UTC'),
                    'closed_reason' => $reason,
                    'closed_by' => in_array($reason, [WorkSessionCloseReason::Petugas, WorkSessionCloseReason::PoDibatalkan], true) ? $session->opened_by : null,
                    'open_purchase_order_id' => null,
                ])->save();
            });
        });
    }

    /**
     * Sesi yang dibuat `$daysAgo` hari (WIB) sebelum sekarang dan masih terbuka di database: bila `$daysAgo` >=
     * {@see WorkSessionTiming::LIFETIME_DAYS} penilai menyebutnya habis (penutupan `otomatis` belum ditulis).
     */
    public function expired(int $daysAgo = WorkSessionTiming::LIFETIME_DAYS + 1): static
    {
        return $this->state(fn (): array => [
            'created_at' => CarbonImmutable::now('UTC')->subDays($daysAgo),
            'updated_at' => CarbonImmutable::now('UTC')->subDays($daysAgo),
        ]);
    }
}
