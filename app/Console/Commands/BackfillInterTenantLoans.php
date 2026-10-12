<?php

namespace App\Console\Commands;

use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\InterTenantTransfer;
use App\Models\Tenant;
use App\Support\Concurrency\ConcurrencyFailure;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Isi mundur Buku Perpindahan Antar Tenant untuk peminjaman Internal yang masih terbuka
 * sebelum Buku lahir (ADR-0012 butir 9, G-140 butir 12, G-162, C36), checkpoint 5.5a.
 *
 * Langkah 1 -- penanda: untuk tiap tenant, Peminjam yang `internal_tenant_id`-nya masih kosong
 * dan NAMA-nya atau INSTANSI-nya persis "Internal — Tenant {Kode}" (em dash, kode tenant lain
 * yang dikenal; MRD menaruhnya di Instansi, seeder di nama) ditandai. Yang mengandung "Internal"
 * tetapi tak cocok persis, kode tak dikenal, kode milik tenant itu sendiri, nama dan instansi
 * yang menunjuk tenant berbeda, atau sasaran yang sudah punya Peminjam Internal aktif lain
 * (termasuk kandidat lain di jalan yang sama) HANYA DILAPORKAN, tidak ditandai. Peminjam yang
 * `internal_tenant_id`-nya sudah terisi tidak disentuh.
 *
 * Langkah 2 -- Buku: peminjaman TERBUKA dipilih menurut `internal_tenant_id` (bukan nama), satu
 * transaksi per peminjaman lewat {@see InterTenantTransferLedger::backfillLoan()}. Perintah
 * hanya memuat id di luar transaksi; seluruh pembacaan lain terjadi di Ledger SESUDAH aset
 * terkunci (G-123, urutan kunci aset -> baris pinjam -> penghitung). Tenant aktif ditetapkan per
 * tenant lewat `TenantContext` (tanpa `runWithout`, tanpa menulis sesi); konteks semula
 * dipulihkan di akhir, juga bila semula kosong. Peminjaman yang sudah ditutup dilewati.
 * Idempoten: jalan dua kali memberi hasil yang sama. Satu peminjaman gagal (mis. deadlock) tidak
 * menghentikan yang lain; perintah berakhir dengan status gagal bila ada.
 *
 * `--dry-run` tidak menulis apa pun, tetapi menyimpan pemetaan "akan ditandai" di memori dan
 * memakainya di langkah 2, sehingga jumlah Buku yang dilaporkan sama dengan jalan sungguhan.
 */
#[Signature('transfers:backfill-inter-tenant-loans {--dry-run : Hanya laporkan, jangan menulis apa pun}')]
#[Description('Tandai Peminjam Internal dan isi mundur Buku Perpindahan Antar Tenant untuk peminjaman terbuka')]
class BackfillInterTenantLoans extends Command
{
    private const TEXT_PREFIX = 'Internal — Tenant ';

    public function handle(TenantContext $context, InterTenantTransferLedger $ledger): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $previousTenantId = $context->idOrNull();
        $tenants = array_values(Tenant::query()->orderBy('code')->get()->all());

        if ($dryRun) {
            $this->components->info('Mode --dry-run: tidak ada yang ditulis.');
        }

        try {
            $unmatched = [];
            /** @var array<string, string> $marking borrower id => tenant sasaran, untuk yang ditandai (atau akan ditandai) */
            $marking = [];
            $this->markBorrowers($tenants, $dryRun, $marking, $unmatched);
            $stats = $this->backfillLoans($tenants, $context, $ledger, $dryRun, $marking);
        } finally {
            $previousTenantId === null ? $context->forget(false) : $context->set($previousTenantId, false);
        }

        $this->newLine();
        $this->components->twoColumnDetail('Langkah 1: Peminjam '.($dryRun ? 'akan ditandai' : 'ditandai'), (string) count($marking));
        $this->components->twoColumnDetail('Langkah 1: tak cocok (dilaporkan)', (string) count($unmatched));
        $this->components->twoColumnDetail('Langkah 2: Buku '.($dryRun ? 'akan dibuat' : 'dibuat'), (string) $stats['created']);
        $this->components->twoColumnDetail('Langkah 2: sudah punya Buku (dilewati)', (string) $stats['existing']);
        $this->components->twoColumnDetail('Langkah 2: sudah ditutup atau bukan Internal (dilewati)', (string) $stats['closed']);
        $this->components->twoColumnDetail('Langkah 2: gagal', (string) $stats['failed']);

        foreach ($unmatched as $line) {
            $this->components->warn($line);
        }

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Apakah peminjaman ini sudah punya baris Buku (dibaca ulang tiap dipanggil; basis data
     * berubah di antara dua pemanggilan, jadi hasilnya tidak boleh diingat).
     *
     * @phpstan-impure
     */
    private function hasLedgerRow(string $loanId): bool
    {
        return InterTenantTransfer::query()->where('asset_loan_id', $loanId)->exists();
    }

