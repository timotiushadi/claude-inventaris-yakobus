<?php

namespace App\Support\WorkSessions;

use App\Enums\WorkSessionState;
use App\Exceptions\WorkSessionException;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\Concurrency\ConcurrencyFailure;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Bagian Sesi Kerja pada payload Detail PO (SCR-G09 sebagai tab, checkpoint 6.7c, G-320..G-324). Daftar putih literal; semua baris
 * lewat {@see WorkSessionPayload} (tanpa token, sidik token, tenant, id PO, dan id pengguna) dan keadaan batas waktu hanya dari
 * {@see WorkSessionTiming} dengan `$now` yang DIBEKUKAN SEKALI oleh pemanggil.
 *
 * Tiga keluaran dengan wewenang berbeda (Policy `openWorkSession` = `vendor.work-session.open` DAN `maintenance.view`):
 *  - `can_manage`, `work_sessions` (SEMUA sesi PO, terbaru dulu, tanpa paginasi, satu kueri), dan `open_blocked_reason`: hanya
 *    bagi pemegang kapabilitas sesi (Admin tidak, keputusan pemilik);
 *  - `open_work_session` (`spk_number`, `state`, `deadline_date` sesi yang berjalan, atau null): bagi pemegang kapabilitas sesi
 *    ATAU pemegang pembatalan (`$canCancel`, untuk kotak "sesi kerja berjalan" SCR-G15, G-293 (e)); pemegang batal tanpa
 *    kapabilitas sesi hanya mendapat satu kueri slot, bukan daftar;
 *  - bagi yang tak berhak atas keduanya: semua null, NOL kueri.
 *
 * "Berjalan" = terbuka atau menjelang batas (H-7); sesi yang sudah lewat batas tetapi belum tertulis `otomatis` BUKAN berjalan
 * (penulisnya, `closeIfExpired`, dipanggil controller sebelum bacaan ini; bila gagal ditelan, baris tampil `expired`).
 */
class WorkSessionScreenPayload
{
    public function __construct(protected WorkSessionManager $manager) {}

    /**
     * Tulis penutupan `otomatis` untuk sesi PO ini yang sudah lewat batas (G-321, keputusan pemilik 2): layar ikut menulis,
     * seperti ADR-0013 butir 5. Tiap penutupan = transaksi pendek sendiri lewat {@see WorkSessionManager::closeIfExpired()}
     * (bukan di dalam transaksi). Hanya bagi yang berhak atas bagian sesi (kapabilitas sesi, atau pembatalan yang masih
     * mungkin); selain itu NOL kueri. Kegagalan basis data ditelan dan dilaporkan: layar tetap tampil dan baris yang gagal
     * ditulis tampil `expired`.
     */
    public function closeExpired(User $user, PurchaseOrder $order, CarbonInterface $now, bool $canCancel): void
    {
        if (! $canCancel && ! $user->can('openWorkSession', $order)) {
            return;
        }

        try {
            foreach (WorkSession::query()->where('purchase_order_id', $order->id)->expired($now)->get() as $session) {
                $this->manager->closeIfExpired($session, $now);
            }
        } catch (QueryException $e) {
            // Korban deadlock / batas tunggu kunci: satu WARNING tanpa jejak galat (pola ConcurrencyFailure); selain itu galat penuh.
            if (ConcurrencyFailure::detects($e)) {
                Log::warning('Penutupan otomatis sesi kerja dilewati karena kegagalan proses basis data.', ['purchase_order_id' => $order->id]);

                return;
            }

            report($e);
        }
    }

    /**
     * @return array{can_manage: bool, work_sessions: list<array<string, mixed>>|null, open_work_session: array{spk_number: string, state: string, deadline_date: string}|null, open_blocked_reason: string|null}
     */
    public function for(User $user, PurchaseOrder $order, CarbonInterface $now, bool $canCancel): array
    {
        $manage = $user->can('openWorkSession', $order);

        if (! $manage && ! $canCancel) {
            return ['can_manage' => false, 'work_sessions' => null, 'open_work_session' => null, 'open_blocked_reason' => null];
        }

        if (! $manage) {
            /** @var WorkSession|null $slot */
            $slot = WorkSession::query()->where('open_purchase_order_id', $order->id)->first();

            return [
                'can_manage' => false,
                'work_sessions' => null,
                'open_work_session' => $slot === null ? null : $this->running($slot, $now),
                'open_blocked_reason' => null,
            ];
        }

        $sessions = WorkSession::query()
            ->where('purchase_order_id', $order->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $running = null;
        $rows = [];

        foreach ($sessions as $session) {
            $rows[] = WorkSessionPayload::for($session, $now);
            $running ??= $this->running($session, $now);
        }

        return [
            'can_manage' => true,
            'work_sessions' => $rows,
            'open_work_session' => $running,
            'open_blocked_reason' => $this->openBlockedReason($order, $running !== null),
        ];
    }

    /**
     * Alasan Buka Sesi nonaktif (G-307), teks dari alasan penulis yang sama; null bila boleh. Status PO lebih dulu (murni),
     * lalu sesi yang masih berjalan. Aturan statusnya satu sumber: {@see WorkSessionManager::statusAllowsSessions()}.
     */
    protected function openBlockedReason(PurchaseOrder $order, bool $hasRunning): ?string
    {
        if (! WorkSessionManager::statusAllowsSessions($order->status)) {
            return WorkSessionException::messageFor(WorkSessionException::REASON_PO_STATUS_NOT_ALLOWED);
        }

        return $hasRunning ? WorkSessionException::messageFor(WorkSessionException::REASON_SESSION_ALREADY_OPEN) : null;
    }

    /**
     * @return array{spk_number: string, state: string, deadline_date: string}|null null bila sesi tertutup atau sudah lewat batas
     */
    protected function running(WorkSession $session, CarbonInterface $now): ?array
    {
        $timing = WorkSessionTiming::evaluate($session, $now);

        if (! in_array($timing->state, [WorkSessionState::Open, WorkSessionState::Expiring], true)) {
            return null;
        }

        return ['spk_number' => $session->spk_number, 'state' => $timing->state->value, 'deadline_date' => $timing->deadlineDate];
    }
}
