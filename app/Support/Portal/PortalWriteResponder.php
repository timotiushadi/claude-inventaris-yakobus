<?php

namespace App\Support\Portal;

use App\Exceptions\PurchaseOrderException;
use App\Exceptions\VendorWorkException;
use App\Exceptions\WorkSessionException;
use App\Models\PurchaseOrder;
use App\Models\WorkSession;
use App\Support\Concurrency\ConcurrencyFailure;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use LogicException;
use Throwable;

/**
 * Satu-satunya pembungkus tulisan Portal Vendor (checkpoint 6.8b, ADR-0013 butir 12 dan 18, M2, kontrak §4.3).
 *
 * Controller TIDAK membuka transaksi dan tidak membaca apa pun sebelum memanggil penulis: pemanggilan penulis
 * (`VendorWorkRecorder`, `WorkSessionManager`) adalah transaksi terluar dan pernyataan pertama di dalamnya milik penulis
 * (aset; untuk Kirim, sesi). Responder ini:
 *
 *  - menjalankan tulisan lewat {@see ConcurrencyFailure::attempt()} (deadlock/batas tunggu kunci = 409 `concurrency_retry`);
 *    konteks log HANYA id sesi dan PO, tidak pernah sidik atau token;
 *  - menangkap SECARA EKSPLISIT ketiga pengecualian domain (`VendorWorkException`, `WorkSessionException`,
 *    `PurchaseOrderException`) dan memetakannya ke tabel kontrak. Wajib: pengecualian domain merender dirinya sendiri
 *    SEBELUM callback portal di `bootstrap/app.php` (M2), dan `WorkSessionException`/`PurchaseOrderException` non-konflik
 *    berubah menjadi `ValidationException` (teks `ui`, atau `back()` dengan input lama ke cookie sesi portal);
 *  - melaporkan (`report()`) sebelum menjawab 500 `server_error`; pengecualian lain, termasuk `QueryException`
 *    non-konkurensi, ikut 500 (pesan basis data tidak pernah ke klien).
 *
 * Penolakan "sesi sudah berakhir" sesudah kunci (recorder `session_ended`) TIDAK menghapus sesi portal; GET berikutnya yang
 * merender varian SCR-H07 yang melakukannya.
 */
final class PortalWriteResponder
{
    /**
     * @param  string  $action  nama aksi untuk log konkurensi
     * @param  Closure(): array<string, mixed>  $write  memanggil penulis; mengembalikan badan JSON sukses
     * @param  int  $status  status sukses (201 untuk foto tersimpan)
     */
    public function run(string $action, PortalVisit $visit, Closure $write, int $status = 200): JsonResponse
    {
        $body = [];

        try {
            $completed = ConcurrencyFailure::attempt(
                $action,
                ['work_session_id' => $visit->session->id, 'purchase_order_id' => $visit->order->id],
                function () use (&$body, $write): void {
                    $body = $write();
                },
            );
        } catch (VendorWorkException $e) {
            return $this->fromVendorWork($e);
        } catch (WorkSessionException $e) {
            if ($e->reason === WorkSessionException::REASON_SESSION_CLOSED) {
                report($e);

                return PortalJsonError::response(VendorWorkException::REASON_SESSION_ENDED);
            }

            return $this->unexpectedDomain($e);
        } catch (PurchaseOrderException $e) {
            return $this->unexpectedDomain($e);
        } catch (ModelNotFoundException $e) {
            // Sesi atau PO hilang di bawah pemanggil (dibaca ulang oleh penulis): sama dengan sesi berakhir. Model lain yang
            // hilang adalah galat kode, bukan keadaan pengguna.
            if (in_array($e->getModel(), [WorkSession::class, PurchaseOrder::class], true)) {
                return PortalJsonError::response(VendorWorkException::REASON_SESSION_ENDED);
            }

            report($e);

            return PortalJsonError::response(PortalJsonError::SERVER_ERROR);
        } catch (Throwable $e) {
            report($e);

            return PortalJsonError::response(PortalJsonError::SERVER_ERROR);
        }

        if (! $completed) {
            return PortalJsonError::response(PortalJsonError::CONCURRENCY_RETRY);
        }

        return new JsonResponse($body, $status);
    }

    /**
     * Pengecualian domain yang tidak boleh tiba di portal (PO, sesi bukan `session_closed`, atau tanpa alasan): jalur kode yang
     * salah, dicatat sebagai ERROR lewat pembungkus (jenis pengecualian saja; pesan aslinya ikut sebagai `previous`, hanya id)
     * lalu dijawab 500. `report()` milik pengecualian domain sendiri hanya menulis INFO, jadi tidak dipakai di sini.
     */
    private function unexpectedDomain(Throwable $e): JsonResponse
    {
        report(new LogicException('Portal: pengecualian domain tak terduga ('.$e::class.').', previous: $e));

        return PortalJsonError::response(PortalJsonError::SERVER_ERROR);
    }

    private function fromVendorWork(VendorWorkException $e): JsonResponse
    {
        if ($e->reason !== null) {
            report($e);
        }

        $reason = $e->reason;

        if ($reason === null) {
            return $this->unexpectedDomain($e);
        }

        if ($reason === VendorWorkException::REASON_INVALID) {
            return PortalJsonError::invalid($e->errors);
        }

        if (in_array($reason, [VendorWorkException::REASON_PHOTO_TYPE, VendorWorkException::REASON_PHOTO_HEIC, VendorWorkException::REASON_PHOTO_PIXELS], true)) {
            return PortalJsonError::invalid(['photo' => [$reason]]);
        }

        if ($reason === VendorWorkException::REASON_SESSION_ENDED
            || $reason === VendorWorkException::REASON_NOT_IN_PO
            || in_array($reason, VendorWorkException::CONFLICT_REASONS, true)) {
            return PortalJsonError::response($reason);
        }

        return $this->unexpectedDomain($e);
    }
}
