<?php

namespace App\Http\Controllers\Movements;

use App\Http\Controllers\Controller;
use App\Http\Requests\Movements\CancelGrantRequest;
use App\Http\Requests\Movements\UploadGrantDocumentRequest;
use App\Models\InterTenantTransfer;
use App\Policies\InterTenantTransferPolicy;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\Transfers\GrantDetailPayload;
use App\Support\Transfers\GrantDocumentFiles;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SCR-F12 Cetak & Unggah BA Hibah (`grant_document`), checkpoint 5.6a, SISI ASAL saja. Parameter
 * rute `{grant}` diikat ke catatan Buku jenis Hibah milik tenant ASAL (binding di `routes/web.php`):
 * tenant tujuan dan tenant ketiga mendapat 404, bukan 403 (ADR-0012 butir 5, BR-145). Wewenang lewat
 * {@see InterTenantTransferPolicy} (`can:` di rute); penulisan lewat {@see InterTenantGrantor}.
 *
 * Berkas BA disajikan HANYA lewat {@see self::file()} dari disk privat, tidak pernah lewat URL publik.
 * Bungkus {@see ConcurrencyFailure} (S8): kegagalan proses basis data menjadi toast "coba lagi", bukan 500.
 */
class GrantController extends Controller
{
    public function show(Request $request, InterTenantTransfer $grant, GrantDetailPayload $payload): Response
    {
        return Inertia::render('grants/show', $this->page($request, $grant, $payload));
    }

    public function print(Request $request, InterTenantTransfer $grant, GrantDetailPayload $payload): Response
    {
        return Inertia::render('grants/print', $this->page($request, $grant, $payload));
    }

    public function file(InterTenantTransfer $grant): StreamedResponse
    {
        $path = $grant->document_path;

        abort_unless(
            $path !== null
            && GrantDocumentFiles::belongsToTransfer($path, $grant->from_tenant_id, $grant->id)
            && Storage::disk(GrantDocumentFiles::DISK)->exists($path),
            404,
        );

        // Selalu diunduh (attachment): CSP sandbox membuat Chrome tidak menampilkan PDF inline.
        $name = str_replace(['/', '\\'], '-', 'BA-'.$grant->transfer_number).'.'.pathinfo($path, PATHINFO_EXTENSION);

        return Storage::disk(GrantDocumentFiles::DISK)->response($path, $name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], 'attachment');
    }

    public function uploadDocument(UploadGrantDocumentRequest $request, InterTenantTransfer $grant, InterTenantGrantor $grantor): RedirectResponse
    {
        $written = ConcurrencyFailure::attempt(
            'inter_tenant_grant.close',
            ['transfer_id' => $grant->id],
            fn () => $grantor->closeAtOriginWithUpload($grant, $request->string('ba_number')->toString(), $request->file('document'), $request->user()),
        );

        return $this->finish($written, $grant, 'uploaded');
    }

    public function cancel(CancelGrantRequest $request, InterTenantTransfer $grant, InterTenantGrantor $grantor): RedirectResponse
    {
        $written = ConcurrencyFailure::attempt(
            'inter_tenant_grant.cancel',
            ['transfer_id' => $grant->id],
            fn () => $grantor->cancel($grant, $request->string('cancel_reason')->toString(), $request->user()),
        );

        return $this->finish($written, $grant, 'cancelled');
    }

    protected function finish(bool $written, InterTenantTransfer $grant, string $key): RedirectResponse
    {
        if (! $written) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('ui.inter_tenant_grant.flash.concurrency_retry')]);

            return back(303, fallback: route('grants.show', $grant));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __("ui.inter_tenant_grant.flash.{$key}")]);

        return to_route('grants.show', $grant);
    }

    /**
     * @return array<string, mixed>
     */
    protected function page(Request $request, InterTenantTransfer $grant, GrantDetailPayload $payload): array
    {
        $user = $request->user();

        return [
            'transfer' => $payload->for($grant),
            'signers' => $payload->signers(),
            'can' => [
                'upload' => $user->can('uploadGrantDocument', $grant),
                'cancel' => $user->can('cancelGrant', $grant),
                'print' => $user->can('viewGrantDocument', $grant),
            ],
            'document_href' => $grant->document_path === null ? null : route('grants.document.file', $grant, absolute: false),
            'max_kb' => (int) config('inventory.grant_document.max_kb'),
            'accepted_extensions' => GrantDocumentFiles::extensions(),
        ];
    }
}
