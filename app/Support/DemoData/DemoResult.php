<?php

namespace App\Support\DemoData;

/**
 * Ringkasan satu jalan `demo:seed`: per tenant dan per jenis data, berapa yang DIBUAT dan berapa yang SUDAH ADA
 * (dilewati). Hanya hitungan; tidak memuat model, id, atau teks galat. Dicetak perintah apa adanya.
 */
final class DemoResult
{
    /** @var array<string, array<string, array{created: int, existing: int}>> kode tenant => jenis => hitungan */
    private array $counts = [];

    public function created(string $tenantCode, string $kind, int $amount = 1): void
    {
        $this->counts[$tenantCode][$kind] ??= ['created' => 0, 'existing' => 0];
        $this->counts[$tenantCode][$kind]['created'] += $amount;
    }

    public function existing(string $tenantCode, string $kind, int $amount = 1): void
    {
        $this->counts[$tenantCode][$kind] ??= ['created' => 0, 'existing' => 0];
        $this->counts[$tenantCode][$kind]['existing'] += $amount;
    }

    /**
     * @return array<string, array<string, array{created: int, existing: int}>>
     */
    public function all(): array
    {
        return $this->counts;
    }

    public function totalCreated(): int
    {
        $total = 0;

        foreach ($this->counts as $kinds) {
            foreach ($kinds as $count) {
                $total += $count['created'];
            }
        }

        return $total;
    }
}
