<?php

namespace App\Http\Controllers\MasterData\Concerns;

use App\Actions\MasterData\DiscardMasterRecords;
use App\Contracts\MasterData\MasterRecord;
use App\Support\Concurrency\ConcurrencyFailure;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Inertia\Inertia;

/**
 * Buang massal + pesan hasilnya untuk kontroler master (checkpoint 3.2).
 * Baris yang masih dipakai tidak ikut dibuang dan disebut namanya
 * (keputusan pemilik proyek 3.1: sebagian dibuang, sisanya dilaporkan).
 */
trait DiscardsMasterRows
{
    /**
     * @param  class-string<Model&MasterRecord>  $modelClass
     * @param  list<string>  $ids
     */
    protected function discardAndFlash(string $modelClass, array $ids, string $labelColumn): void
    {
        $labels = $modelClass::query()->whereKey($ids)->pluck($labelColumn, 'id');
        $result = app(DiscardMasterRecords::class)->handle($modelClass, $ids);

        if ($result['rejected'] === []) {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => __('ui.master_data.flash.discarded', ['count' => count($result['discarded'])]),
            ]);

            return;
        }

        $names = collect($result['rejected'])->map(fn (string $id): string => (string) $labels->get($id))->implode(', ');

        Inertia::flash('toast', [
            'type' => 'warning',
            'message' => __('ui.master_data.flash.discard_partial', [
                'count' => count($result['discarded']),
                'names' => $names,
            ]),
        ]);
    }

    /**
     * Jalankan tulisan master; bila gagal karena deadlock / batas tunggu kunci (mis. menunggu kunci
     * milik transaksi Pemindahan Massal, G-134 butir 9) kirim toast "coba lagi" dan kembalikan false
     * -- bukan 500. Perubahan sudah dibatalkan seluruhnya oleh InnoDB.
     *
     * @param  array<string, mixed>  $context
     */
    protected function guardedWrite(string $action, array $context, Closure $write): bool
    {
        if (ConcurrencyFailure::attempt($action, $context, $write)) {
            return true;
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => __('ui.master_data.flash.concurrency_retry')]);

        return false;
    }

    protected function flashSaved(): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.master_data.flash.saved')]);
    }
}