    /**
     * Kode tenant dari teks persis "Internal — Tenant {Kode}", atau null.
     */
    private function codeIn(?string $text): ?string
    {
        return $text !== null && str_starts_with($text, self::TEXT_PREFIX) ? substr($text, strlen(self::TEXT_PREFIX)) : null;
    }

    /**
     * @param  list<Tenant>  $tenants
     * @param  array<string, string>  $marking
     * @param  list<string>  $unmatched
     */
    private function markBorrowers(array $tenants, bool $dryRun, array &$marking, array &$unmatched): void
    {
        $byCode = [];

        foreach ($tenants as $tenant) {
            $byCode[$tenant->code] = $tenant;
        }

        /** @var array<string, true> $reserved "tenantId|sasaranId" yang sudah dipegang Peminjam aktif di jalan ini */
        $reserved = [];

        foreach ($tenants as $tenant) {
            $candidates = Borrower::query()->withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->whereNull('internal_tenant_id')
                ->whereNull('deleted_at')
                ->where(fn ($query) => $query->where('name', 'like', '%nternal%')->orWhere('institution', 'like', '%nternal%'))
                ->orderBy('name')
                ->orderBy('id')
                ->get();

            foreach ($candidates as $borrower) {
                $label = "{$tenant->code}: Peminjam \"{$borrower->name}\" (instansi \"{$borrower->institution}\")";
                $fromName = $this->codeIn($borrower->name);
                $fromInstitution = $this->codeIn($borrower->institution);

                if ($fromName !== null && $fromInstitution !== null && $fromName !== $fromInstitution) {
                    $unmatched[] = "{$label} menunjuk dua tenant berbeda lewat nama dan instansi; tidak ditandai.";

                    continue;
                }

                $target = ($fromName ?? $fromInstitution) === null ? null : ($byCode[$fromName ?? $fromInstitution] ?? null);

                if ($target === null || $target->id === $tenant->id) {
                    $unmatched[] = "{$label} tidak cocok persis dengan \"Internal — Tenant {Kode}\" (nama atau instansi; kode dikenal, bukan tenant sendiri); tidak ditandai.";

                    continue;
                }

                $key = "{$tenant->id}|{$target->id}";
                $taken = isset($reserved[$key]) || Borrower::query()->withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->where('internal_tenant_id', $target->id)
                    ->where('is_active', true)
                    ->whereNull('deleted_at')
                    ->exists();

                if ($taken && $borrower->is_active) {
                    $unmatched[] = "{$label} cocok, tetapi sudah ada Peminjam Internal aktif lain untuk {$target->code}; tidak ditandai.";

                    continue;
                }

                if ($borrower->is_active) {
                    $reserved[$key] = true;
                }

                $marking[$borrower->id] = $target->id;

                if (! $dryRun) {
                    $borrower->internal_tenant_id = $target->id;
                    $borrower->save();
                }
            }
        }
    }

    /**
     * @param  list<Tenant>  $tenants
     * @param  array<string, string>  $marking
     * @return array{created: int, existing: int, closed: int, failed: int}
     */
    private function backfillLoans(array $tenants, TenantContext $context, InterTenantTransferLedger $ledger, bool $dryRun, array $marking): array
    {
        $stats = ['created' => 0, 'existing' => 0, 'closed' => 0, 'failed' => 0];

        foreach ($tenants as $tenant) {
            $context->set($tenant, false);

            // Dry-run: Peminjam yang AKAN ditandai belum bertanda di basis data, jadi disertakan dari memori.
            $pendingIds = $dryRun ? array_keys($marking) : [];

            $loanIds = AssetLoan::query()->open()
                ->where(fn ($query) => $query
                    ->whereIn('borrower_id', Borrower::query()->withTrashed()->whereNotNull('internal_tenant_id')->select('id'))
                    ->orWhereIn('borrower_id', $pendingIds))
                ->orderBy('id')
                ->pluck('id');

            if ($loanIds->isEmpty()) {
                continue;
            }

            if (! $dryRun) {
                $ledger->prepare();
            }

            foreach ($loanIds as $loanId) {
                if ($this->hasLedgerRow($loanId)) {
                    $stats['existing']++;

                    continue;
                }

                if ($dryRun) {
                    $stats['created']++;

                    continue;
                }

                try {
                    $row = $ledger->backfillLoan($loanId);

                    if ($row === null) {
                        $stats['closed']++;
                    } elseif ($row->wasRecentlyCreated) {
                        $stats['created']++;
                    } else {
                        $stats['existing']++;
                    }
                } catch (Throwable $e) {
                    $stats['failed']++;
                    $this->components->error("Peminjaman {$loanId} gagal: ".(ConcurrencyFailure::detects($e) ? 'kegagalan proses basis data, jalankan ulang.' : $e->getMessage()));
                }
            }
        }

        return $stats;
    }
}
