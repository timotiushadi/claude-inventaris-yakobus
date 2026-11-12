<?php

namespace App\Http\Controllers\Portal;

use App\Enums\VendorWorkPhotoKind;
use App\Http\Controllers\Controller;
use App\Support\Portal\PortalAssetLookup;
use App\Support\Portal\PortalErrorRenderer;
use App\Support\Portal\PortalInertia;
use App\Support\Portal\PortalJsonError;
use App\Support\Portal\PortalRequest;
use App\Support\Portal\PortalVisit;
use App\Support\Portal\PortalWorkItemPayload;
use App\Support\Portal\PortalWriteResponder;
use App\Support\VendorWork\VendorWorkRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * SCR-H04 (checkpoint 6.8b, ADR-0013 butir 3, 14-19): satu aset yang dikerjakan vendor. GET merender payload (tanpa penulis);
 * tiga POST (mulai, foto, selesai) hanya memanggil {@see VendorWorkRecorder} lewat {@see PortalWriteResponder}: controller TIDAK
 * membuka transaksi, TIDAK membaca apa pun sesudah middleware, dan TIDAK memakai binding model implisit untuk aset (nomor aset
 * adalah string rute `[^/]{1,64}`, digolongkan `ScanCodeResolver::classify()`; bukan nomor aset = 404 `not_in_po` tanpa kueri).
 * Validasi isian manual PHP murni dan berurutan, SEBELUM penulis; teks tidak pernah dipantulkan.
 */
class PortalWorkItemController extends Controller
{
    /** Isian Selesai yang diteruskan ke penulis; kunci lain dibuang. */
    private const FINISH_KEYS = ['work_note', 'is_unrepairable', 'urgent_note'];

    public function show(Request $request, string $assetNumber): Response
    {
        $payload = PortalWorkItemPayload::for(PortalVisit::fromRequest($request), $assetNumber);

        // Nomor fiktif, aset PO lain, aset tenant lain, dan kode yang bukan nomor aset: SATU halaman 404 yang sama.
        if ($payload === null) {
            return PortalInertia::render($request, PortalErrorRenderer::COMPONENT, ['status' => 404], 404);
        }

        return PortalInertia::render($request, 'portal/work-item', $payload);
    }

    public function start(Request $request, PortalWriteResponder $responder, VendorWorkRecorder $recorder, string $assetNumber): JsonResponse
    {
        $visit = PortalVisit::fromRequest($request);
        $number = PortalAssetLookup::assetNumber($assetNumber);

        if ($number === null) {
            return PortalJsonError::response('not_in_po');
        }

        return $responder->run('portal.work.start', $visit, function () use ($recorder, $visit, $number): array {
            $recorder->start($visit->session->id, $visit->presentedHash, $number, $visit->now);

            return ['result' => 'started'];
        });
    }

    public function photo(Request $request, PortalWriteResponder $responder, VendorWorkRecorder $recorder, string $assetNumber): JsonResponse
    {
        $visit = PortalVisit::fromRequest($request);
        $number = PortalAssetLookup::assetNumber($assetNumber);

        if ($number === null) {
            return PortalJsonError::response('not_in_po');
        }

        // Validasi manual BERURUTAN dan SEBELUM penulis (m5: isian multipart dari post()/file(), bukan input()).
        $post = $request->post();
        $kind = is_string($post['kind'] ?? null) ? VendorWorkPhotoKind::tryFrom($post['kind']) : null;

        if ($kind === null) {
            return PortalJsonError::invalid(['kind' => ['invalid']]);
        }

        $file = $request->file('photo');

        if (is_array($file)) {
            return PortalJsonError::invalid(['photo' => ['invalid_type']]);
        }

        if (! $file instanceof UploadedFile) {
            // Tidak ada berkas (UPLOAD_ERR_NO_FILE dipetakan Symfony ke null) atau `photo` bukan berkas.
            return PortalJsonError::invalid(['photo' => [array_key_exists('photo', $post) ? 'invalid_type' : 'required']]);
        }

        $problem = $this->uploadProblem($file);

        if ($problem !== null) {
            return $problem;
        }

        return $responder->run('portal.work.photo', $visit, function () use ($recorder, $visit, $number, $kind, $file): array {
            $photo = $recorder->addPhoto($visit->session->id, $visit->presentedHash, $number, $kind, $file, $visit->now);

            return ['result' => 'stored', 'photo' => ['id' => $photo->id, 'kind' => $photo->kind->value]];
        }, 201);
    }

    public function finish(Request $request, PortalWriteResponder $responder, VendorWorkRecorder $recorder, string $assetNumber): JsonResponse
    {
        $visit = PortalVisit::fromRequest($request);
        $number = PortalAssetLookup::assetNumber($assetNumber);

        if ($number === null) {
            return PortalJsonError::response('not_in_po');
        }

        // Badan wajib objek JSON; hanya tiga kunci diteruskan. `is_unrepairable` wajib ada (tipe ketatnya diperiksa penulis).
        $data = array_intersect_key(PortalRequest::jsonObject($request) ?? [], array_flip(self::FINISH_KEYS));

        if (! array_key_exists('is_unrepairable', $data)) {
            return PortalJsonError::invalid(['is_unrepairable' => ['required']]);
        }

        return $responder->run('portal.work.finish', $visit, function () use ($recorder, $visit, $number, $data): array {
            $recorder->finish($visit->session->id, $visit->presentedHash, $number, $data, $visit->now);

            return ['result' => 'finished'];
        });
    }

    /**
     * Pemeriksaan berkas unggahan sebelum penulis: galat unggah PHP lalu ukuran. Null bila sah.
     */
    private function uploadProblem(UploadedFile $file): ?JsonResponse
    {
        return match ($file->getError()) {
            UPLOAD_ERR_OK => $this->sizeProblem($file),
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => PortalJsonError::invalid(['photo' => ['photo_too_large']]),
            UPLOAD_ERR_NO_FILE, UPLOAD_ERR_PARTIAL => PortalJsonError::invalid(['photo' => ['required']]),
            // Server tidak dapat menyimpan unggahan (direktori sementara, disk, ekstensi): bukan salah vendor.
            default => $this->serverUploadFailure($file),
        };
    }

    /**
     * Unggahan gagal di server (direktori sementara, disk, ekstensi): dilaporkan sebagai ERROR dengan KODE saja (tanpa nama berkas),
     * dijawab 500 `server_error`.
     */
    private function serverUploadFailure(UploadedFile $file): JsonResponse
    {
        report(new RuntimeException('Unggah foto portal gagal di server: kode '.$file->getError()));

        return PortalJsonError::response(PortalJsonError::SERVER_ERROR);
    }

    private function sizeProblem(UploadedFile $file): ?JsonResponse
    {
        $size = $file->getSize();

        if ($size === false) {
            return PortalJsonError::invalid(['photo' => ['invalid_type']]);
        }

        return $size > (int) config('inventory.vendor_photo.max_kb') * 1024
            ? PortalJsonError::invalid(['photo' => ['photo_too_large']])
            : null;
    }
}
