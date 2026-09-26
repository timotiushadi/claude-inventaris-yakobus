<?php

namespace App\Http\Controllers\Assets;

use App\Contracts\Invoice\InvoiceReader;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\CreateInvoiceDraftsRequest;
use App\Support\Invoice\InvoiceDraftBuilder;
use App\Support\Invoice\InvoiceFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SCR-C07 Unggah Invoice & Hasil Baca (`invoice_ocr`) dan SCR-C08 Pemilahan
 * Item Invoice (`invoice_split`), checkpoint 4.2b, dasar keputusan ADR-0011.
 *
 * Alur: unggah ({@see upload()}) menyimpan berkas ke disk privat dan meminta
 * {@see InvoiceReader} membacanya; hasilnya hanya dikembalikan ke peramban
 * untuk disunting petugas dan **tidak disimpan** (BR-117). Bila pembaca
 * gagal, balasan tetap sukses dengan `reading: null` -- layar jatuh ke isian
 * manual (BR-118), bukan halaman galat. Pilihan petugas kemudian menjadi draft
 * lewat {@see drafts()}.
 *
 * Wewenang: `asset.manage` + `asset.bulk-draft`, sama dengan wizard dan draft.
 */
class AssetInvoiceController extends Controller
{
    public function __construct(
        protected InvoiceReader $reader,
        protected InvoiceFiles $files,
        protected TenantContext $context,
    ) {}

    public function create(): Response
    {
        return Inertia::render('assets/invoice', [
            'maxUploadKb' => (int) config('gemini.max_upload_kb'),
            'readingEnabled' => is_string(config('gemini.api_key')) && config('gemini.api_key') !== '',
            'maxUnits' => InvoiceDraftBuilder::MAX_UNITS,
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'invoice' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:'.(int) config('gemini.max_upload_kb')],
        ]);

        $file = $request->file('invoice');
        $path = $this->files->store($file, $this->context->id());
        $mime = strtolower((string) $file->getClientOriginalExtension()) === 'pdf'
            ? 'application/pdf'
            : (str_contains((string) $file->getMimeType(), 'png') ? 'image/png' : 'image/jpeg');

        $reading = $this->reader->read((string) file_get_contents($file->getRealPath()), $mime);

        return response()->json([
            'invoice_path' => $path,
            'file_url' => route('assets.invoice.file', basename($path), absolute: false),
            'is_pdf' => $mime === 'application/pdf',
            'reading' => $reading?->toArray(),
        ]);
    }

    /**
     * Baca ulang berkas yang sudah terunggah (tombol "Coba baca lagi" saat
     * pembacaan gagal). Berkas tidak diunggah dua kali; hanya berkas milik
     * tenant aktif yang boleh dibaca.
     */
    public function read(Request $request): JsonResponse
    {
        $path = (string) $request->validate(['invoice_path' => ['required', 'string']])['invoice_path'];

        abort_unless($this->files->existsForTenant($path, $this->context->id()), 422);

        $mime = str_ends_with($path, '.pdf')
            ? 'application/pdf'
            : (str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg');

        $reading = $this->reader->read((string) Storage::disk(InvoiceFiles::DISK)->get($path), $mime);

        return response()->json(['reading' => $reading?->toArray()]);
    }

    /**
     * Tampilkan berkas invoice milik tenant aktif (pratinjau berdampingan).
     */
    public function file(string $file): StreamedResponse
    {
        $path = 'invoices/'.$this->context->id().'/'.$file;

        abort_unless($this->files->existsForTenant($path, $this->context->id()), 404);

        return Storage::disk(InvoiceFiles::DISK)->response($path);
    }

    public function drafts(CreateInvoiceDraftsRequest $request, InvoiceDraftBuilder $builder): RedirectResponse
    {
        $drafts = $builder->create($request->draftData(), (string) Auth::id());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.asset_invoice.flash.drafts_created', ['count' => count($drafts)]),
        ]);

        return to_route('assets.drafts.index');
    }
}
