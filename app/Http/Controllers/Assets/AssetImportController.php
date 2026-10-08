<?php

namespace App\Http\Controllers\Assets;

use App\Exceptions\AssetImportException;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Support\Assets\AssetImportProcessor;
use App\Support\Assets\AssetImportRules;
use App\Support\Assets\AssetImportTemplateBuilder;
use App\Support\Assets\AssetWizardOptions;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SCR-C06 Impor Excel (`asset_import`), checkpoint 4.3b (BR-124--126, G-16,
 * G-18). Empat langkah (UF-04): unduh templat -> unggah, pemetaan kolom,
 * hasil validasi, konfirmasi. Wewenang: `asset.import-excel` (Admin saja).
 *
 * Setiap sesi impor disimpan sementara di disk privat
 * `asset-imports/{tenant}/{session}` -- berkas asli, hasil baca sheet, dan
 * hasil validasi -- supaya Admin bisa berpindah antar langkah tanpa
 * mengunggah ulang. Sesi terikat ke pengguna yang memulainya dan dibuang
 * sesudah konfirmasi atau dibatalkan. Baris lolos langsung menjadi aset
 * final, tidak lewat `asset_drafts` (G-18) -- Langkah 3 (Hasil Validasi)
 * adalah titik "cek dulu" sebelum apa pun tersimpan.
 */
class AssetImportController extends Controller
{
    private const DISK = 'local';

    public function __construct(
        protected AssetImportProcessor $processor,
        protected AssetWizardOptions $options,
        protected TenantContext $context,
    ) {}

    public function index(): Response
    {
        return Inertia::render('assets/import', [
            'maxRows' => AssetImportRules::MAX_ROWS,
        ]);
    }

    public function template(): StreamedResponse
    {
        $spreadsheet = (new AssetImportTemplateBuilder)->build($this->options->toArray());
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer): void {
            $writer->save('php://output');
        }, 'templat-impor-aset.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ]);

        $file = $request->file('file');
        $session = (string) Str::uuid();
        $folder = $this->folder($session);

        $storedPath = $file->storeAs($folder, 'source.xlsx', self::DISK);
        abort_if($storedPath === false, 500, 'Gagal menyimpan berkas impor.');

        $this->putJson("{$folder}/manifest.json", [
            'user_id' => Auth::id(),
            'filename' => $file->getClientOriginalName(),
            'created_at' => now()->toIso8601String(),
        ]);

        $read = $this->processor->readWorkbook(Storage::disk(self::DISK)->path($storedPath));
        $this->putJson("{$folder}/pending.json", $read);

        return response()->json([
            'session' => $session,
            'filename' => $file->getClientOriginalName(),
            'sheets' => array_map(fn (array $sheet): array => $this->sheetSummary($sheet), $read['sheets']),
            'total_rows' => $read['total_rows'],
            'exceeds_max' => $read['exceeds_max'],
        ]);
    }

    /**
     * Langkah 2 -> 3: terapkan pemetaan (default saran otomatis, dengan
     * koreksi Admin bila ada) dan validasi tiap baris.
     */
    public function validateImport(Request $request, string $session): JsonResponse
    {
        $data = $request->validate([
            'mapping' => ['nullable', 'array'],
        ]);

        $pending = $this->readSession($session, 'pending.json');
        $validated = $this->processor->validate($pending['sheets'], $data['mapping'] ?? []);

        $this->putJson($this->folder($session).'/result.json', $validated);

        return response()->json([
            'summary' => $validated['summary'],
            'sheets' => array_map(fn (array $sheet): array => [
                'sheet_name' => $sheet['sheet_name'],
                'subcategory_label' => $sheet['subcategory_label'],
                'headers' => $sheet['headers'],
                'rows' => array_map(fn (array $row): array => [
                    'row' => $row['row'],
                    'status' => $row['status'],
                    'reasons' => $row['reasons'],
                    'raw' => $row['raw'],
                ], $sheet['rows']),
            ], $validated['sheets']),
        ]);
    }

    public function failures(string $session): StreamedResponse
    {
        $result = $this->readSession($session, 'result.json');
        $spreadsheet = $this->processor->buildFailureWorkbook($result['sheets']);
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer): void {
            $writer->save('php://output');
        }, 'baris-gagal-impor-aset.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function confirm(string $session): RedirectResponse
    {
        $manifest = $this->manifest($session);
        $result = $this->readSession($session, 'result.json');

        abort_if($result['summary']['passed'] === 0, 422, __('ui.asset_import.flash.nothing_to_import'));

        try {
            $assets = $this->processor->confirm($result['sheets'], $manifest['filename'], (string) Auth::id(), $session);
        } catch (AssetImportException $exception) {
            // Sesi sudah dikonfirmasi permintaan lain: sisa berkas sementara dibuang.
            $this->cleanup($session);

            throw $exception;
        }

        $this->cleanup($session);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.asset_import.flash.done', ['count' => count($assets)]),
        ]);

        if (count($assets) === 1) {
            return to_route('assets.finalized', $assets[0]);
        }

        return redirect(route('assets.stickers.index').'?'.http_build_query([
            'ids' => array_map(fn (Asset $asset): string => $asset->id, $assets),
        ]));
    }

    public function destroy(string $session): JsonResponse
    {
        $this->manifest($session); // memastikan sesi memang milik pengguna ini
        $this->cleanup($session);

        return response()->json(['ok' => true]);
    }

    protected function folder(string $session): string
    {
        return 'asset-imports/'.$this->context->id().'/'.$session;
    }

    protected function putJson(string $path, mixed $data): void
    {
        Storage::disk(self::DISK)->put($path, json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    protected function manifest(string $session): array
    {
        $path = $this->folder($session).'/manifest.json';

        abort_unless(Storage::disk(self::DISK)->exists($path), 404);

        $manifest = json_decode(Storage::disk(self::DISK)->get($path), true);

        abort_unless(is_array($manifest) && $manifest['user_id'] === Auth::id(), 404);

        return $manifest;
    }

    /**
     * @return array<string, mixed>
     */
    protected function readSession(string $session, string $file): array
    {
        $this->manifest($session);
        $path = $this->folder($session)."/{$file}";

        abort_unless(Storage::disk(self::DISK)->exists($path), 404);

        return json_decode(Storage::disk(self::DISK)->get($path), true);
    }

    protected function cleanup(string $session): void
    {
        Storage::disk(self::DISK)->deleteDirectory($this->folder($session));
    }

    /**
     * @param  array<string, mixed>  $sheet
     * @return array<string, mixed>
     */
    protected function sheetSummary(array $sheet): array
    {
        return [
            'sheet_name' => $sheet['sheet_name'],
            'subcategory_label' => $sheet['subcategory_label'],
            'subcategory_found' => $sheet['subcategory_found'],
            'headers' => $sheet['headers'],
            'mapping' => $sheet['mapping'],
            'fields' => $sheet['fields'],
            'row_count' => $sheet['row_count'],
        ];
    }
}
