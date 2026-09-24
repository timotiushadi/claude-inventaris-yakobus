<?php

namespace App\Actions\MasterData;

use App\Contracts\MasterData\MasterRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Buang banyak baris master sekaligus -- bar "N dipilih — Hapus" pada tabel
 * master baku (pola Figma Grup L, checkpoint 3.1).
 *
 * Baris yang masih dipakai tidak ikut dibuang dan dilaporkan kembali; baris
 * lain tetap dibuang. Satu baris yang dipakai tidak menggagalkan seluruh
 * pilihan -- pengguna diberi tahu baris mana yang tertahan (BR-09).
 *
 * Id yang tidak ditemukan (tidak ada, sudah dibuang, atau milik tenant lain
 * pada master bertenant) menggagalkan seluruh permintaan dengan 404 sebelum
 * apa pun dibuang.
 */
class DiscardMasterRecords
{
    /**
     * @param  class-string<Model&MasterRecord>  $modelClass
     * @param  list<string>  $ids
     * @return array{discarded: list<string>, rejected: list<string>}
     */
    public function handle(string $modelClass, array $ids): array
    {
        $ids = array_values(array_unique($ids));

        return DB::transaction(function () use ($modelClass, $ids): array {
            $records = $modelClass::query()->whereKey($ids)->get();

            if ($records->count() !== count($ids)) {
                throw (new ModelNotFoundException)->setModel($modelClass, array_values(array_diff($ids, $records->modelKeys())));
            }

            $discarded = [];
            $rejected = [];

            foreach ($records as $record) {
                if (! $record instanceof MasterRecord) {
                    throw new LogicException("[{$modelClass}] bukan baris master (MasterRecord).");
                }

                if ($record->isInUse()) {
                    $rejected[] = (string) $record->getKey();

                    continue;
                }

                $record->discard();
                $discarded[] = (string) $record->getKey();
            }

            return ['discarded' => $discarded, 'rejected' => $rejected];
        });
    }
}
