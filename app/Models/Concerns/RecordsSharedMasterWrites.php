<?php

namespace App\Models\Concerns;

use App\Exceptions\SharedMasterWriteException;
use App\Models\SharedMasterAuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Jejak penulisan tabel data induk bersama (BR-180, keputusan K-8 Fase 3).
 *
 * Dipasang pada model master bersama (tanpa `tenant_id`) bersama
 * {@see IsMasterData}. Setiap penulisan oleh pengguna menghasilkan satu baris
 * {@see SharedMasterAuditLog} per tindakan: dibuat, diubah, dinonaktifkan,
 * diaktifkan kembali, dibuang.
 *
 * Penulisan tanpa pengguna masuk (seeder, perintah artisan) tidak dicatat:
 * itu data awal sistem, bukan tulisan Admin dari satu tenant (PRD-10
 * § Batasan). Penulisan oleh pengguna tanpa tenant aktif ditolak sebelum
 * menyentuh database, karena tenant asal wajib tercatat.
 *
 * @phpstan-require-extends Model
 */
trait RecordsSharedMasterWrites
{
    public static function bootRecordsSharedMasterWrites(): void
    {
        $guard = function (Model $model): void {
            if (Auth::check() && ! app(TenantContext::class)->has()) {
                throw SharedMasterWriteException::missingTenant($model->getTable());
            }
        };

        static::saving($guard);
        static::deleting($guard);

        static::created(function (Model $model): void {
            /** @var Model&self $model */
            $model->recordSharedMasterWrite('created');
        });

        static::updated(function (Model $model): void {
            /** @var Model&self $model */
            if ($model->wasChanged('is_active')) {
                $model->recordSharedMasterWrite($model->getAttribute('is_active') ? 'reactivated' : 'deactivated');
            }

            $ignored = ['is_active', $model->getUpdatedAtColumn()];

            if (array_diff(array_keys($model->getChanges()), $ignored) !== []) {
                $model->recordSharedMasterWrite('updated');
            }
        });

        static::deleted(function (Model $model): void {
            /** @var Model&self $model */
            $model->recordSharedMasterWrite('discarded');
        });
    }

    /**
     * @param  'created'|'updated'|'deactivated'|'reactivated'|'discarded'  $action
     */
    protected function recordSharedMasterWrite(string $action): void
    {
        $actor = Auth::user();

        if ($actor === null) {
            return;
        }

        SharedMasterAuditLog::query()->create([
            'actor_id' => $actor->getAuthIdentifier(),
            'tenant_id' => app(TenantContext::class)->id(),
            'table_name' => $this->getTable(),
            'record_id' => (string) $this->getKey(),
            'action' => $action,
        ]);
    }
}
