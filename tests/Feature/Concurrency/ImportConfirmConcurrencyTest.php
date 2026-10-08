<?php

namespace Tests\Feature\Concurrency;

use App\Models\Asset;
use App\Models\ImportBatch;
use App\Support\Assets\AssetImportProcessor;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\BuildsImportWorkbook;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\TestCase;

/**
 * Checkpoint 4.7b (G-61, dugaan F-2): konfirmasi impor Excel untuk sesi yang
 * SAMA dikirim dua kali bersamaan -- hanya satu batch dan satu set aset yang
 * boleh terimpor.
 *
 * Yang diuji adalah `AssetImportController::confirm()` sungguhan di dua proses
 * PHP terpisah (bukan hanya `AssetImportProcessor::confirm()`): klaim atas
 * sesi, kalau ada, hidup di controller (membaca berkas sesi -> memproses ->
 * membuang sesi). Prosesor sendiri memang tidak idempoten; melewatinya saja
 * tidak akan membuktikan apa pun. Middleware tidak dijalankan: pengguna dan
 * tenant dipasang langsung oleh pekerja.
 *
 * Titik tahan: induk mengunci baris Divisi yang dirujuk kunci asing
 * `assets.division_id`, sehingga INSERT aset pertama menunggu. Kedua anak
 * sudah membaca berkas sesi sebelum tertahan; anak kedua tertahan di kunci
 * penghitung nomor yang dipegang anak pertama.
 */
#[Group('mysql')]
class ImportConfirmConcurrencyTest extends TestCase
{
    use BuildsConcurrencyWorld, BuildsImportWorkbook, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private ?string $sessionFolder = null;

    protected function tearDownImportConfirmConcurrencyTest(): void
    {
        if ($this->sessionFolder !== null) {
            Storage::disk('local')->deleteDirectory($this->sessionFolder);
        }
    }

    public function test_m7_confirming_the_same_import_session_twice_imports_only_once(): void
    {
        $item = $this->makeItem();
        $room = $this->makeRoom();

        $path = $this->writeImportWorkbook($item, [
            $this->importRow($item, $room, 'IMP-1'),
            $this->importRow($item, $room, 'IMP-2'),
        ]);

        // Sesi impor yang sudah lewat Langkah 3 (hasil validasi), persis yang
        // disimpan AssetImportController::upload()/validateImport().
        $processor = app(AssetImportProcessor::class);
        $validated = $processor->validate($processor->readWorkbook($path)['sheets'], []);
        $this->assertSame(['total' => 2, 'passed' => 2, 'failed' => 0], $validated['summary']);

        $session = (string) Str::uuid();
        $this->sessionFolder = 'asset-imports/'.$this->sy->id.'/'.$session;
        $disk = Storage::disk('local');
        $disk->put($this->sessionFolder.'/manifest.json', json_encode(['user_id' => $this->admin->id, 'filename' => 'impor.xlsx', 'created_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR));
        $disk->put($this->sessionFolder.'/result.json', json_encode($validated, JSON_THROW_ON_ERROR));

        $params = ['tenant_id' => $this->sy->id, 'user_id' => $this->admin->id, 'session' => $session];
        $results = $this->raceBehindRowLock('divisions', $this->division()->id, [['import_confirm', $params], ['import_confirm', $params]]);

        $succeeded = array_values(array_filter($results, fn (array $r): bool => $r['ok']));
        $failed = array_values(array_filter($results, fn (array $r): bool => ! $r['ok']));

        $this->assertSame(
            1,
            ImportBatch::query()->count(),
            'Satu sesi impor hanya boleh menjadi satu batch (F-2). Hasil anak: '.json_encode($results),
        );
        $this->assertSame(2, Asset::query()->where('imported_without_photo', true)->count(), 'Hanya dua baris sesi yang menjadi aset. Hasil anak: '.json_encode($results));
        $this->assertCount(1, $succeeded, 'Tepat satu konfirmasi berhasil. Hasil anak: '.json_encode($results));
        $this->assertCount(1, $failed, 'Konfirmasi kedua harus ditolak terkendali. Hasil anak: '.json_encode($results));
        $this->assertFalse(is_a($failed[0]['exception']['class'], QueryException::class, true), 'Penolakan harus terkendali, bukan galat database: '.json_encode($failed[0]));
        $this->assertFalse($disk->exists($this->sessionFolder), 'Sesi impor dibuang setelah konfirmasi.');
    }
}
